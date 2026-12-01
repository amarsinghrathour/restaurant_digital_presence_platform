<?php

namespace App\Domain\Restaurants;

use App\Models\Restaurant;
use App\Models\RestaurantDomain;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class RestaurantDomainPublicRouter
{
    public function isPlatformHost(string $host): bool
    {
        $normalized = strtolower(rtrim($host, '.'));
        $platformHosts = array_values(array_filter(array_merge(
            [parse_url((string) config('app.url'), PHP_URL_HOST)],
            config('app.trusted_hosts', []),
        ), 'is_string'));
        $platformHosts = array_map(static fn (string $trustedHost): string => strtolower(rtrim($trustedHost, '.')), $platformHosts);

        return in_array($normalized, $platformHosts, true);
    }

    public function findForHost(string $host): ?RestaurantDomain
    {
        try {
            $normalized = app(NormalizeRestaurantDomainName::class)->normalize($host);
        } catch (ValidationException) {
            return null;
        }

        return RestaurantDomain::where('domain', $normalized)->first();
    }

    public function findForRequest(Request $request): ?RestaurantDomain
    {
        return $this->findForHost($request->getHost());
    }

    public function restaurantForRequest(Request $request): Restaurant
    {
        $domain = $this->findForRequest($request);
        abort_unless($domain?->verified_at !== null && $domain->tls_verified_at !== null, 404);
        abort_unless($request->isSecure(), 404);

        $restaurant = $domain->restaurant()->whereNotNull('published_at')->firstOrFail();
        $request->attributes->set('restaurant_domain', $domain);

        return $restaurant;
    }

    public function preferredOrigin(Restaurant $restaurant): ?string
    {
        $domain = RestaurantDomain::where('restaurant_id', $restaurant->id)
            ->whereNotNull('verified_at')->whereNotNull('tls_verified_at')->orderBy('id')->value('domain');

        return is_string($domain) ? 'https://'.$domain : null;
    }

    public function relativeLocationFor(Restaurant $restaurant, string $platformLocation): string
    {
        $prefix = '/r/'.rawurlencode($restaurant->slug);
        if (! str_starts_with($platformLocation, $prefix)) {
            return $platformLocation;
        }

        $boundary = substr($platformLocation, strlen($prefix), 1);
        if ($boundary !== '' && ! in_array($boundary, ['/', '?', '#'], true)) {
            return $platformLocation;
        }

        $location = substr($platformLocation, strlen($prefix));

        return $location === '' ? '/' : $location;
    }
}
