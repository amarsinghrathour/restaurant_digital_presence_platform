<?php

namespace App\Providers;

use App\Models\User;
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
        Event::listen(BuildingMenu::class, function (BuildingMenu $event): void {
            if (request()->is('platform*')) {
                $event->menu->add(
                    ['header' => 'PLATFORM'],
                    ['text' => 'Restaurants', 'route' => 'platform.admin.restaurants', 'icon' => 'fas fa-fw fa-store'],
                    ['text' => 'Plans', 'route' => 'platform.admin.plans', 'icon' => 'fas fa-fw fa-layer-group'],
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
                ['text' => 'Overview', 'route' => ['workspace.overview', ['restaurant' => $slug]], 'icon' => 'fas fa-fw fa-gauge'],
            ];

            if ($role?->canEditMenu()) {
                $menu[] = ['header' => 'MENU MANAGEMENT'];
                $menu[] = ['text' => 'Menus and dishes', 'route' => ['workspace.catalog.index', ['slug' => $slug]], 'icon' => 'fas fa-fw fa-book-open'];
                $menu[] = ['text' => 'Availability', 'route' => ['availability.index', ['slug' => $slug]], 'icon' => 'fas fa-fw fa-clock'];
            }

            if ($role?->canEditPrices()) {
                $menu[] = ['text' => 'Pricing', 'route' => ['workspace.pricing.index', ['slug' => $slug]], 'icon' => 'fas fa-fw fa-tags'];
            }

            if ($role?->canEditAppearance()) {
                $menu[] = ['header' => 'GUEST EXPERIENCE'];
                $menu[] = ['text' => 'Website content', 'route' => ['website.index', ['slug' => $slug]], 'icon' => 'fas fa-fw fa-globe'];
                $menu[] = ['text' => 'Images', 'route' => ['site.media.index', ['slug' => $slug]], 'icon' => 'fas fa-fw fa-images'];
                $menu[] = ['text' => 'Theme studio', 'route' => ['theme-studio.index', ['slug' => $slug]], 'icon' => 'fas fa-fw fa-palette'];
                $menu[] = ['text' => 'QR codes', 'route' => ['workspace.qr-codes.index', ['slug' => $slug]], 'icon' => 'fas fa-fw fa-qrcode'];
                $menu[] = ['text' => 'QR analytics', 'route' => ['qr-analytics.index', ['slug' => $slug]], 'icon' => 'fas fa-fw fa-chart-line'];
                $menu[] = ['text' => 'Custom domain', 'route' => ['restaurant-domains.index', ['slug' => $slug]], 'icon' => 'fas fa-fw fa-link'];
            }

            if ($role?->canManageStaff()) {
                $menu[] = ['header' => 'TEAM'];
                $menu[] = ['text' => 'Staff', 'route' => ['staff.index', ['slug' => $slug]], 'icon' => 'fas fa-fw fa-users'];
            }

            $event->menu->add(...$menu);
        });
    }
}
