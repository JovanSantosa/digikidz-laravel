<?php

namespace App\Providers;

use App\Services\Arena\Roblox\LuauRunner;
use App\Services\Arena\Vm\ScratchVmJudge;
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
        $this->app->when(ScratchVmJudge::class)->needs('$nodeBinary')->giveConfig('arena.node_binary', 'node');
        $this->app->when(ScratchVmJudge::class)->needs('$timeoutSeconds')->giveConfig('arena.vm_judge_timeout', 15);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
