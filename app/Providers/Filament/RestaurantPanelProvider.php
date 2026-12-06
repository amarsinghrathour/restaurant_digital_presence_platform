<?php

namespace App\Providers\Filament;

use App\Domain\Restaurants\RestaurantRole;
use App\Filament\Pages\RequestRestaurantPasswordReset;
use App\Filament\Pages\Workspace;
use App\Models\Restaurant;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Illuminate\View\View;

class RestaurantPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('restaurant')
            ->path('app')
            ->login()
            ->passwordReset(RequestRestaurantPasswordReset::class)
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): View => view('filament.admin-styles'))
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn (): View => view('registration.login-links'))
            ->colors([
                'primary' => Color::Emerald,
            ])
            ->brandName('Tableleaf')
            ->brandLogo(fn (): View => view('filament.brand-logo'))
            ->brandLogoHeight('2.5rem')
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE, fn (): View => view('filament.brand-login'))
            ->pages([Workspace::class])
            ->navigationGroups(['Menus & pricing', 'Website & brand', 'Guests & QR', 'Team'])
            ->navigationItems([
                NavigationItem::make('Menus and dishes')
                    ->group('Menus & pricing')
                    ->icon('heroicon-o-rectangle-stack')
                    ->url(fn (): string => $this->currentRestaurantUrl('workspace.catalog.index'))
                    ->activeWhen(fn (): bool => request()->routeIs('workspace.catalog.*'))
                    ->visible(fn (): bool => $this->currentRestaurantRole()?->canEditMenu() ?? false),
                NavigationItem::make('Availability')
                    ->group('Menus & pricing')
                    ->icon('heroicon-o-clock')
                    ->url(fn (): string => $this->currentRestaurantUrl('availability.index'))
                    ->activeWhen(fn (): bool => request()->routeIs('availability.*'))
                    ->visible(fn (): bool => $this->currentRestaurantRole()?->canEditMenu() ?? false),
                NavigationItem::make('Pricing')
                    ->group('Menus & pricing')
                    ->icon('heroicon-o-currency-dollar')
                    ->url(fn (): string => $this->currentRestaurantUrl('workspace.pricing.index'))
                    ->activeWhen(fn (): bool => request()->routeIs('workspace.pricing.*'))
                    ->visible(fn (): bool => $this->currentRestaurantRole()?->canEditPrices() ?? false),
                NavigationItem::make('Website content')
                    ->group('Website & brand')
                    ->icon('heroicon-o-globe-alt')
                    ->url(fn (): string => $this->currentRestaurantUrl('website.index'))
                    ->activeWhen(fn (): bool => request()->routeIs('website.*'))
                    ->visible(fn (): bool => $this->currentRestaurantRole()?->canEditAppearance() ?? false),
                NavigationItem::make('Images')
                    ->group('Website & brand')
                    ->icon('heroicon-o-photo')
                    ->url(fn (): string => $this->currentRestaurantUrl('site.media.index'))
                    ->activeWhen(fn (): bool => request()->routeIs('site.media.*'))
                    ->visible(fn (): bool => Route::has('site.media.index') && ($this->currentRestaurantRole()?->canEditAppearance() ?? false)),
                NavigationItem::make('Theme studio')
                    ->group('Website & brand')
                    ->icon('heroicon-o-swatch')
                    ->url(fn (): string => $this->currentRestaurantUrl('theme-studio.index'))
                    ->activeWhen(fn (): bool => request()->routeIs('theme-studio.*'))
                    ->visible(fn (): bool => $this->currentRestaurantRole()?->canEditAppearance() ?? false),
                NavigationItem::make('Custom domain')
                    ->group('Website & brand')
                    ->icon('heroicon-o-link')
                    ->url(fn (): string => $this->currentRestaurantUrl('restaurant-domains.index'))
                    ->activeWhen(fn (): bool => request()->routeIs('restaurant-domains.*'))
                    ->visible(fn (): bool => $this->currentRestaurantRole()?->canEditAppearance() ?? false),
                NavigationItem::make('QR codes')
                    ->group('Guests & QR')
                    ->icon('heroicon-o-qr-code')
                    ->url(fn (): string => $this->currentRestaurantUrl('workspace.qr-codes.index'))
                    ->activeWhen(fn (): bool => request()->routeIs('workspace.qr-codes.*', 'workspace.qr-prints.*'))
                    ->visible(fn (): bool => $this->currentRestaurantRole()?->canEditAppearance() ?? false),
                NavigationItem::make('QR analytics')
                    ->group('Guests & QR')
                    ->icon('heroicon-o-chart-bar')
                    ->url(fn (): string => $this->currentRestaurantUrl('qr-analytics.index'))
                    ->activeWhen(fn (): bool => request()->routeIs('qr-analytics.*'))
                    ->visible(fn (): bool => $this->currentRestaurantRole()?->canEditAppearance() ?? false),
                NavigationItem::make('Staff')
                    ->group('Team')
                    ->icon('heroicon-o-users')
                    ->url(fn (): string => $this->currentRestaurantUrl('staff.index'))
                    ->activeWhen(fn (): bool => request()->routeIs('staff.index'))
                    ->visible(fn (): bool => $this->currentRestaurantRole()?->canManageStaff() ?? false),
                NavigationItem::make('View guest menu')
                    ->group('Guests & QR')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (): string => $this->currentRestaurantUrl('menu.show'))
                    ->openUrlInNewTab()
                    ->visible(fn (): bool => (bool) $this->currentRestaurant()?->published_at),
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }

    private function currentRestaurant(): ?Restaurant
    {
        $request = request();
        $cacheKey = 'restaurant-panel.navigation.restaurant';

        if ($request->attributes->has($cacheKey)) {
            return $request->attributes->get($cacheKey);
        }

        $user = auth()->user();
        $restaurants = $user?->restaurants()->orderBy('name')->get() ?? collect();
        $slug = $request->query('restaurant') ?? $request->route('slug');
        $restaurant = $restaurants->firstWhere('slug', $slug) ?? $restaurants->first();
        $request->attributes->set($cacheKey, $restaurant);

        return $restaurant;
    }

    private function currentRestaurantRole(): ?RestaurantRole
    {
        $request = request();
        $cacheKey = 'restaurant-panel.navigation.role';

        if ($request->attributes->has($cacheKey)) {
            return $request->attributes->get($cacheKey);
        }

        $restaurant = $this->currentRestaurant();
        $role = $restaurant ? auth()->user()?->restaurantRole($restaurant) : null;
        $request->attributes->set($cacheKey, $role);

        return $role;
    }

    private function currentRestaurantUrl(string $routeName): string
    {
        $restaurant = $this->currentRestaurant();

        if (! $restaurant || ! Route::has($routeName)) {
            return '#';
        }

        return route($routeName, $restaurant->slug);
    }
}
