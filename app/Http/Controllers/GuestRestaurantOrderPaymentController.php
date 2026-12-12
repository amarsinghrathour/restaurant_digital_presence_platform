<?php

namespace App\Http\Controllers;

use App\Domain\Orders\BuildUpiPaymentQr;
use App\Domain\Restaurants\RecordRestaurantAudit;
use App\Domain\Restaurants\RestaurantDomainPublicRouter;
use App\Models\RestaurantOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class GuestRestaurantOrderPaymentController extends Controller
{
    public function __construct(
        private readonly RestaurantDomainPublicRouter $domains,
        private readonly BuildUpiPaymentQr $buildUpiPaymentQr,
        private readonly RecordRestaurantAudit $audit,
    ) {}

    public function requestBill(Request $request, string $requestToken): RedirectResponse
    {
        $order = $this->publicOrder($request, $requestToken);
        DB::transaction(function () use ($order, $requestToken): void {
            $currentOrder = RestaurantOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_if($currentOrder->payment_status === 'paid', 409, 'This order is already paid.');
            $allItemsServed = $currentOrder->lines()->exists()
                && $currentOrder->lines()->whereColumn('served_quantity', '<>', 'quantity')->doesntExist();
            abort_unless($allItemsServed, 409, 'Request the bill after all items have been served.');

            if ($currentOrder->bill_requested_at === null) {
                $currentOrder->forceFill([
                    'bill_requested_at' => now(),
                    'payment_status' => (int) ($currentOrder->grand_total_minor ?? $currentOrder->total_minor) > 0 ? 'pending' : 'not_required',
                ])->save();
                ($this->audit)($currentOrder->restaurant, null, 'order.bill_requested', [
                    'order_id' => $currentOrder->id,
                    'request_token_digest' => hash('sha256', $requestToken),
                ]);
            }
        }, attempts: 3);

        return redirect($this->confirmationUrl($request, $requestToken))
            ->with('status', 'Bill requested. Choose payment by UPI or pay the waiter.');
    }

    public function choosePaymentMethod(Request $request, string $requestToken): RedirectResponse
    {
        $data = $request->validate(['payment_method' => ['required', 'in:upi,at_restaurant']]);
        $order = $this->publicOrder($request, $requestToken);
        $supersededEvidencePath = DB::transaction(function () use ($order, $data): ?string {
            $currentOrder = RestaurantOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_unless($currentOrder->bill_requested_at !== null, 409, 'Request the bill before choosing a payment method.');
            abort_if($currentOrder->payment_status === 'paid', 409, 'This order is already paid.');
            abort_unless((int) ($currentOrder->grand_total_minor ?? $currentOrder->total_minor) > 0, 409, 'This order has no balance due.');
            abort_unless(in_array($currentOrder->payment_status, ['pending', 'failed'], true), 409);

            $paymentMethod = $data['payment_method'];
            if ($paymentMethod === 'upi' && ! filled($currentOrder->upi_vpa_snapshot)) {
                throw ValidationException::withMessages(['payment_method' => 'Online UPI payment is not configured for this order. Pay the waiter instead.']);
            }

            $supersededEvidencePath = $paymentMethod === 'at_restaurant' ? $currentOrder->payment_evidence_path : null;
            $currentOrder->forceFill([
                'payment_method' => $paymentMethod,
                'payment_status' => 'pending',
                'payment_due_at' => $paymentMethod === 'upi'
                    ? now()->addMinutes((int) ($currentOrder->payment_validity_minutes_snapshot ?? 15))
                    : null,
                'payment_evidence_path' => $paymentMethod === 'at_restaurant' ? null : $currentOrder->payment_evidence_path,
                'payment_evidence_uploaded_at' => $paymentMethod === 'at_restaurant' ? null : $currentOrder->payment_evidence_uploaded_at,
            ])->save();

            return $supersededEvidencePath;
        }, attempts: 3);

        if (filled($supersededEvidencePath)) {
            Storage::disk('local')->delete($supersededEvidencePath);
        }

        return redirect($this->confirmationUrl($request, $requestToken));
    }

    public function uploadEvidence(Request $request, string $requestToken): RedirectResponse
    {
        $data = $request->validate([
            'payment_evidence' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=5000,max_height=5000'],
        ]);
        $order = $this->publicOrder($request, $requestToken);
        abort_unless($order->bill_requested_at !== null && $order->payment_method === 'upi', 409);
        abort_unless(in_array($order->payment_status, ['pending', 'failed'], true), 409);

        $upload = $data['payment_evidence'];
        $directory = 'restaurant-order-payment-evidence/'.$order->restaurant_id.'/'.$order->id;
        $filename = (string) Str::ulid().'.'.$upload->extension();
        $newPath = Storage::disk('local')->putFileAs($directory, $upload, $filename);
        if (! is_string($newPath)) {
            throw new RuntimeException('The payment screenshot could not be stored.');
        }

        try {
            $oldPath = DB::transaction(function () use ($order, $newPath): ?string {
                $currentOrder = RestaurantOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                abort_unless($currentOrder->bill_requested_at !== null && $currentOrder->payment_method === 'upi', 409);
                abort_unless(in_array($currentOrder->payment_status, ['pending', 'failed'], true), 409);
                $existingPath = $currentOrder->payment_evidence_path;
                $currentOrder->forceFill([
                    'payment_evidence_path' => $newPath,
                    'payment_evidence_uploaded_at' => now(),
                ])->save();
                ($this->audit)($currentOrder->restaurant, null, 'order.payment_evidence_uploaded', [
                    'order_id' => $currentOrder->id,
                ]);

                return $existingPath;
            }, attempts: 3);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($newPath);

            throw $exception;
        }

        if (filled($oldPath)) {
            Storage::disk('local')->delete($oldPath);
        }

        return redirect($this->confirmationUrl($request, $requestToken))
            ->with('status', 'Screenshot uploaded for restaurant review. It does not confirm payment.');
    }

    private function publicOrder(Request $request, string $requestToken): RestaurantOrder
    {
        $query = RestaurantOrder::query()->where('request_token_hash', hash('sha256', $requestToken));
        if (! $this->domains->isPlatformHost($request->getHost())) {
            $restaurant = $this->domains->restaurantForRequest($request);
            $query->where('restaurant_id', $restaurant->id);
        }

        return $query->firstOrFail();
    }

    private function confirmationUrl(Request $request, string $requestToken): string
    {
        return $this->domains->isPlatformHost($request->getHost())
            ? route('guest-orders.confirmation', $requestToken)
            : route('restaurant-domain-public.order-confirmation', $requestToken);
    }
}
