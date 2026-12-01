<?php

namespace App\Http\Controllers;

use App\Domain\Restaurants\RecordRestaurantAudit;
use App\Domain\Restaurants\RestaurantPageType;
use App\Models\Restaurant;
use App\Models\RestaurantSitePage;
use App\Models\RestaurantSiteProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WebsiteSettingsController extends Controller
{
    public function __construct(private readonly RecordRestaurantAudit $audit) {}

    public function index(Request $request, string $slug): View
    {
        $restaurant = $this->resolveRestaurant($request, $slug);
        $profile = RestaurantSiteProfile::where('restaurant_id', $restaurant->id)->first();
        $pages = RestaurantSitePage::where('restaurant_id', $restaurant->id)
            ->get()->keyBy(fn (RestaurantSitePage $page): string => $page->type->value);

        return view('website-admin.index', [
            'restaurant' => $restaurant,
            'profile' => $profile,
            'pages' => $pages,
            'pageTypes' => RestaurantPageType::cases(),
            'days' => RestaurantSiteProfile::DAYS,
            'socialNetworks' => RestaurantSiteProfile::SOCIAL_NETWORKS,
        ]);
    }

    public function updateProfile(Request $request, string $slug): RedirectResponse
    {
        $restaurant = $this->resolveRestaurant($request, $slug);
        $input = $request->validateWithBag('profile', $this->profileRules());

        foreach (['amenities', 'cuisines', 'payment_methods'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = array_values(array_unique(array_filter(
                    array_map('trim', explode(',', $input[$field] ?? '')),
                    fn (string $value): bool => $value !== '',
                )));
            }
        }

        if (array_key_exists('opening_hours', $input)) {
            $input['opening_hours'] = array_filter($input['opening_hours'] ?? [], fn (array $window): bool => filled($window['opens'] ?? null));
        }

        if (array_key_exists('social_links', $input)) {
            $input['social_links'] = array_filter($input['social_links'] ?? [], fn (?string $url): bool => filled($url));
        }

        $restaurant->getConnection()->transaction(function () use ($restaurant, $request, $input): void {
            $profile = RestaurantSiteProfile::updateOrCreate(['restaurant_id' => $restaurant->id], $input);

            if ($profile->wasRecentlyCreated || $profile->wasChanged()) {
                ($this->audit)($restaurant, $request->user(), 'website.profile.updated');
            }
        });

        return redirect()->route('website.index', $restaurant->slug)->with('status', 'Restaurant profile saved.');
    }

    public function updatePage(Request $request, string $slug, RestaurantPageType $type): RedirectResponse
    {
        $restaurant = $this->resolveRestaurant($request, $slug);
        $input = $request->validateWithBag('page-'.$type->value, [
            'title' => 'nullable|string|max:120',
            'body' => 'nullable|string|max:12000',
            'enabled' => 'required|boolean',
            'position' => 'required|integer|between:0,999',
        ]);

        $restaurant->getConnection()->transaction(function () use ($restaurant, $request, $type, $input): void {
            $page = RestaurantSitePage::updateOrCreate([
                'restaurant_id' => $restaurant->id,
                'type' => $type,
            ], $input);

            if ($page->wasRecentlyCreated || $page->wasChanged()) {
                ($this->audit)($restaurant, $request->user(), 'website.page.updated', [
                    'type' => $type->value,
                    'enabled' => $page->enabled,
                ]);
            }
        });

        return redirect()->route('website.index', $restaurant->slug)->with('status', $type->label().' settings saved.');
    }

    private function resolveRestaurant(Request $request, string $slug): Restaurant
    {
        $user = $request->user();
        $restaurant = $user->restaurants()->where('slug', $slug)->firstOrFail();
        abort_unless($user->restaurantRole($restaurant)?->canEditAppearance(), 403);

        return $restaurant;
    }

    /** @return array<string, list<string>|string> */
    private function profileRules(): array
    {
        $phone = ['nullable', 'string', 'max:32', 'regex:/^\+?(?=(?:[^0-9]*[0-9]){7,15}[^0-9]*$)[0-9(). -]+$/D'];
        $rules = [
            'intro' => 'nullable|string|max:2400',
            'address' => 'nullable|string|max:1000',
            'phone' => $phone,
            'whatsapp' => $phone,
            'email' => 'nullable|email:rfc|max:255',
            'map_url' => 'nullable|url:http,https|max:2048',
            'reservation_url' => 'nullable|url:http,https|max:2048',
            'opening_hours' => 'nullable|array:'.implode(',', RestaurantSiteProfile::DAYS),
            'social_links' => 'nullable|array:'.implode(',', RestaurantSiteProfile::SOCIAL_NETWORKS),
            'social_links.*' => 'nullable|url:http,https|max:2048',
            'amenities' => 'nullable|string|max:400',
            'cuisines' => 'nullable|string|max:400',
            'payment_methods' => 'nullable|string|max:400',
        ];

        foreach (RestaurantSiteProfile::DAYS as $day) {
            $key = 'opening_hours.'.$day;
            $rules[$key] = 'array:opens,closes';
            $rules[$key.'.opens'] = 'nullable|required_with:'.$key.'.closes|date_format:H:i|different:'.$key.'.closes';
            $rules[$key.'.closes'] = 'nullable|required_with:'.$key.'.opens|date_format:H:i';
        }

        return $rules;
    }
}
