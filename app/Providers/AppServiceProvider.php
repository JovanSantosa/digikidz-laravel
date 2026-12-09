<?php

namespace App\Providers;

use App\Services\Arena\Roblox\LuauRunner;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->when(LuauRunner::class)->needs('$binary')->giveConfig('arena.luau_binary', 'luau');
        $this->app->when(LuauRunner::class)->needs('$timeoutSeconds')->giveConfig('arena.luau_timeout', 5);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
