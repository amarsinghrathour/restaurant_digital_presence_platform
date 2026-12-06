<?php

namespace App\Http\Controllers;

use App\Domain\Restaurants\PublicRestaurantSite;
use App\Domain\Restaurants\RestaurantPageType;
use App\Domain\Themes\MenuTheme;
use App\Models\Menu;
use App\Models\Restaurant;
use App\Models\RestaurantSiteImage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class PublicRestaurantSiteController extends Controller
{
    public function __construct(private readonly PublicRestaurantSite $site) {}

    public function home(string $slug): View
    {
        $restaurant = $this->site->restaurant($slug);

        return $this->homeViewData($restaurant);
    }

    public function renderPreview(Request $request, Restaurant $restaurant, array $configuration): View
    {
        abort_unless($request->user('web')?->restaurantRole($restaurant)?->canEditAppearance(), 403);
        if (array_key_exists('description', $configuration)) {
            $restaurant->description = $configuration['description'];
        }

        return $this->homeViewData($restaurant, $configuration, true);
    }

    public function page(string $slug, RestaurantPageType $type): View
    {
        $restaurant = $this->site->restaurant($slug);
        $canonical = $this->site->canonical('site.page', [$slug, $type->value]);
        $data = $this->site->viewData($restaurant, $type->value, $canonical, $restaurant->name);
        $page = $data['sitePages']->firstWhere('type', $type);
        abort_if($page === null, 404);

        $data['metaTitle'] = ($page->title ?: $type->label()).' · '.$restaurant->name;
        if (filled($page->body)) {
            $data['metaDescription'] = str($page->body)->squish()->limit(160)->toString();
        }
        $data['page'] = $page;

        return view('restaurant-site.page', $data);
    }

    public function sitemap(string $slug): Response
    {
        $restaurant = $this->site->restaurant($slug);
        $urls = [
            $this->site->canonical('site.home', [$slug]),
            $this->site->canonical('menu.show', [$slug]),
        ];
        foreach ($this->site->pages($restaurant) as $page) {
            $urls[] = $this->site->canonical('site.page', [$slug, $page->type->value]);
        }
        $restaurant->menus()->where('enabled', true)->where('is_default', false)->orderBy('id')
            ->each(function (Menu $menu) use ($slug, &$urls): void {
                $urls[] = $this->site->canonical('menu.alternate', [$slug, $menu->slug]);
            });

        return response()->view('restaurant-site.sitemap', compact('urls'), headers: [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }

    /** @param array<string, mixed>|null $configuration */
    private function homeViewData(Restaurant $restaurant, ?array $configuration = null, bool $preview = false): View
    {
        $theme = MenuTheme::resolve($configuration ?? $restaurant->theme_published);
        $includeGallery = $theme['show_images']
            && (in_array('gallery', $theme['home_sections'], true) || in_array('story', $theme['home_sections'], true));
        $data = $this->site->viewData(
            $restaurant,
            'home',
            $this->site->canonical('site.home', [$restaurant->slug]),
            $restaurant->name,
            includeHomeGallery: $includeGallery,
        );
        $data['theme'] = $theme;
        $data['featuredDishes'] = in_array('featured_dishes', $theme['home_sections'], true)
            ? $this->site->featured($restaurant)
            : new Collection;
        $data['featuredImages'] = $theme['show_images'] && $data['featuredDishes']->isNotEmpty()
            ? $this->site->featuredImages($restaurant, $data['featuredDishes'])
            : collect();
        $data['homeCategories'] = in_array('browse_categories', $theme['home_sections'], true)
            ? $this->site->homeCategories($restaurant)
            : new Collection;
        $data['categoryImages'] = $theme['show_images'] && $data['homeCategories']->isNotEmpty()
            ? RestaurantSiteImage::forRestaurant($restaurant)->where('kind', 'category')
                ->whereIn('menu_category_id', $data['homeCategories']->modelKeys())
                ->orderBy('position')->orderBy('id')->get()->keyBy('menu_category_id')
            : collect();
        $data['openNow'] = $this->site->openNow($restaurant, $data['siteProfile']);
        $data['storyPage'] = $data['sitePages']->first(fn ($page): bool => $page->type->value === 'about');

        if ($preview) {
            $data['isPreview'] = true;
            $data['siteImageUrl'] = fn (RestaurantSiteImage $image): string => route('site.media.preview', [$restaurant->slug, $image->key]);
            $data['legacyImageUrl'] = fn (string $path): string => route('theme-studio.legacy-media', [$restaurant->slug, basename($path)]);
        }

        return view('restaurant-site.home', $data);
    }
}
