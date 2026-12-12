<?php

namespace App\Http\Controllers;

use App\Domain\Orders\RestaurantOrderStatus;
use App\Domain\Orders\TransitionRestaurantOrderLineStatus;
use App\Domain\Restaurants\RestaurantDomainPublicRouter;
use App\Models\Restaurant;
use App\Models\RestaurantOrder;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RestaurantOrderWorkflowController extends Controller
{
    public function __construct(
        private readonly TransitionRestaurantOrderLineStatus $transition,
        private readonly RestaurantDomainPublicRouter $domains,
    ) {}

    public function kitchen(Request $request, string $slug): View
    {
        $restaurant = $this->staffRestaurant($request, $slug);
        $this->authorizeKitchenAccess($request, $restaurant);
        abort_unless($restaurant->serviceFeatureEnabled('kitchen_display'), 404);
        $orders = $this->openOrders($restaurant);
        $pollUrl = route('restaurant-orders.kitchen.poll', $restaurant->slug);
        $receiptsEnabled = $restaurant->serviceFeatureEnabled('order_receipts');
        $canServeOrderItems = $request->user()->restaurantRole($restaurant)?->canServeOrderItems() ?? false;

        return view('restaurant-orders.kitchen', compact('restaurant', 'orders', 'pollUrl', 'receiptsEnabled', 'canServeOrderItems'));
    }

    public function kitchenPoll(Request $request, string $slug): JsonResponse
    {
        $restaurant = $this->staffRestaurant($request, $slug);
        $this->authorizeKitchenAccess($request, $restaurant);
        abort_unless($restaurant->serviceFeatureEnabled('kitchen_display'), 404);

        return response()->json([
            'data' => $this->orderList($this->openOrders($restaurant)),
            'receipts_enabled' => $restaurant->serviceFeatureEnabled('order_receipts'),
        ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function updateLineStatus(Request $request, string $slug, int $order, int $line): RedirectResponse|JsonResponse
    {
        $restaurant = $this->staffRestaurant($request, $slug);
        $data = $request->validate([
            'status' => ['required', Rule::enum(RestaurantOrderStatus::class)],
            'quantity' => ['sometimes', 'integer', 'min:1', 'max:65535'],
        ]);
        ($this->transition)(
            $restaurant,
            $request->user(),
            $order,
            $line,
            RestaurantOrderStatus::from($data['status']),
            isset($data['quantity']) ? (int) $data['quantity'] : null,
        );

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Order item status updated.']);
        }

        return redirect()->route('restaurant-orders.kitchen', $restaurant->slug)->with('status', 'Order item status updated.');
    }

    public function guestStatus(Request $request, string $requestToken): JsonResponse
    {
        $restaurant = $this->domains->isPlatformHost($request->getHost())
            ? null
            : $this->domains->restaurantForRequest($request);
        $query = RestaurantOrder::query()->where('request_token_hash', hash('sha256', $requestToken));
        if ($restaurant !== null) {
            $query->where('restaurant_id', $restaurant->id);
        }
        $order = $query->with('lines')->firstOrFail();
        $restaurant = $order->restaurant;
        abort_unless($restaurant->serviceFeatureEnabled('customer_order_tracking'), 404);

        return response()->json(['data' => $this->orderData($order, includeRestaurant: true)])
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }

    private function staffRestaurant(Request $request, string $slug): Restaurant
    {
        return $request->user()->restaurants()->where('slug', $slug)->firstOrFail();
    }

    private function authorizeKitchenAccess(Request $request, Restaurant $restaurant): void
    {
        abort_unless($request->user()->restaurantRole($restaurant)?->canManageOrderStatuses(), 403);
    }

    /** @return Collection<int, RestaurantOrder> */
    private function openOrders(Restaurant $restaurant): Collection
    {
        return $restaurant->orders()->whereIn('status', [
            RestaurantOrderStatus::Submitted->value,
            RestaurantOrderStatus::Preparing->value,
            RestaurantOrderStatus::Ready->value,
        ])->with('lines')->orderBy('placed_at')->limit(100)->get();
    }

    /** @param Collection<int, RestaurantOrder> $orders
     * @return list<array{order: array<string, mixed>, lines: list<array<string, mixed>>}>
     */
    private function orderList(Collection $orders): array
    {
        return $orders->map(fn (RestaurantOrder $order): array => $this->orderData($order))->values()->all();
    }

    /** @return array{order: array<string, mixed>, lines: list<array<string, mixed>>} */
    private function orderData(RestaurantOrder $order, bool $includeRestaurant = false): array
    {
        $orderData = [
            'id' => $order->id,
            'number' => $order->display_number ?: $order->order_number,
            'status' => $order->status,
            'table_name' => $order->table_name,
            'placed_at' => $order->placed_at?->toIso8601String(),
            'updated_at' => $order->status_updated_at?->toIso8601String(),
            'payment_status' => $order->payment_status,
            'payment_method' => $order->payment_method,
            'bill_requested_at' => $order->bill_requested_at?->toIso8601String(),
        ];
        if ($includeRestaurant) {
            $orderData['restaurant_name'] = $order->restaurant_name;
        }

        return [
            'order' => $orderData,
            'lines' => $order->lines->map(fn ($line): array => [
                'id' => $line->id,
                'name' => $line->item_name,
                'variant_name' => $line->variant_name,
                'quantity' => $line->quantity,
                'submitted_quantity' => $line->submitted_quantity,
                'preparing_quantity' => $line->preparing_quantity,
                'ready_quantity' => $line->ready_quantity,
                'served_quantity' => $line->served_quantity,
                'status' => $line->status,
                'updated_at' => $line->status_updated_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }
}
