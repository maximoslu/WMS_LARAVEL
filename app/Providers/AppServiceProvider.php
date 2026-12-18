<?php

namespace App\Providers;

use App\Services\DailyOperations\ClientBilling;
use App\Services\GoodsReceipts\GoodsReceiptAiExtractorInterface;
use App\Services\GoodsReceipts\OpenAiGoodsReceiptExtractor;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(GoodsReceiptAiExtractorInterface::class, OpenAiGoodsReceiptExtractor::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('client-portal.billing', [ClientBilling::class, 'allows']);

        View::composer('layouts.dashboard', function ($view): void {
            $user = auth()->user();

            $view->with('layoutUnreadNotificationsCount', $user?->unreadNotifications()->count() ?? 0);
        });
    }
}
