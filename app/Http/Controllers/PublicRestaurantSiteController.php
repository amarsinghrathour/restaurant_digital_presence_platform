<?php

namespace App\Http\Controllers;

use App\Domain\Restaurants\PublicRestaurantSite;
use App\Domain\Restaurants\RestaurantDesignSamples;
use App\Domain\Restaurants\RestaurantPageType;
use App\Domain\Themes\MenuTheme;
use App\Models\Menu;
use App\Models\Restaurant;
use App\Models\RestaurantSiteImage;
use App\Models\RestaurantSitePage;
use App\Models\RestaurantSiteProfile;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class PublicRestaurantSiteController extends Controller
{
    public function __construct(
        private readonly PublicRestaurantSite $site,
        private readonly RestaurantDesignSamples $samples,
    ) {}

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
        if ($type->value === 'about') {
            $data['aboutStories'] = $restaurant->slug === 'tableleaf-demo'
                ? [
                    ['01', 'Spice craft', 'Carefully sourced spices are toasted in small batches to bring warmth and depth to every plate.'],
                    ['02', 'Live fire', 'Our open tandoor brings smoke, warmth and a little theatre to the heart of the kitchen.'],
                    ['03', 'Hospitality', 'Seasonal plates, generous hospitality and time to settle in around the table.'],
                ]
                : [
                    ['01', 'Our ingredients', 'Get to know the ingredients and ideas behind the dishes on our menu.'],
                    ['02', 'In the kitchen', 'Explore the care and creativity that go into preparing each plate.'],
                    ['03', 'At the table', 'We look forward to welcoming you and sharing a meal together.'],
                ];
            $data['aboutImage'] = $data['siteGallery']->first() ?? $data['siteCover'];
            if ($restaurant->slug === 'tableleaf-demo' && ! $data['aboutImage']) {
                $data['demoAboutImageUrl'] = $this->samples->coverImageUrl();
            }
        }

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
        $useDemoContent = $preview || $restaurant->slug === 'tableleaf-demo';
        $data['demoContentPreview'] = false;

        if ($useDemoContent && $data['homeCategories']->isEmpty()) {
            $sampleCategories = $this->samples->categories($restaurant);
            $data['homeCategories'] = $sampleCategories;
            $data['featuredDishes'] = $sampleCategories->flatMap->placedItems;
            $data['demoContentPreview'] = true;
        }

        if ($useDemoContent && $data['storyPage'] === null) {
            $data['storyPage'] = new RestaurantSitePage([
                'title' => 'A table for good food and good company',
                'body' => 'Seasonal ingredients, a glowing clay tandoor and thoughtful hospitality come together in a warm neighborhood dining room.',
            ]);
            $data['demoContentPreview'] = true;
        }

        if ($useDemoContent && $data['siteProfile'] === null) {
            $data['siteProfile'] = new RestaurantSiteProfile([
                'intro' => $restaurant->description ?: 'Modern Indian cooking, seasonal plates and a table worth gathering around.',
                'cuisines' => ['Modern Indian'],
                'opening_hours' => ['monday' => ['opens' => '12:00', 'closes' => '22:00']],
            ]);
            $data['demoContentPreview'] = true;
        }

        $data['demoCoverImageUrl'] = $useDemoContent && $theme['show_images'] && ! $data['siteCover']
            ? $this->samples->coverImageUrl()
            : null;
        $data['demoGalleryImageUrls'] = $useDemoContent && $theme['show_images'] && $data['siteGallery']->isEmpty()
            ? $this->samples->galleryImageUrls()
            : [];
        $data['demoContentPreview'] = $data['demoContentPreview'] || ($preview && $useDemoContent);
        $data['demoImageUrl'] = $useDemoContent
            ? fn (string $kind, $record): string => match ($kind) {
                'category' => $this->samples->categoryImageUrl($record),
                'dish' => $this->samples->dishImageUrl($record),
                default => $this->samples->coverImageUrl(),
            }
        : null;

        if ($preview) {
            $data['isPreview'] = true;
            $data['siteImageUrl'] = fn (RestaurantSiteImage $image): string => route('site.media.preview', [$restaurant->slug, $image->key]);
            $data['legacyImageUrl'] = fn (string $path): string => route('theme-studio.legacy-media', [$restaurant->slug, basename($path)]);
        }

        return view('restaurant-site.home', $data);
    }
}
