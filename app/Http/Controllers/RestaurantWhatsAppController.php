<?php

namespace App\Http\Controllers;

use App\Models\Restaurant;
use App\Models\RestaurantWhatsAppConnection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\View\View;

class RestaurantWhatsAppController extends Controller
{
    public function index(Request $request, string $slug): View
    {
        $restaurant = $this->manageableRestaurant($request, $slug);

        return view('whatsapp.index', [
            'restaurant' => $restaurant,
            'connection' => $restaurant->whatsAppConnection,
            'canConnect' => $restaurant->serviceFeatureEnabled('whatsapp_automation'),
            'embeddedSignupEnabled' => (bool) config('services.whatsapp.enabled')
                && filled(config('services.whatsapp.app_id'))
                && filled(config('services.whatsapp.config_id')),
            'statusMessage' => session('status'),
            'errorMessage' => session('error'),
        ]);
    }

    public function start(Request $request, string $slug): RedirectResponse
    {
        $restaurant = $this->manageableRestaurant($request, $slug);
        abort_unless($restaurant->serviceFeatureEnabled('whatsapp_automation'), 403);
        abort_unless(config('services.whatsapp.enabled') && filled(config('services.whatsapp.app_id')) && filled(config('services.whatsapp.config_id')), 503);

        $state = Str::random(64);
        $request->session()->put('whatsapp_signup_state', [
            'state_hash' => hash('sha256', $state),
            'restaurant_id' => $restaurant->id,
            'user_id' => $request->user()->id,
            'expires_at' => now()->addMinutes(10)->timestamp,
        ]);

        return redirect()->route('whatsapp.settings.index', $slug)
            ->with('whatsapp_signup_state_token', $state);
    }

    public function complete(Request $request, string $slug): RedirectResponse
    {
        $restaurant = $this->manageableRestaurant($request, $slug);
        abort_unless($restaurant->serviceFeatureEnabled('whatsapp_automation'), 403);
        $pending = $request->session()->pull('whatsapp_signup_state');
        $data = $request->validate([
            'state' => ['required', 'string', 'size:64'],
            'code' => ['required', 'string', 'max:4096'],
            'business_account_id' => ['required', 'string', 'max:64'],
            'phone_number_id' => ['required', 'string', 'max:64'],
        ]);
        abort_unless(is_array($pending)
            && (int) ($pending['restaurant_id'] ?? 0) === $restaurant->id
            && (int) ($pending['user_id'] ?? 0) === $request->user()->id
            && (int) ($pending['expires_at'] ?? 0) >= now()->timestamp
            && hash_equals((string) ($pending['state_hash'] ?? ''), hash('sha256', $data['state'])), 419);

        $apiBase = 'https://graph.facebook.com/'.config('services.whatsapp.api_version');
        $tokenResponse = Http::asForm()->timeout(15)->get($apiBase.'/oauth/access_token', [
            'client_id' => config('services.whatsapp.app_id'),
            'client_secret' => config('services.whatsapp.app_secret'),
            'code' => $data['code'],
        ]);
        abort_unless($tokenResponse->successful() && is_string($tokenResponse->json('access_token')), 422);
        $accessToken = $tokenResponse->json('access_token');
        if (is_numeric($tokenResponse->json('expires_in'))) {
            $longLivedToken = Http::asForm()->timeout(15)->get($apiBase.'/oauth/access_token', [
                'grant_type' => 'fb_exchange_token',
                'client_id' => config('services.whatsapp.app_id'),
                'client_secret' => config('services.whatsapp.app_secret'),
                'fb_exchange_token' => $accessToken,
            ]);
            if ($longLivedToken->successful() && is_string($longLivedToken->json('access_token'))) {
                $accessToken = $longLivedToken->json('access_token');
            }
        }
        $asset = Http::withToken($accessToken)->timeout(15)->get($apiBase.'/'.$data['phone_number_id'], [
            'fields' => 'id,display_phone_number,verified_name,whatsapp_business_account',
        ]);
        abort_unless($asset->successful() && (string) $asset->json('id') === $data['phone_number_id'], 422);
        $wabaId = (string) ($asset->json('whatsapp_business_account.id') ?: $data['business_account_id']);
        abort_unless($wabaId === $data['business_account_id'], 422);

        $webhookSubscription = Http::withToken($accessToken)->timeout(15)
            ->post($apiBase.'/'.$wabaId.'/subscribed_apps');
        abort_unless($webhookSubscription->successful(), 422);

        RestaurantWhatsAppConnection::query()->updateOrCreate(['restaurant_id' => $restaurant->id], [
            'business_account_id' => $wabaId,
            'phone_number_id' => $data['phone_number_id'],
            'business_name' => $asset->json('verified_name'),
            'display_phone_number' => $asset->json('display_phone_number'),
            'access_token' => $accessToken,
            'status' => 'connected',
            'connected_at' => now(),
            'last_verified_at' => now(),
        ]);

        return redirect()->route('whatsapp.settings.index', $slug)->with('status', 'WhatsApp Business connected.');
    }

    public function disconnect(Request $request, string $slug): RedirectResponse
    {
        $restaurant = $this->manageableRestaurant($request, $slug);

        $restaurant->whatsAppConnection()->delete();
        $request->session()->forget('whatsapp_signup_state');

        return redirect()->route('whatsapp.settings.index', $slug)->with('status', 'WhatsApp Business has been disconnected.');
    }

    private function manageableRestaurant(Request $request, string $slug): Restaurant
    {
        $restaurant = $request->user()->restaurants()->where('slug', $slug)->firstOrFail();
        abort_unless($request->user()->restaurantRole($restaurant)?->canManageStaff(), 403);

        return $restaurant;
    }
}
