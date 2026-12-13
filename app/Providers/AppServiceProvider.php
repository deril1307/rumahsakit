<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
        config(['app.locale' => 'id']);
        Carbon::setLocale('id');

        // Batasi query notifikasi di navbar agar tidak memuat seluruh histori sekaligus
        View::composer('layouts.navigation', function ($view): void {
            $user = Auth::user();
            if (! $user) {
                return;
            }

            $view->with([
                'unreadNotificationCount' => $user->unreadNotifications()->count(),
                'unreadNotifications' => $user->unreadNotifications()->latest()->limit(10)->get(),
            ]);
        });
    }
}
