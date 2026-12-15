<?php

namespace Tests\Feature\Settings;

use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\TestPushNotification;
use App\Support\Push\VapidToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class NotificationSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function configurePush(): void
    {
        $keys = VapidToken::generateKeys();

        config(['pitovault.push' => [
            'public_key' => $keys['public'],
            'private_key' => $keys['private'],
            'subject' => 'mailto:admin@pitovault.test',
        ]]);
    }

    public function test_the_page_says_when_push_is_not_set_up_on_the_server(): void
    {
        config(['pitovault.push.public_key' => null, 'pitovault.push.private_key' => null]);

        $this->actingAs(User::factory()->create())
            ->get(route('notifications.edit'))
            ->assertOk()
            ->assertSee('Push notifications are not set up on this server')
            ->assertDontSee('Turn on notifications on this device');
    }

    public function test_staff_can_turn_push_on_from_the_page_when_it_is_set_up(): void
    {
        $this->configurePush();

        $this->actingAs(User::factory()->create())
            ->get(route('notifications.edit'))
            ->assertOk()
            ->assertSee('Turn on notifications on this device')
            ->assertSee('Notifications never include case details.');
    }

    public function test_a_test_notification_reaches_every_device_with_push_on(): void
    {
        $this->configurePush();
        Http::fake(['push.example.test/*' => Http::response(status: 201)]);
        $user = User::factory()->create();
        PushSubscription::factory()->for($user)->create();

        Livewire::actingAs($user)->test('pages::settings.notifications')->call('sendTest');

        $this->assertSame(TestPushNotification::class, $user->notifications()->first()?->type);
        Http::assertSentCount(1);
    }

    public function test_no_test_notification_is_sent_before_push_is_turned_on(): void
    {
        $this->configurePush();
        Http::fake();
        $user = User::factory()->create();

        Livewire::actingAs($user)->test('pages::settings.notifications')->call('sendTest');

        $this->assertSame(0, $user->notifications()->count());
        Http::assertNothingSent();
    }
}
