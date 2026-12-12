<?php

namespace App\Http\Controllers;

use App\Domain\Restaurants\RecordRestaurantAudit;
use App\Models\Restaurant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RestaurantOrderPaymentController extends Controller
{
    public function index(Request $request, string $slug): View
    {
        $restaurant = $this->manageableRestaurant($request, $slug);
        $orders = $restaurant->orders()
            ->where('payment_method', 'upi')
            ->whereIn('payment_status', ['pending', 'failed', 'paid'])
            ->with(['lines', 'paymentConfirmedBy'])
            ->orderByRaw("CASE WHEN payment_status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('placed_at')
            ->paginate(50)
            ->withQueryString();

        return view('restaurant-orders.payments', [
            'restaurant' => $restaurant,
            'orders' => $orders,
            'pendingCount' => $restaurant->orders()->where('payment_method', 'upi')->where('payment_status', 'pending')->count(),
        ]);
    }

    public function update(Request $request, string $slug, int $order, RecordRestaurantAudit $audit): RedirectResponse
    {
        $restaurant = $this->manageableRestaurant($request, $slug);
        $data = $request->validate([
            'payment_status' => ['required', Rule::in(['paid', 'failed'])],
            'payment_reference' => ['nullable', 'string', 'max:100', 'regex:/\A[A-Za-z0-9][A-Za-z0-9 ._-]{0,99}\z/'],
        ]);

        DB::transaction(function () use ($request, $restaurant, $order, $data, $audit): void {
            $currentRestaurant = Restaurant::query()->lockForUpdate()->findOrFail($restaurant->id);
            abort_unless($request->user()->restaurantRole($currentRestaurant)?->canManageStaff(), 403);

            $currentOrder = $currentRestaurant->orders()->where('payment_method', 'upi')->lockForUpdate()->findOrFail($order);
            if ($currentOrder->payment_status === 'paid') {
                abort_if($data['payment_status'] !== 'paid', 409, 'A confirmed payment cannot be changed here.');

                return;
            }

            abort_unless(in_array($currentOrder->payment_status, ['pending', 'failed'], true), 409, 'This order is not awaiting UPI payment confirmation.');

            $previousStatus = $currentOrder->payment_status;
            $paymentConfirmed = $data['payment_status'] === 'paid';
            $currentOrder->forceFill([
                'payment_status' => $data['payment_status'],
                'payment_confirmed_at' => $paymentConfirmed ? now() : null,
                'payment_confirmed_by_user_id' => $paymentConfirmed ? $request->user()->id : null,
                'payment_reference' => $paymentConfirmed && filled($data['payment_reference'] ?? null)
                    ? trim($data['payment_reference'])
                    : null,
            ])->save();

            $audit($currentRestaurant, $request->user(), $paymentConfirmed ? 'order.payment_confirmed' : 'order.payment_not_confirmed', [
                'order_id' => $currentOrder->id,
                'from_status' => $previousStatus,
                'to_status' => $data['payment_status'],
            ]);
        }, attempts: 3);

        return redirect()->route('restaurant-orders.payments', $restaurant->slug)
            ->with('status', 'UPI payment status updated.');
    }

    private function manageableRestaurant(Request $request, string $slug): Restaurant
    {
        $restaurant = $request->user()->restaurants()->where('slug', $slug)->firstOrFail();
        abort_unless($request->user()->restaurantRole($restaurant)?->canManageStaff(), 403);

        return $restaurant;
    }
}
