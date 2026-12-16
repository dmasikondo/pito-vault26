<?php

namespace Tests\Feature\Report;

use App\Enums\ReportCategoryEnum;
use App\Models\Report;
use App\Support\PublicFormLimits;
use Illuminate\Cache\RateLimiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PublicFormLimitsTest extends TestCase
{
    use RefreshDatabase;

    private const WRONG_TOKEN = 'AAAAAAAA-BBBBBBBB';

    protected function setUp(): void
    {
        parent::setUp();

        config(['pitovault.limits' => [
            'reports_per_hour' => 2,
            'shared_reports_per_hour' => 4,
            'wrong_tokens' => 2,
            'shared_wrong_tokens' => 4,
        ]]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function sendReport(string $address = '203.0.113.7', array $overrides = []): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $address])->postJson(route('report.store'), [
            'category' => ReportCategoryEnum::FRAUD->value,
            'subject' => 'Fraudulent procurement at state hospital',
            'body' => str_repeat('Supporting detail for the report. ', 5),
            ...$overrides,
        ]);
    }

    private function track(string $token, string $address = '203.0.113.7'): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $address])->post(route('report.track.submit'), ['token' => $token]);
    }

    // ── Sending reports ───────────────────────────────────────────────────────

    public function test_a_connection_is_stopped_after_its_allowance_and_can_send_again_later(): void
    {
        $this->sendReport()->assertOk();
        $this->sendReport()->assertOk();

        $this->sendReport()->assertTooManyRequests()->assertHeader('Retry-After');
        $this->assertDatabaseCount('reports', 2);

        $this->travel(61)->minutes();
        $this->sendReport()->assertOk();
    }

    public function test_mistakes_in_the_form_do_not_count(): void
    {
        foreach (range(1, 3) as $attempt) {
            $this->sendReport(overrides: ['subject' => ''])->assertUnprocessable();
        }

        $this->sendReport()->assertOk();
    }

    public function test_reports_sent_without_javascript_count_too(): void
    {
        $this->sendReport()->assertOk();

        $data = [
            'category' => ReportCategoryEnum::FRAUD->value,
            'subject' => 'Fraudulent procurement at state hospital',
            'body' => str_repeat('Supporting detail for the report. ', 5),
        ];

        $this->post(route('report.store'), $data)->assertRedirectContains('/report/submitted/');
        $this->post(route('report.store'), $data)
            ->assertTooManyRequests()
            ->assertSee('Your report has not been sent.');
    }

    public function test_one_connection_does_not_use_up_the_allowance_of_another(): void
    {
        $this->sendReport('203.0.113.7')->assertOk();
        $this->sendReport('203.0.113.7')->assertOk();

        $this->sendReport('203.0.113.8')->assertOk();
    }

    public function test_ipv6_addresses_of_one_customer_count_together(): void
    {
        $this->sendReport('2001:db8:1:1::1')->assertOk();
        $this->sendReport('2001:db8:1:1:ffff::2')->assertOk();

        $this->sendReport('2001:db8:1:1::3')->assertTooManyRequests();
        $this->sendReport('2001:db8:1:2::1')->assertOk();
    }

    public function test_tor_visitors_share_the_larger_allowance(): void
    {
        foreach (['127.0.0.1', '127.0.0.1', '::1', '::ffff:127.0.0.1'] as $address) {
            $this->sendReport($address)->assertOk();
        }

        $this->sendReport('127.0.0.1')->assertTooManyRequests();
    }

    public function test_a_faked_address_is_ignored_unless_it_comes_from_a_trusted_proxy(): void
    {
        foreach (range(1, 2) as $attempt) {
            $this->withHeader('X-Forwarded-For', "198.51.100.{$attempt}")->sendReport()->assertOk();
        }

        $this->withHeader('X-Forwarded-For', '198.51.100.3')->sendReport()->assertTooManyRequests();

        config(['trustedproxy.proxies' => '203.0.113.7']);
        $this->withHeader('X-Forwarded-For', '198.51.100.3')->sendReport()->assertOk();
    }

    // ── Tracking tokens ───────────────────────────────────────────────────────

    public function test_wrong_tokens_are_limited(): void
    {
        $this->track(self::WRONG_TOKEN);
        $this->track(self::WRONG_TOKEN);

        $this->track(self::WRONG_TOKEN)
            ->assertRedirect(route('report.track'))
            ->assertSessionHasErrors(['token' => 'Too many wrong tokens have been entered from your connection. Try again in about 10 minutes.']);
    }

    public function test_correct_tokens_do_not_count(): void
    {
        $this->sendReport()->assertOk();
        $token = Report::sole()->tracking_token;

        foreach (range(1, 4) as $attempt) {
            $this->track($token)->assertOk()->assertViewIs('report.status');
        }
    }

    public function test_guessing_on_the_confirmation_page_counts_with_tracking(): void
    {
        $this->track(self::WRONG_TOKEN);
        $this->get(route('report.submitted', self::WRONG_TOKEN))->assertNotFound();

        $this->get(route('report.submitted', self::WRONG_TOKEN))->assertTooManyRequests();
        $this->track(self::WRONG_TOKEN)->assertRedirect(route('report.track'));
    }

    public function test_a_reporter_always_sees_their_own_token_after_sending(): void
    {
        $this->track(self::WRONG_TOKEN);
        $this->track(self::WRONG_TOKEN);

        $confirmationUrl = $this->sendReport()->assertOk()->json('redirect');
        $token = Report::sole()->tracking_token;

        $this->get($confirmationUrl)->assertOk()->assertSee($token);

        // The signature belongs to that one token and cannot be reused for guessing.
        $this->get(str_replace($token, self::WRONG_TOKEN, $confirmationUrl))->assertTooManyRequests();
    }

    // ── Privacy of the counts ─────────────────────────────────────────────────

    public function test_counts_hold_no_internet_address_and_are_deleted_once_expired(): void
    {
        config(['cache.default' => 'database', 'cache.limiter' => 'database']);
        $this->app->forgetInstance(RateLimiter::class);
        \Illuminate\Support\Facades\RateLimiter::clearResolvedInstances();
        PublicFormLimits::register();

        $this->sendReport()->assertOk();

        $this->assertNotEmpty(DB::table('cache')->get());
        $this->assertStringNotContainsString('203.0.113.7', DB::table('cache')->get()->toJson());
        $this->assertStringNotContainsString(md5('203.0.113.7'), DB::table('cache')->get()->toJson());

        $this->travel(25)->hours();
        Cache::put('still-needed', 'yes', 3600);
        $total = DB::table('cache')->count();
        $expired = DB::table('cache')->where('expiration', '<=', now()->getTimestamp())->count();

        $this->artisan('pitovault:prune-cache')->assertSuccessful();

        $this->assertGreaterThan(0, $expired);
        $this->assertDatabaseCount('cache', $total - $expired);
        $this->assertSame(0, DB::table('cache')->where('expiration', '<=', now()->getTimestamp())->count());
        $this->assertSame('yes', Cache::get('still-needed'));
    }
}
