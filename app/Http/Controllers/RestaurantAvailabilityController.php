<?php

namespace App\Http\Controllers;

use App\Domain\Availability\ManageAvailability;
use App\Domain\Availability\MenuAvailability;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\Restaurant;
use DateTimeZone;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RestaurantAvailabilityController extends Controller
{
    private const START_TIME = 'regex:/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D';

    private const END_TIME = 'regex:/^(?:(?:[01][0-9]|2[0-3]):[0-5][0-9]|24:00)$/D';

    public function __construct(private readonly ManageAvailability $availability) {}

    public function index(Request $request, string $slug): View
    {
        $restaurant = $this->restaurant($request, $slug);
        $menuList = Menu::where('restaurant_id', $restaurant->id)->orderBy('position')->orderBy('id')->get();
        $categoryList = $restaurant->categories()->orderBy('position')->orderBy('id')->get();
        $menuNames = $menuList->pluck('name', 'id');
        $availableNow = app(MenuAvailability::class)->availableFor($restaurant, [...$menuList, ...$categoryList]);

        return view('availability.index', compact('restaurant', 'menuList', 'menuNames', 'categoryList', 'availableNow'));
    }

    public function show(Request $request, string $slug, string $type, int $subject): View
    {
        $restaurant = $this->restaurant($request, $slug);
        $target = $this->subject($restaurant, $type, $subject);
        $windows = $this->availability->windows($restaurant, $target)
            ->orderBy('local_date')->orderBy('iso_weekday')->orderBy('starts_at_minute')->get();

        return view('availability.show', compact('restaurant', 'target', 'type', 'windows'));
    }

    public function store(Request $request, string $slug, string $type, int $subject): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $target = $this->subject($restaurant, $type, $subject);
        $data = $request->validate([
            'kind' => ['required', Rule::in(['weekly', 'opening', 'closure'])],
            'iso_weekday' => ['exclude_unless:kind,weekly', 'required', 'integer', 'between:1,7'],
            'local_date' => ['exclude_if:kind,weekly', 'required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'starts_at' => ['exclude_if:kind,closure', 'required', 'string', self::START_TIME],
            'ends_at' => ['exclude_if:kind,closure', 'required', 'string', self::END_TIME],
        ]);
        $this->availability->create($restaurant, $request->user(), $target, $data);

        return $this->back($restaurant, $type, $subject, 'Availability window saved.');
    }

    public function destroy(Request $request, string $slug, string $type, int $subject, int $window): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $target = $this->subject($restaurant, $type, $subject);
        $this->availability->delete($restaurant, $request->user(), $target, $window);

        return $this->back($restaurant, $type, $subject, 'Availability window removed.');
    }

    public function timezone(Request $request, string $slug): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $data = $request->validate([
            'timezone' => ['required', 'string', 'max:64', Rule::in(DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC))],
        ]);
        $this->availability->timezone($restaurant, $request->user(), $data['timezone']);

        return redirect()->route('availability.index', $restaurant->slug)->with('status', 'Restaurant time zone saved.');
    }

    private function restaurant(Request $request, string $slug): Restaurant
    {
        $restaurant = $request->user()->restaurants()->where('slug', $slug)->firstOrFail();
        abort_unless($request->user()->restaurantRole($restaurant)?->canEditMenu(), 403);

        return $restaurant;
    }

    private function subject(Restaurant $restaurant, string $type, int $subject): Menu|MenuCategory
    {
        return match ($type) {
            'menu' => Menu::where('restaurant_id', $restaurant->id)->findOrFail($subject),
            'category' => $restaurant->categories()->findOrFail($subject),
        };
    }

    private function back(Restaurant $restaurant, string $type, int $subject, string $message): RedirectResponse
    {
        return redirect()->route('availability.show', [$restaurant->slug, $type, $subject])->with('status', $message);
    }
}
