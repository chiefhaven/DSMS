<?php

namespace App\Providers;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Vite;
use App\Models\Sanctum\PersonalAccessToken;
use App\Notifications\Channels\TemplateMailChannel;
use App\Services\MbiraSyncService;
use Illuminate\Notifications\Channels\MailChannel;
use Laravel\Sanctum\Sanctum;


use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        $this->app->bind(MailChannel::class, TemplateMailChannel::class);
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        if ($this->app->environment('production')) {
            Vite::useHotFile(storage_path('framework/vite.hot'));
        }

        Schema::defaultStringLength(191);
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
        date_default_timezone_set('Africa/Blantyre');
        $this->app->singleton(MbiraSyncService::class);
    }
}
