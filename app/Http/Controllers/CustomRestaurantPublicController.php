<?php

namespace App\Http\Controllers;

use App\Domain\Restaurants\RestaurantDomainPublicRouter;
use App\Domain\Restaurants\RestaurantPageType;
use App\Models\Restaurant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomRestaurantPublicController extends Controller
{
    public function __construct(
        private readonly RestaurantDomainPublicRouter $domains,
        private readonly PublicRestaurantSiteController $site,
        private readonly PublicMenuController $menu,
        private readonly PublicSiteMediaController $media,
    ) {}

    public function home(Request $request): View
    {
        return $this->site->home($this->restaurant($request)->slug);
    }

    public function menu(Request $request): View
    {
        return $this->menu->default($request, $this->restaurant($request)->slug);
    }

    public function alternateMenu(Request $request, string $menuSlug): View
    {
        return $this->menu->alternate($request, $this->restaurant($request)->slug, $menuSlug);
    }

    public function dish(Request $request, string $publicId): View
    {
        return $this->menu->dish($this->restaurant($request)->slug, $publicId);
    }

    public function page(Request $request, string $type): View
    {
        return $this->site->page($this->restaurant($request)->slug, RestaurantPageType::from($type));
    }

    public function sitemap(Request $request): Response
    {
        return $this->site->sitemap($this->restaurant($request)->slug);
    }

    public function siteMedia(Request $request, string $key): StreamedResponse
    {
        return $this->media->show($this->restaurant($request)->slug, $key);
    }

    public function legacyMedia(Request $request, string $file): StreamedResponse
    {
        return $this->menu->media($this->restaurant($request)->slug, $file);
    }

    public function tlsProbe(Request $request, string $proof): Response
    {
        $domain = $this->domains->findForRequest($request);
        $nonce = $request->query('nonce');
        abort_unless($request->isSecure() && $domain?->verified_at !== null
            && is_string($nonce) && preg_match('/\A[a-f0-9]{64}\z/', $nonce) === 1
            && hash_equals($domain->verification_value_hash, $proof), 404);

        $responseProof = hash_hmac(
            'sha256',
            $domain->domain."\n".$proof."\n".$nonce,
            (string) config('app.key'),
        );

        return response($responseProof, 200, [
            'Cache-Control' => 'no-store',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function restaurant(Request $request): Restaurant
    {
        return $this->domains->restaurantForRequest($request);
    }
}
