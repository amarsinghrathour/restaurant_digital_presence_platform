<?php

namespace App\Http\Middleware;

use App\Domain\Restaurants\RestaurantDomainPublicRouter;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTrustedRestaurantHost
{
    public function __construct(private readonly RestaurantDomainPublicRouter $domains) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $host = strtolower(rtrim($request->getHost(), '.'));
        if ($this->domains->isPlatformHost($host)) {
            return $next($request);
        }

        $domain = $this->domains->findForHost($host);
        abort_unless($domain !== null, 404);
        if (preg_match('/\A\.well-known\/tableleaf-domain-tls-check\/[a-f0-9]{64}\z/', $request->path()) === 1
            && in_array($request->method(), ['GET', 'HEAD'], true)) {
            abort_unless($domain->verified_at !== null && $request->isSecure(), 404);

            return $next($request);
        }

        abort_unless($domain->verified_at !== null && $domain->tls_verified_at !== null, 404);
        if (! $request->isSecure()) {
            return redirect()->to('https://'.$domain->domain.$request->getRequestUri(), 308);
        }

        abort_unless($this->isPublicRestaurantPath($request), 404);

        return $next($request);
    }

    private function isPublicRestaurantPath(Request $request): bool
    {
        $path = ltrim($request->path(), '/');
        if ($path === '') {
            return true;
        }

        $pageTypes = 'about|gallery|contact|location|hours|offers|privacy|terms';
        $patterns = [
            '/\Aorders\z/',
            '/\Aorder\/[A-Za-z0-9]{64}\z/',
            '/\Aorder\/[A-Za-z0-9]{64}\/status\z/',
            '/\Aorder\/[A-Za-z0-9]{64}\/receipt\.pdf\z/',
            '/\Amenu\z/',
            '/\Amenus\/[a-z0-9-]{1,100}\z/i',
            '/\Adish\/[0-9A-HJKMNP-TV-Z]{26}\z/i',
            '/\Asitemap\.xml\z/',
            '/\A(?:'.$pageTypes.')\z/',
            '/\Asite-media\/[0-9A-HJKMNP-TV-Z]{26}\z/i',
            '/\Alegacy-media\/[A-Za-z0-9]+\.(?:jpg|jpeg|png|webp)\z/i',
            '/\Aq\/[0-9A-HJKMNP-TV-Z]{26}\z/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $path) === 1) {
                if ($path === 'orders') {
                    return $request->isMethod('POST');
                }

                return in_array($request->method(), ['GET', 'HEAD'], true);
            }
        }

        return false;
    }
}
