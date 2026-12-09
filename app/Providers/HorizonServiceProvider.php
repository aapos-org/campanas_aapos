<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;
use Laravel\Sentinel\Drivers\Driver;
use Laravel\Sentinel\SentinelManager;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        parent::boot();

        // Dark theme, closer to the app's deep-blue design (Horizon cannot be restyled further).
        Horizon::night();

        // Horizon::routeSmsNotificationsTo('15556667777');
        // Horizon::routeMailNotificationsTo('example@example.com');
        // Horizon::routeSlackNotificationsTo('slack-webhook-url', '#channel');
    }

    /**
     * Horizon always requires the permission, also in the local environment (Horizon's default
     * opens it to anyone there). That is what makes it safe to reach through a tunnel such as
     * ngrok: Sentinel, Horizon's own guard for that case, would otherwise answer 401 to any
     * request that does not come from this machine.
     */
    protected function authorization(): void
    {
        $this->gate();

        Horizon::auth(fn (Request $request): bool => Gate::check('viewHorizon', [$request->user()]));

        // Sentinel's manager is scoped (a new one per request or job): extend each instance.
        $this->app->afterResolving(SentinelManager::class, function (SentinelManager $sentinel): void {
            $sentinel->extend('horizon', fn ($app) => new class(fn () => $app) extends Driver
            {
                public function authorize(Request $request): bool
                {
                    return true;
                }
            });
        });
    }

    /**
     * Horizon is only available to users with the "system.monitor" permission (administrators).
     */
    protected function gate(): void
    {
        Gate::define('viewHorizon', fn (?User $user = null): bool => $user?->can(Permission::SystemMonitor->value) ?? false);
    }
}
