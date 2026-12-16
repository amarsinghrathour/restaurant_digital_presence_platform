<?php

namespace App\Providers;

use App\Domain\Restaurants\RestaurantRole;
use App\Models\RestaurantOrder;
use App\Models\RestaurantOrderLine;
use App\Models\User;
use App\Observers\RestaurantOrderWhatsAppObserver;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use JeroenNoten\LaravelAdminLte\Events\BuildingMenu;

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
        RestaurantOrder::observe(RestaurantOrderWhatsAppObserver::class);
        RestaurantOrderLine::observe(RestaurantOrderWhatsAppObserver::class);

        Event::listen(BuildingMenu::class, function (BuildingMenu $event): void {
            if (request()->is('platform*')) {
                $event->menu->add(
                    ['header' => 'PLATFORM'],
                    ['text' => 'Restaurants', 'route' => 'platform.admin.restaurants', 'icon' => 'bi bi-shop'],
                    ['text' => 'Plans', 'route' => 'platform.admin.plans', 'icon' => 'bi bi-layers'],
                    ['text' => 'Plan requests', 'route' => 'platform.admin.plan-changes.index', 'icon' => 'bi bi-arrow-left-right'],
                    ['text' => 'Support tickets', 'route' => 'support.platform.index', 'icon' => 'bi bi-life-preserver'],
                );

                return;
            }

            $user = auth('web')->user();
            if (! $user instanceof User) {
                return;
            }

            $restaurantSlug = request()->route('slug') ?? request()->query('restaurant');
            $restaurant = $user->restaurants()
                ->when(filled($restaurantSlug), fn ($query) => $query->where('slug', $restaurantSlug))
                ->orderBy('name')->first();

            if ($restaurant === null) {
                return;
            }

            $role = $user->restaurantRole($restaurant);
            $slug = $restaurant->slug;
            $menu = [
                ['header' => 'RESTAURANT'],
                ['text' => 'Overview', 'route' => ['workspace.overview', ['restaurant' => $slug]], 'icon' => 'bi bi-speedometer2'],
                ['header' => 'HELP'],
                ['text' => 'Support', 'route' => ['support.restaurant.index', ['slug' => $slug]], 'icon' => 'bi bi-life-preserver'],
            ];

            $canManageKitchenOrders = $role?->canManageOrderStatuses() && $restaurant->serviceFeatureEnabled('kitchen_display');
            $canManageUpiPayments = $role?->canManageOrderPayments() && (
                filled($restaurant->upi_vpa) || $restaurant->orders()->where('payment_method', 'upi')->exists()
                || $restaurant->orders()->whereNotNull('bill_requested_at')->exists()
            );

            if ($canManageKitchenOrders || $canManageUpiPayments) {
                $menu[] = ['header' => 'ORDERS'];
            }

            if ($canManageKitchenOrders) {
                $menu[] = ['text' => 'Kitchen orders', 'route' => ['restaurant-orders.kitchen', ['slug' => $slug]], 'icon' => 'bi bi-fire'];
            }

            if ($canManageUpiPayments) {
                $menu[] = ['text' => 'Bills and payments', 'route' => ['restaurant-orders.payments', ['slug' => $slug]], 'icon' => 'bi bi-receipt-cutoff'];
            }

            if ($role?->canManageStaff()) {
                $menu[] = ['header' => 'ACCOUNT'];
                $menu[] = ['text' => 'Plan and upgrades', 'route' => ['restaurant-plans.index', ['slug' => $slug]], 'icon' => 'bi bi-layers-half'];
                $menu[] = ['text' => 'Ordering features', 'route' => ['workspace.features.edit', ['slug' => $slug]], 'icon' => 'bi bi-toggles'];
                if ($restaurant->serviceFeatureEnabled('order_receipts')) {
                    $menu[] = ['text' => 'Receipt & taxes', 'route' => ['workspace.receipt-settings.edit', ['slug' => $slug]], 'icon' => 'bi bi-receipt-cutoff'];
                }
                if ($restaurant->serviceFeatureEnabled('table_management')) {
                    $menu[] = ['text' => 'Dining tables', 'route' => ['restaurant-tables.index', ['slug' => $slug]], 'icon' => 'bi bi-grid-3x3'];
                }
                if ($restaurant->planSnapshot()['features']['whatsapp_automation'] || $restaurant->whatsAppConnection()->exists()) {
                    $menu[] = ['text' => 'WhatsApp automation', 'route' => ['whatsapp.settings.index', ['slug' => $slug]], 'icon' => 'bi bi-whatsapp'];
                    if ($restaurant->whatsAppConnection()->exists() && in_array($role, [RestaurantRole::Owner, RestaurantRole::Manager, RestaurantRole::Waiter], true)) {
                        $menu[] = ['text' => 'Waiter requests', 'route' => ['whatsapp.handoffs.index', ['slug' => $slug]], 'icon' => 'bi bi-bell'];
                    }
                }
            }

            if ($role?->canEditMenu()) {
                $menu[] = ['header' => 'MENU MANAGEMENT'];
                $menu[] = [
                    'text' => 'Menu management',
                    'icon' => 'bi bi-journal-richtext',
                    'submenu' => [
                        ['text' => 'Menus', 'route' => ['workspace.catalog.index', ['slug' => $slug]], 'icon' => 'bi bi-book'],
                        ['text' => 'Categories', 'route' => ['workspace.catalog.categories', ['slug' => $slug]], 'icon' => 'bi bi-grid-3x3-gap'],
                        ['text' => 'Dishes', 'route' => ['workspace.catalog.dishes', ['slug' => $slug]], 'icon' => 'bi bi-egg-fried'],
                    ],
                ];
                $menu[] = ['text' => 'Availability', 'route' => ['availability.index', ['slug' => $slug]], 'icon' => 'bi bi-clock-history'];
            }

            if ($role?->canEditPrices()) {
                $menu[] = ['text' => 'Pricing', 'route' => ['workspace.pricing.index', ['slug' => $slug]], 'icon' => 'bi bi-tags'];
            }

            if ($role?->canEditAppearance()) {
                $menu[] = ['header' => 'GUEST EXPERIENCE'];
                $menu[] = ['text' => 'Website content', 'route' => ['website.index', ['slug' => $slug]], 'icon' => 'bi bi-globe2'];
                $menu[] = ['text' => 'Images', 'route' => ['site.media.index', ['slug' => $slug]], 'icon' => 'bi bi-images'];
                $menu[] = ['text' => 'Theme studio', 'route' => ['theme-studio.index', ['slug' => $slug]], 'icon' => 'bi bi-palette2'];
                $menu[] = ['text' => 'QR codes', 'route' => ['workspace.qr-codes.index', ['slug' => $slug]], 'icon' => 'bi bi-qr-code'];
                $menu[] = ['text' => 'QR analytics', 'route' => ['qr-analytics.index', ['slug' => $slug]], 'icon' => 'bi bi-graph-up'];
                $menu[] = ['text' => 'Custom domain', 'route' => ['restaurant-domains.index', ['slug' => $slug]], 'icon' => 'bi bi-link-45deg'];
            }

            if ($role?->canManageStaff()) {
                $menu[] = ['header' => 'TEAM'];
                $menu[] = ['text' => 'Staff', 'route' => ['staff.index', ['slug' => $slug]], 'icon' => 'bi bi-people'];
            }

            $event->menu->add(...$menu);
        });
    }
}
