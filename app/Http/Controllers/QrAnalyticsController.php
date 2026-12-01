<?php

namespace App\Http\Controllers;

use App\Domain\Restaurants\QrScanReport;
use App\Domain\Restaurants\RestaurantQrDestination;
use App\Models\RestaurantQrCode;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class QrAnalyticsController extends Controller
{
    public function index(Request $request, string $slug, QrScanReport $report): View
    {
        $restaurant = $request->user()->restaurants()->where('slug', $slug)->firstOrFail();
        abort_unless($request->user()->restaurantRole($restaurant)?->canEditAppearance(), 403);

        $filters = $request->validate([
            'days' => ['nullable', 'string', Rule::in(['7', '30', '90'])],
            'grouping' => ['nullable', 'string', Rule::in(['day', 'month'])],
            'code' => ['nullable', 'string', 'regex:/\A(?:legacy|[1-9][0-9]{0,17})\z/'],
            'destination' => ['nullable', 'string', Rule::enum(RestaurantQrDestination::class)],
        ]);

        $days = (int) ($filters['days'] ?? 30);
        $grouping = $filters['grouping'] ?? 'day';
        $code = $filters['code'] ?? null;
        $destination = $filters['destination'] ?? null;
        $codes = RestaurantQrCode::where('restaurant_id', $restaurant->id)->orderBy('name')->orderBy('id')->get(['id', 'name', 'table_label']);
        if ($code !== null && $code !== 'legacy') {
            abort_unless($codes->contains(fn (RestaurantQrCode $item): bool => (string) $item->id === $code), 404);
        }

        return view('qr-analytics.index', $report->summarize($restaurant, $days, $grouping, $code, $destination) + [
            'restaurant' => $restaurant,
            'days' => $days,
            'grouping' => $grouping,
            'code' => $code,
            'destination' => $destination,
            'codes' => $codes,
            'destinationOptions' => RestaurantQrDestination::cases(),
            'retentionDays' => QrScanReport::RETENTION_DAYS,
        ]);
    }
}
