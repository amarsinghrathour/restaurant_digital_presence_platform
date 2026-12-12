<?php

namespace App\Http\Controllers;

use App\Domain\Restaurants\RecordRestaurantAudit;
use App\Models\Restaurant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RestaurantOrderPaymentController extends Controller
{
    public function index(Request $request, string $slug): View
    {
        $restaurant = $this->manageableRestaurant($request, $slug);
        $orders = $restaurant->orders()
            ->whereNotNull('bill_requested_at')
            ->whereIn('payment_status', ['pending', 'failed', 'paid'])
            ->with(['lines', 'paymentConfirmedBy'])
            ->orderByRaw("CASE WHEN payment_status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('placed_at')
            ->paginate(50)
            ->withQueryString();

        return view('restaurant-orders.payments', [
            'restaurant' => $restaurant,
            'orders' => $orders,
            'pendingCount' => $restaurant->orders()->whereNotNull('bill_requested_at')->whereIn('payment_status', ['unpaid', 'pending', 'failed'])->count(),
        ]);
    }

    public function update(Request $request, string $slug, int $order, RecordRestaurantAudit $audit): RedirectResponse
    {
        $restaurant = $this->manageableRestaurant($request, $slug);
        $data = $request->validate([
            'payment_status' => ['required', Rule::in(['paid', 'failed'])],
            'payment_method' => ['required_if:payment_status,paid', 'nullable', Rule::in(['upi', 'cash', 'card', 'other'])],
            'payment_reference' => ['nullable', 'string', 'max:100', 'regex:/\A[A-Za-z0-9][A-Za-z0-9 ._-]{0,99}\z/'],
        ]);

        DB::transaction(function () use ($request, $restaurant, $order, $data, $audit): void {
            $currentRestaurant = Restaurant::query()->lockForUpdate()->findOrFail($restaurant->id);
            abort_unless($request->user()->restaurantRole($currentRestaurant)?->canManageOrderPayments(), 403);

            $currentOrder = $currentRestaurant->orders()->whereNotNull('bill_requested_at')->lockForUpdate()->findOrFail($order);
            if ($currentOrder->payment_status === 'paid') {
                abort_if($data['payment_status'] !== 'paid', 409, 'A confirmed payment cannot be changed here.');

                return;
            }

            abort_unless(in_array($currentOrder->payment_status, ['unpaid', 'pending', 'failed'], true), 409, 'This order is not awaiting payment confirmation.');

            $previousStatus = $currentOrder->payment_status;
            $paymentConfirmed = $data['payment_status'] === 'paid';
            $currentOrder->forceFill([
                'payment_status' => $data['payment_status'],
                'payment_method' => $paymentConfirmed ? ($data['payment_method'] ?? $currentOrder->payment_method) : $currentOrder->payment_method,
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
                'payment_method' => $paymentConfirmed ? ($data['payment_method'] ?? $currentOrder->payment_method) : $currentOrder->payment_method,
            ]);
        }, attempts: 3);

        return redirect()->route('restaurant-orders.payments', $restaurant->slug)
            ->with('status', 'Payment status updated.');
    }

    public function evidence(Request $request, string $slug, int $order): StreamedResponse
    {
        $restaurant = $request->user()->restaurants()->where('slug', $slug)->firstOrFail();
        abort_unless($request->user()->restaurantRole($restaurant)?->canManageOrderPayments(), 403);
        $currentOrder = $restaurant->orders()->whereNotNull('bill_requested_at')->findOrFail($order);
        abort_unless(filled($currentOrder->payment_evidence_path), 404);
        abort_unless(Storage::disk('local')->exists($currentOrder->payment_evidence_path), 404);

        return Storage::disk('local')->download(
            $currentOrder->payment_evidence_path,
            'order-'.$currentOrder->id.'-payment-evidence.'.pathinfo($currentOrder->payment_evidence_path, PATHINFO_EXTENSION),
            [
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'",
            ],
        );
    }

    private function manageableRestaurant(Request $request, string $slug): Restaurant
    {
        $restaurant = $request->user()->restaurants()->where('slug', $slug)->firstOrFail();
        abort_unless($request->user()->restaurantRole($restaurant)?->canManageOrderPayments(), 403);

        return $restaurant;
    }
}
