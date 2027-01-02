<?php

namespace App\Providers;

use App\Models\Role;
use App\Models\User;
use App\Services\DailyOperations\ClientBilling;
use App\Services\GoodsReceipts\GoodsReceiptAiExtractorInterface;
use App\Services\GoodsReceipts\OpenAiGoodsReceiptExtractor;
use App\Support\ClientPortalExtensions;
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
        Gate::define('manage-warehouse-structures', fn (User $actor): bool => $actor->canManageWarehouseStructures());
        Gate::define('manage-warehouse-operators', fn (User $actor): bool => $actor->active && $actor->client_id === null
            && ($actor->hasRole(Role::ADMINISTRACION) || $actor->hasRole(Role::SUPERADMIN)));
        Gate::define('client-portal.billing', [ClientBilling::class, 'allows']);
        Gate::define('client-portal.integrations', fn (User $actor): bool => app()->environment(['local', 'testing'])
            && ClientPortalExtensions::allows($actor, 'integrations'));

        View::composer('layouts.dashboard', function ($view): void {
            $user = auth()->user();

            $view->with('layoutUnreadNotificationsCount', $user?->unreadNotifications()->count() ?? 0);
        });
    }
}
