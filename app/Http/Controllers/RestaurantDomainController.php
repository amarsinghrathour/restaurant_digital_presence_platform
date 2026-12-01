<?php

namespace App\Http\Controllers;

use App\Domain\Plans\EnforceRestaurantPlanLimit;
use App\Domain\Plans\RestaurantPlanUsage;
use App\Domain\Restaurants\NormalizeRestaurantDomainName;
use App\Domain\Restaurants\RecordRestaurantAudit;
use App\Domain\Restaurants\RestaurantDomainPublicRouter;
use App\Domain\Restaurants\VerifyRestaurantDomainDns;
use App\Domain\Restaurants\VerifyRestaurantDomainTls;
use App\Models\Restaurant;
use App\Models\RestaurantDomain;
use App\Models\RestaurantPlan;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RestaurantDomainController extends Controller
{
    public function __construct(private readonly RecordRestaurantAudit $audit) {}

    public function index(Request $request, string $slug, RestaurantPlanUsage $usage): View
    {
        $restaurant = $this->restaurant($request, $slug);
        $plan = RestaurantPlan::findOrFail($restaurant->restaurant_plan_id);
        $domains = RestaurantDomain::where('restaurant_id', $restaurant->id)->orderBy('id')->get();

        return view('restaurant-domains.index', [
            'restaurant' => $restaurant,
            'domains' => $domains,
            'plan' => $plan,
            'usage' => $usage->forRestaurant($restaurant),
        ]);
    }

    public function store(
        Request $request,
        string $slug,
        NormalizeRestaurantDomainName $normalizer,
        RestaurantDomainPublicRouter $hosts,
        EnforceRestaurantPlanLimit $limits,
    ): RedirectResponse {
        $restaurant = $this->restaurant($request, $slug);
        $input = $request->validate(['domain' => 'required|string|max:253']);
        $domainName = $normalizer->normalize($input['domain']);
        if ($hosts->isPlatformHost($domainName)) {
            throw ValidationException::withMessages(['domain' => 'The platform website host cannot be assigned to a restaurant.']);
        }
        $verificationValue = 'tableleaf-verification='.Str::random(64);
        try {
            $restaurant->getConnection()->transaction(function () use (
                $restaurant, $request, $domainName, $verificationValue, $limits,
            ): void {
                $current = $restaurant->newQuery()->lockForUpdate()->findOrFail($restaurant->id);
                abort_unless($request->user()->restaurantRole($current)?->canEditAppearance(), 403);
                $expiredBefore = now()->subDay();
                RestaurantDomain::where('restaurant_id', $current->id)
                    ->whereNull('verified_at')->where('created_at', '<=', $expiredBefore)->delete();
                RestaurantDomain::where('domain', $domainName)
                    ->whereNull('verified_at')->where('created_at', '<=', $expiredBefore)->delete();
                if (RestaurantDomain::where('domain', $domainName)->exists()) {
                    throw ValidationException::withMessages(['domain' => 'This domain is already connected to a restaurant.']);
                }

                $limits->ensureAvailable($current, 'custom_domains');
                $record = RestaurantDomain::create([
                    'restaurant_id' => $current->id,
                    'domain' => $domainName,
                    'verification_value_hash' => hash_hmac('sha256', $verificationValue, (string) config('app.key')),
                ]);
                ($this->audit)($current, $request->user(), 'domain.created', ['domain' => $domainName]);
            });
        } catch (QueryException $exception) {
            if (! $this->isUniqueDomainViolation($exception)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['domain' => 'This domain is already connected to a restaurant.']);
        }

        return redirect()->route('restaurant-domains.index', $restaurant->slug)
            ->with('status', 'Domain added. Publish the TXT record below, then verify DNS ownership.')
            ->with('dns_record', [
                'name' => '_tableleaf-verify.'.$domainName,
                'value' => $verificationValue,
            ]);
    }

    public function verifyDns(
        Request $request,
        string $slug,
        int $domain,
        VerifyRestaurantDomainDns $verifier,
    ): RedirectResponse {
        $restaurant = $this->restaurant($request, $slug);
        $record = $this->domain($restaurant, $domain);
        abort_if($record->verified_at !== null, 409);
        if ($this->isExpiredPendingClaim($record)) {
            return redirect()->route('restaurant-domains.index', $slug)
                ->withErrors(['domain' => 'This ownership claim expired. Remove it and add the hostname again to receive a fresh TXT challenge.']);
        }

        if (! $verifier->hasMatchingTxtRecord($record)) {
            return redirect()->route('restaurant-domains.index', $slug)
                ->withErrors(['domain' => 'The TXT record was not found. Check its exact name and value, then retry after DNS propagation.']);
        }

        DB::transaction(function () use ($request, $restaurant, $record): void {
            $currentRestaurant = $restaurant->newQuery()->lockForUpdate()->findOrFail($restaurant->id);
            abort_unless($request->user()->restaurantRole($currentRestaurant)?->canEditAppearance(), 403);
            $current = RestaurantDomain::where('restaurant_id', $restaurant->id)
                ->lockForUpdate()->findOrFail($record->id);
            if ($current->verified_at === null && $this->isExpiredPendingClaim($current)) {
                throw ValidationException::withMessages([
                    'domain' => 'This ownership claim expired. Remove it and add the hostname again to receive a fresh TXT challenge.',
                ]);
            }

            if ($current->verified_at === null) {
                $current->forceFill(['verified_at' => now()])->save();
                ($this->audit)($restaurant, $request->user(), 'domain.dns_verified', ['domain' => $current->domain]);
            }
        });

        return redirect()->route('restaurant-domains.index', $slug)
            ->with('status', 'DNS ownership verified. Configure the domain and TLS certificate in Hostinger, then run the HTTPS preflight.');
    }

    public function verifyTls(
        Request $request,
        string $slug,
        int $domain,
        VerifyRestaurantDomainTls $verifier,
    ): RedirectResponse {
        $restaurant = $this->restaurant($request, $slug);
        $record = $this->domain($restaurant, $domain);
        abort_if($record->verified_at === null, 409);
        if (! $verifier->isReady($record)) {
            return redirect()->route('restaurant-domains.index', $slug)
                ->withErrors(['tls' => 'HTTPS is not ready yet. Check the Hostinger DNS target and install a valid certificate for this hostname.']);
        }

        DB::transaction(function () use ($request, $restaurant, $record): void {
            $currentRestaurant = $restaurant->newQuery()->lockForUpdate()->findOrFail($restaurant->id);
            abort_unless($request->user()->restaurantRole($currentRestaurant)?->canEditAppearance(), 403);
            $current = RestaurantDomain::where('restaurant_id', $restaurant->id)
                ->lockForUpdate()->findOrFail($record->id);
            if ($current->tls_verified_at === null) {
                $current->forceFill(['tls_verified_at' => now()])->save();
                ($this->audit)($restaurant, $request->user(), 'domain.tls_verified', ['domain' => $current->domain]);
            }
        });

        return redirect()->route('restaurant-domains.index', $slug)
            ->with('status', 'TLS preflight passed. This verified domain can now serve the restaurant website.');
    }

    public function destroy(Request $request, string $slug, int $domain): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        DB::transaction(function () use ($request, $restaurant, $domain): void {
            $currentRestaurant = $restaurant->newQuery()->lockForUpdate()->findOrFail($restaurant->id);
            abort_unless($request->user()->restaurantRole($currentRestaurant)?->canEditAppearance(), 403);
            $current = RestaurantDomain::where('restaurant_id', $restaurant->id)->lockForUpdate()->findOrFail($domain);
            ($this->audit)($restaurant, $request->user(), 'domain.removed', ['domain' => $current->domain]);
            $current->delete();
        });

        return redirect()->route('restaurant-domains.index', $slug)->with('status', 'Custom domain removed.');
    }

    private function restaurant(Request $request, string $slug): Restaurant
    {
        $restaurant = $request->user()->restaurants()->where('slug', $slug)->firstOrFail();
        abort_unless($request->user()->restaurantRole($restaurant)?->canEditAppearance(), 403);

        return $restaurant;
    }

    private function domain(Restaurant $restaurant, int $id): RestaurantDomain
    {
        return RestaurantDomain::where('restaurant_id', $restaurant->id)->findOrFail($id);
    }

    private function isUniqueDomainViolation(QueryException $exception): bool
    {
        return in_array((string) ($exception->errorInfo[1] ?? ''), ['19', '1062', '2067'], true);
    }

    private function isExpiredPendingClaim(RestaurantDomain $domain): bool
    {
        return $domain->created_at->lte(now()->subDay());
    }
}
