<?php

namespace App\Http\Controllers;

use App\Domain\Restaurants\RecordRestaurantAudit;
use App\Models\Restaurant;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RestaurantTableController extends Controller
{
    public function __construct(private readonly RecordRestaurantAudit $audit) {}

    public function index(Request $request, string $slug): View
    {
        $restaurant = $this->restaurant($request, $slug);
        $tables = $restaurant->tables()->orderBy('position')->orderBy('id')->paginate(25);

        return view('tables.index', compact('restaurant', 'tables'));
    }

    public function store(Request $request, string $slug): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);

        try {
            DB::transaction(function () use ($request, $restaurant): void {
                $current = Restaurant::query()->lockForUpdate()->findOrFail($restaurant->id);
                $this->authorizeManagement($request, $current);
                $data = $request->validate([
                    'name' => [
                        'required', 'string', 'max:80',
                        Rule::unique('restaurant_tables', 'name')->where('restaurant_id', $current->id),
                    ],
                    'position' => ['nullable', 'integer', 'min:0', 'max:65535'],
                ]);

                $table = $current->tables()->create([
                    'name' => trim($data['name']),
                    'position' => $data['position'] ?? 0,
                ]);
                ($this->audit)($current, $request->user(), 'restaurant.table_created', [
                    'table_id' => $table->id,
                    'name' => $table->name,
                ]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            return back()->withErrors(['name' => 'A table with this name already exists.'])->withInput();
        }

        return $this->back($restaurant, 'Table created.');
    }

    public function update(Request $request, string $slug, int $table): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);

        try {
            DB::transaction(function () use ($request, $restaurant, $table): void {
                $current = Restaurant::query()->lockForUpdate()->findOrFail($restaurant->id);
                $this->authorizeManagement($request, $current);
                $record = $current->tables()->lockForUpdate()->findOrFail($table);
                $data = $request->validate([
                    'name' => [
                        'required', 'string', 'max:80',
                        Rule::unique('restaurant_tables', 'name')->where('restaurant_id', $current->id)->ignore($record->id),
                    ],
                    'position' => ['required', 'integer', 'min:0', 'max:65535'],
                ]);
                $record->update([
                    'name' => trim($data['name']),
                    'position' => $data['position'],
                ]);

                if ($record->wasChanged()) {
                    ($this->audit)($current, $request->user(), 'restaurant.table_updated', [
                        'table_id' => $record->id,
                        'name' => $record->name,
                    ]);
                }
            }, 3);
        } catch (UniqueConstraintViolationException) {
            return back()->withErrors(['name' => 'A table with this name already exists.'])->withInput();
        }

        return $this->back($restaurant, 'Table saved.');
    }

    public function changeActive(Request $request, string $slug, int $table): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $request->validate(['active' => ['required', 'boolean']]);
        $active = $request->boolean('active');

        DB::transaction(function () use ($request, $restaurant, $table, $active): void {
            $current = Restaurant::query()->lockForUpdate()->findOrFail($restaurant->id);
            $this->authorizeManagement($request, $current);
            $record = $current->tables()->lockForUpdate()->findOrFail($table);
            $record->update(['active' => $active]);

            if ($record->wasChanged('active')) {
                ($this->audit)($current, $request->user(), $active ? 'restaurant.table_activated' : 'restaurant.table_deactivated', [
                    'table_id' => $record->id,
                    'name' => $record->name,
                ]);
            }
        }, 3);

        return $this->back($restaurant, $active ? 'Table activated.' : 'Table deactivated.');
    }

    private function restaurant(Request $request, string $slug): Restaurant
    {
        $restaurant = $request->user()->restaurants()->where('slug', $slug)->firstOrFail();
        $this->authorizeManagement($request, $restaurant);

        return $restaurant;
    }

    private function authorizeManagement(Request $request, Restaurant $restaurant): void
    {
        abort_unless($request->user()->restaurantRole($restaurant)?->canEditAppearance(), 403);
        abort_unless($restaurant->serviceFeatureEnabled('table_management'), 403);
    }

    private function back(Restaurant $restaurant, string $message): RedirectResponse
    {
        return redirect()->route('restaurant-tables.index', $restaurant->slug)->with('status', $message);
    }
}
