<?php

namespace App\Domain\Restaurants;

use App\Domain\Availability\MenuAvailability;
use App\Domain\Themes\MenuTheme;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\RestaurantDomain;
use App\Models\RestaurantSiteImage;
use App\Models\RestaurantSitePage;
use App\Models\RestaurantSiteProfile;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Str;

class PublicRestaurantSite
{
    public function __construct(private readonly PublicMenuVisibility $menuVisibility) {}

    public function restaurant(string $slug): Restaurant
    {
        return Restaurant::where('slug', $slug)->whereNotNull('published_at')->firstOrFail();
    }

    public function canonical(string $name, array $parameters): string
    {
        $domain = request()->attributes->get('restaurant_domain');
        if ($domain instanceof RestaurantDomain) {
            $path = $this->customPath($name, $parameters);
            if ($path !== null) {
                return 'https://'.$domain->domain.$path;
            }
        }

        return rtrim(config('app.url'), '/').route($name, $parameters, absolute: false);
    }

    /** @param array<int|string, mixed> $parameters */
    public function publicUrl(string $name, array $parameters): string
    {
        $domain = request()->attributes->get('restaurant_domain');
        if ($domain instanceof RestaurantDomain) {
            $path = $this->customPath($name, $parameters);
            if ($path !== null) {
                return $path;
            }
        }

        return route($name, $parameters);
    }

    /** @return Collection<int, RestaurantSitePage> */
    public function pages(Restaurant $restaurant): Collection
    {
        return RestaurantSitePage::where('restaurant_id', $restaurant->id)->where('enabled', true)
            ->orderBy('position')->orderBy('id')->get();
    }

    /** @return array<string, mixed> */
    public function viewData(
        Restaurant $restaurant,
        string $activePage,
        string $canonicalUrl,
        string $metaTitle,
        ?string $metaDescription = null,
        bool $includeHomeGallery = false,
    ): array {
        $siteProfile = RestaurantSiteProfile::where('restaurant_id', $restaurant->id)->first();
        $sitePages = $this->pages($restaurant);
        $images = RestaurantSiteImage::forRestaurant($restaurant)->whereIn('kind', ['logo', 'cover'])
            ->orderBy('position')->orderBy('id')->get();
        $siteLogo = $images->firstWhere('kind', 'logo');
        $siteCover = $images->firstWhere('kind', 'cover');
        $includeGallery = $activePage === 'gallery' || ($activePage === 'home' && $includeHomeGallery);
        $galleryQuery = RestaurantSiteImage::forRestaurant($restaurant)->where('kind', 'gallery')
            ->orderBy('position')->orderBy('id');
        if ($activePage === 'home') {
            $galleryQuery->limit(4);
        }
        $siteGallery = $includeGallery ? $galleryQuery->get() : new Collection;
        $theme = MenuTheme::resolve($restaurant->theme_published);
        $image = ($theme['show_images'] ? $siteCover : null) ?? ($theme['show_logo'] ? $siteLogo : null);
        $ogImage = $image ? $this->canonical('site.media.show', [$restaurant->slug, $image->key]) : null;

        $description = $siteProfile?->intro ?: $restaurant->description;
        $metaDescription = Str::limit(Str::squish($metaDescription ?: $description ?: 'Explore '.$restaurant->name.'.'), 160);
        $structuredData = $this->schema($restaurant, $siteProfile, $description, $ogImage);
        $publicUrl = fn (string $name, array $parameters): string => $this->publicUrl($name, $parameters);
        $siteImageUrl = fn (RestaurantSiteImage $siteImage): string => $this->publicUrl(
            'site.media.show', [$restaurant->slug, $siteImage->key],
        );

        return compact(
            'restaurant', 'siteProfile', 'sitePages', 'siteLogo', 'siteCover', 'siteGallery',
            'theme', 'canonicalUrl', 'metaTitle', 'metaDescription', 'ogImage', 'structuredData', 'activePage',
            'publicUrl', 'siteImageUrl',
        );
    }

    /** @param array<int|string, mixed> $parameters */
    private function customPath(string $name, array $parameters): ?string
    {
        $values = array_values($parameters);
        $last = static fn (): string => rawurlencode((string) end($values));

        return match ($name) {
            'site.home' => '/',
            'site.sitemap' => '/sitemap.xml',
            'site.page' => '/'.($last()),
            'menu.show' => '/menu',
            'menu.alternate' => '/menus/'.($last()),
            'menu.dish' => '/dish/'.($last()),
            'guest-orders.store' => '/orders',
            'guest-orders.confirmation', 'restaurant-domain-public.order-confirmation' => '/order/'.($last()),
            'guest-orders.append-items', 'restaurant-domain-public.order-append-items' => '/order/'.($last()).'/items',
            'guest-orders.status', 'restaurant-domain-public.order-status' => '/order/'.($last()).'/status',
            'guest-orders.request-bill', 'restaurant-domain-public.order-request-bill' => '/order/'.($last()).'/bill',
            'guest-orders.payment-method', 'restaurant-domain-public.order-payment-method' => '/order/'.($last()).'/payment-method',
            'guest-orders.payment-evidence', 'restaurant-domain-public.order-payment-evidence' => '/order/'.($last()).'/payment-evidence',
            'guest-orders.receipt', 'restaurant-domain-public.order-receipt' => '/order/'.($last()).'/receipt.pdf',
            'site.media.show' => '/site-media/'.($last()),
            'menu.media' => '/legacy-media/'.rawurlencode(basename((string) end($values))),
            'menu.qr' => '/q/'.($last()),
            default => null,
        };
    }

    /** @return Collection<int, MenuItem> */
    public function featured(Restaurant $restaurant): Collection
    {
        $categoryIds = $this->menuVisibility->categoryIds($restaurant);

        return $restaurant->items()->where('featured', true)->where('available', true)
            ->whereHas('placedCategories', fn ($query) => $query->whereIn('menu_categories.id', $categoryIds))
            ->orderBy('id')->limit(6)->get();
    }

    /** @return Collection<int, MenuCategory> */
    public function homeCategories(Restaurant $restaurant): Collection
    {
        $categoryIds = $this->menuVisibility->categoryIds($restaurant);

        return $restaurant->categories()->whereIn('id', $categoryIds)
            ->whereHas('placedItems', fn ($query) => $query->where('available', true))
            ->with('menu')
            ->withCount(['placedItems as available_items_count' => fn ($query) => $query->where('available', true)])
            ->orderBy('position')->orderBy('id')->limit(6)->get();
    }

    /**
     * @param  Collection<int, MenuItem>  $dishes
     * @return SupportCollection<int, RestaurantSiteImage>
     */
    public function featuredImages(Restaurant $restaurant, Collection $dishes): SupportCollection
    {
        return RestaurantSiteImage::forRestaurant($restaurant)->where('kind', 'dish')
            ->whereIn('menu_item_id', $dishes->modelKeys())
            ->orderBy('position')->orderBy('id')->get()->groupBy('menu_item_id')
            ->map(fn (Collection $images) => $images->first());
    }

    public function openNow(Restaurant $restaurant, ?RestaurantSiteProfile $profile): ?bool
    {
        $hours = $profile?->opening_hours ?? [];
        if ($hours === []) {
            return null;
        }
        $local = now($restaurant->timezone ?? MenuAvailability::DEFAULT_TIMEZONE);
        $today = RestaurantSiteProfile::DAYS[$local->isoWeekday() - 1];
        $yesterday = RestaurantSiteProfile::DAYS[($local->isoWeekday() + 5) % 7];
        $time = $local->format('H:i');
        $window = $hours[$today] ?? null;
        $previous = $hours[$yesterday] ?? null;
        $previousOvernight = $previous && $previous['opens'] > $previous['closes'] && $time < $previous['closes'];

        return $previousOvernight || ($window && $time >= $window['opens']
            && ($window['opens'] > $window['closes'] || $time < $window['closes']));
    }

    /** @return array<string, mixed> */
    private function schema(
        Restaurant $restaurant,
        ?RestaurantSiteProfile $profile,
        ?string $description,
        ?string $image,
    ): array {
        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Restaurant',
            '@id' => $this->canonical('site.home', [$restaurant->slug]).'#restaurant',
            'name' => $restaurant->name,
            'description' => $description,
            'url' => $this->canonical('site.home', [$restaurant->slug]),
            'hasMenu' => $this->canonical('menu.show', [$restaurant->slug]),
            'telephone' => $profile?->phone,
            'address' => $profile?->address,
            'hasMap' => $profile?->map_url,
            'image' => $image,
            'servesCuisine' => $profile?->cuisines,
            'sameAs' => array_values($profile?->social_links ?? []),
            'openingHoursSpecification' => $this->openingHours($profile?->opening_hours ?? []),
        ]);
    }

    /** @return list<array<string, string>> */
    private function openingHours(array $hours): array
    {
        $specifications = [];
        foreach ($hours as $day => $slot) {
            $specifications[] = [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => 'https://schema.org/'.ucfirst($day),
                'opens' => $slot['opens'],
                'closes' => $slot['closes'],
            ];
        }

        return $specifications;
    }
}
