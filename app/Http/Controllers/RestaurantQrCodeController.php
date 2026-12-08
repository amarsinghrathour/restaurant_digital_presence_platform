<?php

namespace App\Http\Controllers;

use App\Domain\Plans\EnforceRestaurantPlanLimit;
use App\Domain\Restaurants\RecordRestaurantAudit;
use App\Domain\Restaurants\RestaurantQrColors;
use App\Domain\Restaurants\RestaurantQrDestination;
use App\Models\Restaurant;
use App\Models\RestaurantQrCode;
use App\Models\RestaurantSiteImage;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RestaurantQrCodeController extends Controller
{
    public function __construct(
        private readonly RecordRestaurantAudit $audit,
        private readonly EnforceRestaurantPlanLimit $planLimits,
    ) {}

    public function index(Request $request, string $slug): View
    {
        $restaurant = $this->restaurant($request, $slug);
        $codes = RestaurantQrCode::forRestaurant($restaurant)->with(['menu', 'category', 'table'])->orderByDesc('id')->paginate(15);

        return view('qr-codes.index', compact('restaurant', 'codes'));
    }

    public function create(Request $request, string $slug): View
    {
        return $this->editor($this->restaurant($request, $slug), new RestaurantQrCode);
    }

    public function store(Request $request, string $slug): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $this->assertTableDestinationAvailable($restaurant, $request);
        $data = $this->validated($request, $restaurant);

        $this->manage($request, $restaurant, function (Restaurant $current) use ($request, $data): void {
            $this->planLimits->ensureAvailable($current, 'qr_codes');
            $this->assertTableAssignmentAvailable($current, $data);
            $record = RestaurantQrCode::create(['restaurant_id' => $current->id] + $data);
            ($this->audit)($current, $request->user(), 'qr.created', ['code_id' => $record->id]);
        });

        return $this->back($restaurant, 'QR code created.');
    }

    public function edit(Request $request, string $slug, int $code): View
    {
        $restaurant = $this->restaurant($request, $slug);

        return $this->editor($restaurant, RestaurantQrCode::forRestaurant($restaurant)->findOrFail($code));
    }

    public function update(Request $request, string $slug, int $code): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $existingCode = RestaurantQrCode::forRestaurant($restaurant)->findOrFail($code);
        $this->assertTableDestinationAvailable($restaurant, $request, $existingCode);
        $data = $this->validated($request, $restaurant, $existingCode);

        $this->manage($request, $restaurant, function (Restaurant $current) use ($request, $code, $data): void {
            $record = RestaurantQrCode::forRestaurant($current)->lockForUpdate()->findOrFail($code);
            $this->assertTableAssignmentAvailable($current, $data, $record);
            $record->update($data);

            if ($record->wasChanged()) {
                ($this->audit)($current, $request->user(), 'qr.updated', ['code_id' => $record->id]);
            }
        });

        return $this->back($restaurant, 'QR code updated.');
    }

    public function changeActive(Request $request, string $slug, int $code): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $request->validate(['active' => 'required|boolean']);
        $active = $request->boolean('active');

        $this->manage($request, $restaurant, function (Restaurant $current) use ($request, $code, $active): void {
            $record = RestaurantQrCode::forRestaurant($current)->lockForUpdate()->findOrFail($code);
            if ($active && ! $record->active) {
                $this->planLimits->ensureAvailable($current, 'qr_codes');
            }
            $record->update(['active' => $active]);

            if ($record->wasChanged()) {
                ($this->audit)($current, $request->user(), $active ? 'qr.restored' : 'qr.deactivated', ['code_id' => $record->id]);
            }
        });

        return $this->back($restaurant, $active ? 'QR code restored.' : 'QR code deactivated.');
    }

    public function regenerate(Request $request, string $slug, int $code): RedirectResponse
    {
        $restaurant = $this->restaurant($request, $slug);
        $this->manage($request, $restaurant, function (Restaurant $current) use ($request, $code): void {
            $record = RestaurantQrCode::forRestaurant($current)->lockForUpdate()->findOrFail($code);
            $record->forceFill(['key' => (string) Str::ulid()])->save();
            ($this->audit)($current, $request->user(), 'qr.regenerated', ['code_id' => $record->id]);
        });

        return $this->back($restaurant, 'QR code regenerated. The previous link has expired.');
    }

    private function editor(Restaurant $restaurant, RestaurantQrCode $code): View
    {
        $tables = $restaurant->tables();
        if ($code->table_id !== null) {
            $tables->where(function ($query) use ($code): void {
                $query->where('active', true)->orWhereKey($code->table_id);
            });
        } else {
            $tables->where('active', true);
        }

        return view('qr-codes.editor', [
            'restaurant' => $restaurant,
            'code' => $code,
            'menus' => $restaurant->menus()->orderBy('position')->orderBy('id')->get(),
            'categories' => $restaurant->categories()->whereNotNull('menu_id')->orderBy('position')->orderBy('id')->with('menu')->get(),
            'tables' => $tables->orderBy('position')->orderBy('id')->get(),
            'hasLogo' => $this->hasLogo($restaurant),
            'destinations' => RestaurantQrDestination::cases(),
        ]);
    }

    /** @return array<string, string|bool|int|null> */
    private function validated(Request $request, Restaurant $restaurant, ?RestaurantQrCode $existingCode = null): array
    {
        $color = ['required', 'string', 'regex:/\A#[0-9a-f]{6}\z/i'];
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'destination' => ['required', 'string', Rule::enum(RestaurantQrDestination::class)],
            'menu_id' => [
                'exclude_unless:destination,menu,table', 'required_if:destination,menu', 'nullable', 'integer', 'min:1',
                Rule::exists('menus', 'id')->where('restaurant_id', $restaurant->id),
            ],
            'menu_category_id' => [
                'exclude_unless:destination,category', 'required', 'integer', 'min:1',
                Rule::exists('menu_categories', 'id')->where('restaurant_id', $restaurant->id)
                    ->whereNotNull('menu_id')->withoutTrashed(),
            ],
            'table_id' => [
                'exclude_unless:destination,table', 'required', 'integer', 'min:1',
                Rule::exists('restaurant_tables', 'id')->where('restaurant_id', $restaurant->id),
            ],
            'foreground' => $color,
            'background' => $color,
            'use_logo' => 'sometimes|boolean',
        ]);

        if (! RestaurantQrColors::areReadable($data['foreground'], $data['background'])) {
            throw ValidationException::withMessages([
                'foreground' => 'Use a darker foreground with at least 4.5 to 1 contrast against the background.',
            ]);
        }

        if ($request->boolean('use_logo') && ! $this->hasLogo($restaurant)) {
            throw ValidationException::withMessages(['use_logo' => 'Upload a restaurant logo before enabling it on a QR code.']);
        }

        $table = isset($data['table_id']) ? $restaurant->tables()->findOrFail($data['table_id']) : null;
        if ($table !== null && ! $table->active && $existingCode?->table_id !== $table->id) {
            throw ValidationException::withMessages(['table_id' => 'Choose an active table for a new or changed table QR code.']);
        }

        return array_merge(
            ['menu_id' => null, 'menu_category_id' => null, 'table_id' => null, 'table_label' => null, 'use_logo' => false],
            $data,
            ['table_label' => $table?->name],
            ['foreground' => strtolower($data['foreground']), 'background' => strtolower($data['background'])],
        );
    }

    private function hasLogo(Restaurant $restaurant): bool
    {
        return RestaurantSiteImage::forRestaurant($restaurant)->where('kind', 'logo')->exists();
    }

    private function assertTableDestinationAvailable(Restaurant $restaurant, Request $request, ?RestaurantQrCode $existingCode = null): void
    {
        if ($request->input('destination') === RestaurantQrDestination::Table->value) {
            if ($existingCode?->destination === RestaurantQrDestination::Table
                && (string) $request->input('table_id') === (string) $existingCode->table_id) {
                return;
            }

            abort_unless($restaurant->serviceFeatureEnabled('table_management'), 403);
        }
    }

    /** @param array<string, string|bool|int|null> $data */
    private function assertTableAssignmentAvailable(Restaurant $restaurant, array $data, ?RestaurantQrCode $existingCode = null): void
    {
        if ($data['destination'] !== RestaurantQrDestination::Table->value) {
            return;
        }

        $sameExistingTable = $existingCode?->destination === RestaurantQrDestination::Table
            && (string) $data['table_id'] === (string) $existingCode->table_id;
        abort_unless($restaurant->serviceFeatureEnabled('table_management') || $sameExistingTable, 403);
        $table = $restaurant->tables()->findOrFail($data['table_id']);

        if (! $table->active && $existingCode?->table_id !== $table->id) {
            throw ValidationException::withMessages(['table_id' => 'Choose an active table for a new or changed table QR code.']);
        }
    }

    private function restaurant(Request $request, string $slug): Restaurant
    {
        $restaurant = $request->user()->restaurants()->where('slug', $slug)->firstOrFail();
        abort_unless($request->user()->restaurantRole($restaurant)?->canEditAppearance(), 403);

        return $restaurant;
    }

    /** @param Closure(Restaurant): void $operation */
    private function manage(Request $request, Restaurant $restaurant, Closure $operation): void
    {
        $restaurant->getConnection()->transaction(function () use ($request, $restaurant, $operation): void {
            $current = $restaurant->newQuery()->lockForUpdate()->findOrFail($restaurant->id);
            abort_unless($request->user()->restaurantRole($current)?->canEditAppearance(), 403);

            $operation($current);
        });
    }

    private function back(Restaurant $restaurant, string $message): RedirectResponse
    {
        return redirect()->route('workspace.qr-codes.index', $restaurant->slug)->with('status', $message);
    }
}
