<?php

namespace App\Http\Controllers;

use App\Domain\Pricing\Price;
use App\Domain\Pricing\UpdateRestaurantPrices;
use App\Models\Restaurant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RestaurantPricingController extends Controller
{
    private const TARGET_PATTERN = 'regex:/\A[1-9]\d{0,17}(?::[1-9]\d{0,17})?\z/';

    private const VARIANT_PATTERN = 'regex:/\A[1-9]\d{0,17}:[1-9]\d{0,17}\z/';

    public function __construct(private readonly UpdateRestaurantPrices $pricing) {}

    public function index(Request $request, string $slug): View
    {
        $restaurant = $this->authorizedRestaurant($request, $slug);
        $items = $restaurant->items()->with('variants')->orderBy('name')->orderBy('id')
            ->paginate(25, pageName: 'dishes')->withQueryString();

        $history = DB::table('menu_price_changes as changes')
            ->join('menu_items as dishes', 'dishes.id', '=', 'changes.menu_item_id')
            ->leftJoin('menu_item_variants as variants', 'variants.id', '=', 'changes.menu_item_variant_id')
            ->leftJoin('users', 'users.id', '=', 'changes.changed_by')
            ->where('changes.restaurant_id', $restaurant->getKey())
            ->select('changes.*', 'dishes.name as dish_name', 'variants.name as variant_name', 'users.name as actor_name')
            ->orderByDesc('changes.id')->paginate(20, pageName: 'history')->withQueryString();

        $scheduled = DB::table('menu_scheduled_prices as schedules')
            ->join('menu_items as dishes', 'dishes.id', '=', 'schedules.menu_item_id')
            ->leftJoin('menu_item_variants as variants', 'variants.id', '=', 'schedules.menu_item_variant_id')
            ->where('schedules.restaurant_id', $restaurant->getKey())
            ->where('schedules.status', 'pending')
            ->select('schedules.*', 'dishes.name as dish_name', 'variants.name as variant_name')
            ->orderBy('schedules.effective_at')->orderBy('schedules.id')
            ->paginate(20, pageName: 'scheduled')->withQueryString();

        return view('pricing.index', compact('restaurant', 'items', 'history', 'scheduled'));
    }

    public function update(Request $request, string $slug): RedirectResponse
    {
        $restaurant = $this->authorizedRestaurant($request, $slug);
        $data = $request->validate([
            'target' => ['required', 'string', self::TARGET_PATTERN],
            ...$this->priceRules(),
        ]);
        $this->pricing->setPrice($restaurant, $request->user(), $data['target'], $this->price($data));

        return $this->back($restaurant, 'Price saved.');
    }

    public function createVariant(Request $request, string $slug): RedirectResponse
    {
        $restaurant = $this->authorizedRestaurant($request, $slug);
        $data = $request->validate([
            'item' => ['required', 'integer', 'digits_between:1,18', 'min:1'],
            'name' => ['required', 'string', 'max:100'],
            ...$this->priceRules(),
        ]);
        $this->pricing->createVariant($restaurant, $request->user(), (int) $data['item'], $data['name'], $this->price($data));

        return $this->back($restaurant, 'Variant created.');
    }

    public function archiveVariant(Request $request, string $slug): RedirectResponse
    {
        $restaurant = $this->authorizedRestaurant($request, $slug);
        $data = $request->validate(['target' => ['required', 'string', self::VARIANT_PATTERN]]);
        $this->pricing->archiveVariant($restaurant, $data['target']);

        return $this->back($restaurant, 'Variant archived.');
    }

    public function bulk(Request $request, string $slug): RedirectResponse
    {
        $restaurant = $this->authorizedRestaurant($request, $slug);
        $data = $request->validate([
            'targets' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'targets.*' => ['required', 'string', 'distinct:strict', self::TARGET_PATTERN],
            'mode' => ['required', 'in:fixed,percent'],
            'adjustment' => ['required', 'string', Price::ADJUSTMENT_PATTERN],
        ]);
        $this->pricing->bulk($restaurant, $request->user(), $data['targets'], $data['mode'], Price::minor($data['adjustment']));

        return $this->back($restaurant, 'Selected prices saved.');
    }

    public function schedule(Request $request, string $slug): RedirectResponse
    {
        $restaurant = $this->authorizedRestaurant($request, $slug);
        $data = $request->validate([
            'target' => ['required', 'string', self::TARGET_PATTERN],
            'effective_at' => ['required', 'date_format:Y-m-d\TH:i'],
            ...$this->priceRules(),
        ]);
        $this->pricing->schedule(
            $restaurant,
            $request->user(),
            $data['target'],
            $this->price($data),
            CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $data['effective_at'], 'UTC'),
        );

        return $this->back($restaurant, 'Price scheduled.');
    }

    public function cancelSchedule(Request $request, string $slug, int $schedule): RedirectResponse
    {
        $restaurant = $this->authorizedRestaurant($request, $slug);
        $this->pricing->cancelSchedule($restaurant, $schedule);

        return $this->back($restaurant, 'Scheduled price cancelled.');
    }

    private function authorizedRestaurant(Request $request, string $slug): Restaurant
    {
        $user = $request->user();
        $restaurant = $user->restaurants()->where('slug', $slug)->firstOrFail();
        abort_unless($user->restaurantRole($restaurant)?->canEditPrices(), 403);

        return $restaurant;
    }

    /** @return array<string, list<string>> */
    private function priceRules(): array
    {
        return [
            'price' => ['required', 'string', Price::AMOUNT_PATTERN],
            'discount_price' => ['nullable', 'string', Price::AMOUNT_PATTERN],
        ];
    }

    /** @param array{price: string, discount_price?: string|null} $data */
    private function price(array $data): Price
    {
        return new Price(Price::minor($data['price']), isset($data['discount_price']) ? Price::minor($data['discount_price']) : null);
    }

    private function back(Restaurant $restaurant, string $message): RedirectResponse
    {
        return redirect()->route('workspace.pricing.index', $restaurant->slug)->with('status', $message);
    }
}
