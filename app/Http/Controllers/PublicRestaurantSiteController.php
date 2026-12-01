<?php

namespace App\Http\Controllers;

use App\Domain\Restaurants\PublicRestaurantSite;
use App\Domain\Restaurants\RestaurantPageType;
use App\Models\Menu;
use Illuminate\Http\Response;
use Illuminate\View\View;

class PublicRestaurantSiteController extends Controller
{
    public function __construct(private readonly PublicRestaurantSite $site) {}

    public function home(string $slug): View
    {
        $restaurant = $this->site->restaurant($slug);
        $data = $this->site->viewData($restaurant, 'home', $this->site->canonical('site.home', [$slug]), $restaurant->name);
        $data['featuredDishes'] = $this->site->featured($restaurant);
        $data['featuredImages'] = $this->site->featuredImages($restaurant, $data['featuredDishes']);
        $data['openNow'] = $this->site->openNow($restaurant, $data['siteProfile']);

        return view('restaurant-site.home', $data);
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
}
