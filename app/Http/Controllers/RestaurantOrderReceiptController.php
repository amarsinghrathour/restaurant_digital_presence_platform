<?php

namespace App\Http\Controllers;

use App\Domain\Orders\RenderRestaurantOrderReceipt;
use App\Domain\Restaurants\RestaurantDomainPublicRouter;
use App\Domain\Restaurants\RestaurantRole;
use App\Models\RestaurantOrder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class RestaurantOrderReceiptController extends Controller
{
    public function __construct(
        private readonly RenderRestaurantOrderReceipt $renderReceipt,
        private readonly RestaurantDomainPublicRouter $domains,
    ) {}

    public function guest(Request $request, string $requestToken): Response
    {
        $restaurant = $this->domains->isPlatformHost($request->getHost())
            ? null
            : $this->domains->restaurantForRequest($request);
        $query = RestaurantOrder::query()->where('request_token_hash', hash('sha256', $requestToken));
        if ($restaurant !== null) {
            $query->where('restaurant_id', $restaurant->id);
        }

        $order = $query->with('lines')->firstOrFail();
        $restaurant ??= $order->restaurant;
        abort_unless($restaurant->serviceFeatureEnabled('order_receipts'), 404);

        return $this->attachment($order);
    }

    public function staff(Request $request, string $slug, int $order): Response
    {
        $restaurant = $request->user()->restaurants()->where('slug', $slug)->firstOrFail();
        $role = $request->user()->restaurantRole($restaurant);
        abort_unless(in_array($role, [RestaurantRole::Owner, RestaurantRole::Manager, RestaurantRole::Kitchen], true), 403);
        abort_unless($restaurant->serviceFeatureEnabled('order_receipts'), 404);
        $receiptOrder = $restaurant->orders()->with('lines')->findOrFail($order);

        return $this->attachment($receiptOrder);
    }

    private function attachment(RestaurantOrder $order): Response
    {
        $filenameKey = preg_replace('/[^A-Za-z0-9-]/', '', $order->order_number) ?: (string) $order->id;

        return response(($this->renderReceipt)($order), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="tableleaf-receipt-'.$filenameKey.'.pdf"',
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
