<?php

namespace App\Http\Controllers;

use App\Domain\Orders\RenderRestaurantOrderThermalReceipt;
use App\Domain\Restaurants\RestaurantDomainPublicRouter;
use App\Domain\Restaurants\RestaurantRole;
use App\Models\RestaurantOrder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class RestaurantOrderReceiptController extends Controller
{
    public function __construct(
        private readonly RenderRestaurantOrderThermalReceipt $renderThermalReceipt,
        private readonly RestaurantDomainPublicRouter $domains,
    ) {}

    public function guest(Request $request, string $requestToken, string $format = 'pdf'): Response
    {
        $restaurant = $this->domains->isPlatformHost($request->getHost())
            ? null
            : $this->domains->restaurantForRequest($request);
        $query = RestaurantOrder::query()->where('request_token_hash', hash('sha256', $requestToken));
        if ($restaurant !== null) {
            $query->where('restaurant_id', $restaurant->id);
        }

        $order = $query->with(['lines', 'taxes'])->firstOrFail();
        abort_unless($order->bill_requested_at !== null, 404);
        $restaurant ??= $order->restaurant;
        abort_unless($restaurant->serviceFeatureEnabled('order_receipts'), 404);

        return $this->attachment($order, $format);
    }

    public function staff(Request $request, string $slug, int $order, string $format = 'pdf'): Response
    {
        $restaurant = $request->user()->restaurants()->where('slug', $slug)->firstOrFail();
        $role = $request->user()->restaurantRole($restaurant);
        abort_unless(in_array($role, [RestaurantRole::Owner, RestaurantRole::Manager, RestaurantRole::Kitchen, RestaurantRole::Waiter], true), 403);
        abort_unless($restaurant->serviceFeatureEnabled('order_receipts'), 404);
        $receiptOrder = $restaurant->orders()->with(['lines', 'taxes'])->findOrFail($order);

        return $this->attachment($receiptOrder, $format);
    }

    private function attachment(RestaurantOrder $order, string $format = 'pdf'): Response
    {
        $filenameKey = preg_replace('/[^A-Za-z0-9-]/', '', $order->display_number ?: $order->order_number) ?: (string) $order->id;
        $content = match ($format) {
            'svg' => $this->renderThermalReceipt->svg($order),
            'png' => $this->renderThermalReceipt->png($order),
            default => $this->renderThermalReceipt->pdf($order),
        };
        $contentType = match ($format) {
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            default => 'application/pdf',
        };
        $filename = 'tableleaf-receipt-'.$filenameKey.'.'.$format;

        return response($content, 200, [
            'Content-Type' => $contentType,
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src data:",
        ]);
    }
}
