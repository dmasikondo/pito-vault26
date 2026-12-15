<?php

namespace Tests\Feature\Staff;

use App\Models\PushSubscription;
use App\Models\Report;
use App\Models\User;
use App\Notifications\CaseAssignedNotification;
use App\Notifications\Channels\PushChannel;
use App\Support\Push\VapidToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PushNotificationsTest extends TestCase
{
    use RefreshDatabase;

    /** @var array{public: string, private: string}|null */
    private static ?array $keys = null;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Http::preventStrayRequests();
    }

    private function configurePush(): void
    {
        self::$keys ??= VapidToken::generateKeys();

        config(['pitovault.push' => [
            'public_key' => self::$keys['public'],
            'private_key' => self::$keys['private'],
            'subject' => 'mailto:admin@pitovault.test',
        ]]);
    }

    public function test_staff_can_turn_push_on_for_their_browser(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('staff.push-subscriptions.store'), [
                'endpoint' => 'https://push.example.test/send/abc',
                'keys' => ['p256dh' => 'public-key', 'auth' => 'auth-secret'],
                'content_encoding' => 'aes128gcm',
            ])
            ->assertNoContent();

        $this->assertDatabaseHas('push_subscriptions', ['user_id' => $user->id, 'endpoint' => 'https://push.example.test/send/abc']);
    }

    public function test_only_https_push_endpoints_are_accepted(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson(route('staff.push-subscriptions.store'), ['endpoint' => 'http://push.example.test/send/abc'])
            ->assertJsonValidationErrors('endpoint');

        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    public function test_guests_and_deactivated_staff_cannot_turn_push_on(): void
    {
        $payload = ['endpoint' => 'https://push.example.test/send/abc'];

        $this->postJson(route('staff.push-subscriptions.store'), $payload)->assertUnauthorized();
        $this->actingAs(User::factory()->inactive()->create())->postJson(route('staff.push-subscriptions.store'), $payload);

        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    public function test_a_browser_belongs_to_whoever_is_signed_in_on_it(): void
    {
        $previous = PushSubscription::factory()->create(['endpoint' => 'https://push.example.test/send/shared']);
        $current = User::factory()->create();

        $this->actingAs($current)
            ->postJson(route('staff.push-subscriptions.store'), ['endpoint' => 'https://push.example.test/send/shared'])
            ->assertNoContent();

        $this->assertDatabaseCount('push_subscriptions', 1);
        $this->assertDatabaseHas('push_subscriptions', ['endpoint' => 'https://push.example.test/send/shared', 'user_id' => $current->id]);
        $this->assertDatabaseMissing('push_subscriptions', ['user_id' => $previous->user_id]);
    }

    public function test_staff_can_only_turn_off_their_own_subscription(): void
    {
        $user = User::factory()->create();
        $own = PushSubscription::factory()->for($user)->create();
        $someoneElses = PushSubscription::factory()->create();

        $this->actingAs($user)
            ->deleteJson(route('staff.push-subscriptions.destroy'), ['endpoint' => $someoneElses->endpoint])
            ->assertNoContent();
        $this->actingAs($user)
            ->deleteJson(route('staff.push-subscriptions.destroy'), ['endpoint' => $own->endpoint])
            ->assertNoContent();

        $this->assertModelMissing($own);
        $this->assertModelExists($someoneElses);
    }

    public function test_deactivating_staff_stops_their_push_notifications(): void
    {
        $user = User::factory()->create();
        PushSubscription::factory()->for($user)->count(2)->create();

        $user->deactivate();

        $this->assertSame(0, $user->pushSubscriptions()->count());
    }

    public function test_push_is_added_only_when_keys_are_set_and_the_user_has_a_device(): void
    {
        $user = User::factory()->create();
        $notification = new CaseAssignedNotification(Report::factory()->create(), $user);
        config(['pitovault.push.public_key' => null, 'pitovault.push.private_key' => null]);

        $this->assertSame(['database', 'mail'], $notification->via($user));

        $this->configurePush();
        $this->assertSame(['database', 'mail'], $notification->via($user));

        PushSubscription::factory()->for($user)->create();
        $this->assertSame(['database', 'mail', PushChannel::class], $notification->via($user));
    }

    public function test_each_device_gets_an_empty_push_signed_with_vapid(): void
    {
        $this->configurePush();
        Http::fake(['push.example.test/*' => Http::response(status: 201)]);
        $user = User::factory()->create();
        PushSubscription::factory()->for($user)->count(2)->create();

        app(PushChannel::class)->send($user, new CaseAssignedNotification(Report::factory()->create(), $user));

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->body() === ''
            && str_starts_with($request->header('Authorization')[0], 'vapid t=')
            && str_ends_with($request->header('Authorization')[0], ', k='.self::$keys['public'])
            && $request->header('TTL')[0] === '3600');
    }

    public function test_expired_devices_are_forgotten_and_push_failures_never_throw(): void
    {
        $this->configurePush();
        Http::fake([
            'push.example.test/send/expired' => Http::response(status: 410),
            'push.example.test/send/broken' => Http::response(status: 500),
        ]);
        $user = User::factory()->create();
        $expired = PushSubscription::factory()->for($user)->create(['endpoint' => 'https://push.example.test/send/expired']);
        $broken = PushSubscription::factory()->for($user)->create(['endpoint' => 'https://push.example.test/send/broken']);

        app(PushChannel::class)->send($user, new CaseAssignedNotification(Report::factory()->create(), $user));

        $this->assertModelMissing($expired);
        $this->assertModelExists($broken);
    }

    public function test_a_woken_device_gets_a_generic_line_and_a_link_but_no_case_details(): void
    {
        $user = User::factory()->create();
        $report = Report::factory()->create(['subject' => 'Tender rigged for the canteen contract']);
        $user->notify(new CaseAssignedNotification($report, $user));
        $notification = $user->unreadNotifications()->first();

        $response = $this->actingAs($user)->getJson(route('staff.push.latest'));

        $response->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson([
                'title' => config('app.name'),
                'body' => 'A case has been assigned to you.',
                'url' => route('staff.notifications.show', $notification->id),
                'tag' => $notification->id,
            ]);
        $this->assertStringNotContainsString($report->subject, $response->getContent());
        $this->assertStringNotContainsString($report->reference, $response->getContent());
        $this->assertStringNotContainsString($report->tracking_token, $response->getContent());
    }

    public function test_a_signed_out_device_gets_no_notification_text(): void
    {
        $this->getJson(route('staff.push.latest'))->assertUnauthorized();
    }

    public function test_the_push_keys_command_shows_a_new_key_pair(): void
    {
        $this->artisan('pitovault:push-keys --show')
            ->expectsOutputToContain('PITOVAULT_PUSH_PUBLIC_KEY=')
            ->expectsOutputToContain('PITOVAULT_PUSH_PRIVATE_KEY=')
            ->assertSuccessful();
    }
}
