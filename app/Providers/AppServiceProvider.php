<?php

namespace App\Providers;

use App\Support\Push\PushSender;
use App\Support\Push\VapidToken;
use App\Support\ReportEncrypter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(
            ReportEncrypter::class,
            fn (): ReportEncrypter => ReportEncrypter::fromConfig(config('pitovault.encryption_key')),
        );

        // Built on each use, so push switches on as soon as keys are configured.
        $this->app->bind(PushSender::class, fn (): PushSender => new PushSender(VapidToken::fromConfig()));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
