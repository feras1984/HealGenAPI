<?php

namespace App\Providers;

//use Illuminate\Support\ServiceProvider;
use App\Models\AppNotification;
use App\Policies\NotificationPolicy;
use App\Policies\UserPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    protected $policies = [
        'App\Models\User' => 'App\Policies\UserPolicy',
        AppNotification::class => NotificationPolicy::class,
        DatabaseNotification::class => NotificationPolicy::class,
    ];

    public function register(): void
    {
        //
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        $this->registerPolicies();
        Gate::define('admin', [UserPolicy::class, 'admin']);
    }
}
