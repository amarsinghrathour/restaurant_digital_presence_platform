<?php

namespace App\Http\Controllers;

use App\Domain\Orders\AppendGuestRestaurantOrderItems;
use App\Domain\Orders\BuildUpiPaymentQr;
use App\Domain\Orders\PlaceGuestRestaurantOrder;
use App\Domain\Restaurants\PublicRestaurantSite;
use App\Domain\Restaurants\RestaurantDomainPublicRouter;
use App\Models\Restaurant;
use App\Models\RestaurantOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class GuestRestaurantOrderController extends Controller
{
    public function __construct(
        private readonly PlaceGuestRestaurantOrder $placeOrder,
        private readonly AppendGuestRestaurantOrderItems $appendOrderItems,
        private readonly BuildUpiPaymentQr $buildUpiPaymentQr,
        private readonly PublicRestaurantSite $site,
        private readonly RestaurantDomainPublicRouter $domains,
    ) {}

    public function store(Request $request, string $slug): RedirectResponse
    {
        $restaurant = $this->site->restaurant($slug);

        return $this->submit($request, $restaurant);
    }

    public function storeOnCustomDomain(Request $request): RedirectResponse
    {
        return $this->submit($request, $this->domains->restaurantForRequest($request));
    }

    public function confirmation(Request $request, string $requestToken): Response
    {
        $restaurant = $this->domains->isPlatformHost($request->getHost())
            ? null
            : $this->domains->restaurantForRequest($request);
        $orderQuery = RestaurantOrder::query()->where('request_token_hash', hash('sha256', $requestToken));
        if ($restaurant !== null) {
            $orderQuery->where('restaurant_id', $restaurant->id);
        }

        $order = $orderQuery->with(['restaurant', 'lines', 'taxes'])->firstOrFail();
        $restaurant = $order->restaurant;
        $restaurant->name = $order->restaurant_name;
        $orderReference = $order->display_number ?: $order->order_number;
        $orderMenu = $restaurant->menus()->whereKey($order->menu_id)->first();
        $menuRouteName = $orderMenu !== null && ! $orderMenu->is_default ? 'menu.alternate' : 'menu.show';
        $menuRouteParameters = $menuRouteName === 'menu.alternate'
            ? [$restaurant->slug, $orderMenu->slug]
            : [$restaurant->slug];
        $routeName = $this->domains->isPlatformHost($request->getHost())
            ? 'guest-orders.confirmation'
            : 'restaurant-domain-public.order-confirmation';
        $canonical = $this->site->canonical($routeName, ['requestToken' => $requestToken]);
        $customerTrackingEnabled = $restaurant->serviceFeatureEnabled('customer_order_tracking');
        $receiptsEnabled = $restaurant->serviceFeatureEnabled('order_receipts');
        $statusRoute = $this->domains->isPlatformHost($request->getHost())
            ? 'guest-orders.status'
            : 'restaurant-domain-public.order-status';
        $paymentQrRoute = $this->domains->isPlatformHost($request->getHost())
            ? 'guest-orders.payment-qr'
            : 'restaurant-domain-public.order-payment-qr';
        $receiptRoute = $this->domains->isPlatformHost($request->getHost())
            ? 'guest-orders.receipt'
            : 'restaurant-domain-public.order-receipt';
        $receiptFormatRoute = $this->domains->isPlatformHost($request->getHost())
            ? 'guest-orders.receipt-format'
            : 'restaurant-domain-public.order-receipt-format';
        $paymentWindowOpen = $order->payment_method === 'upi'
            && $order->payment_status === 'pending'
            && $order->bill_requested_at !== null
            && $order->payment_due_at?->isFuture() === true;
        $upiPayment = $paymentWindowOpen
            ? ($this->buildUpiPaymentQr)(
                (string) $order->upi_vpa_snapshot,
                (string) $order->upi_payee_name_snapshot,
                (int) ($order->grand_total_minor ?? $order->total_minor),
                $orderReference,
            )
            : null;

        return response()->view('guest-orders.confirmation', $this->site->viewData(
            $restaurant,
            'menu',
            $canonical,
            'Order '.$orderReference.' · '.$restaurant->name,
            'Your order has been sent to '.$restaurant->name.'.',
        ) + [
            'order' => $order,
            'tableKey' => $order->table->public_key,
            'menuId' => $order->menu_id,
            'menuUrl' => $this->site->publicUrl($menuRouteName, $menuRouteParameters).'?'.http_build_query([
                'table_key' => $order->table->public_key,
            ], '', '&', PHP_QUERY_RFC3986),
            'addMoreItemsUrl' => $this->site->publicUrl($menuRouteName, $menuRouteParameters).'?'.http_build_query([
                'table_key' => $order->table->public_key,
                'order_token' => $requestToken,
            ], '', '&', PHP_QUERY_RFC3986),
            'canAppendItems' => $restaurant->serviceFeatureEnabled('guest_ordering')
                && $order->bill_requested_at === null
                && $order->payment_status !== 'paid',
            'orderStorageKey' => 'tableleaf-order-'.$restaurant->slug.'-'.$order->table->public_key.'-'.$order->menu_id,
            'customerTrackingEnabled' => $customerTrackingEnabled,
            'billRequested' => $order->bill_requested_at !== null,
            'requestBillUrl' => $this->site->publicUrl(
                $this->domains->isPlatformHost($request->getHost()) ? 'guest-orders.request-bill' : 'restaurant-domain-public.order-request-bill',
                ['requestToken' => $requestToken],
            ),
            'paymentMethodUrl' => $this->site->publicUrl(
                $this->domains->isPlatformHost($request->getHost()) ? 'guest-orders.payment-method' : 'restaurant-domain-public.order-payment-method',
                ['requestToken' => $requestToken],
            ),
            'paymentEvidenceUrl' => $this->site->publicUrl(
                $this->domains->isPlatformHost($request->getHost()) ? 'guest-orders.payment-evidence' : 'restaurant-domain-public.order-payment-evidence',
                ['requestToken' => $requestToken],
            ),
            'paymentWindowOpen' => $paymentWindowOpen,
            'paymentWindowExpired' => $order->payment_method === 'upi'
                && $order->payment_status === 'pending'
                && $order->payment_due_at !== null
                && ! $order->payment_due_at->isFuture(),
            'upiPaymentUri' => $upiPayment['uri'] ?? null,
            'upiPaymentQrUrl' => $paymentWindowOpen
                ? $this->site->publicUrl($paymentQrRoute, ['requestToken' => $requestToken])
                : null,
            'statusUrl' => $customerTrackingEnabled
                ? $this->site->publicUrl($statusRoute, ['requestToken' => $requestToken])
                : null,
            'receiptsEnabled' => $receiptsEnabled,
            'receiptUrl' => $receiptsEnabled && $order->bill_requested_at !== null
                ? $this->site->publicUrl($receiptRoute, ['requestToken' => $requestToken])
                : null,
            'receiptFormatUrls' => $receiptsEnabled && $order->bill_requested_at !== null ? [
                'png' => $this->site->publicUrl($receiptFormatRoute, ['requestToken' => $requestToken, 'format' => 'png']),
                'svg' => $this->site->publicUrl($receiptFormatRoute, ['requestToken' => $requestToken, 'format' => 'svg']),
            ] : [],
        ], headers: [
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function paymentQr(Request $request, string $requestToken): Response
    {
        $restaurant = $this->domains->isPlatformHost($request->getHost())
            ? null
            : $this->domains->restaurantForRequest($request);
        $query = RestaurantOrder::query()->where('request_token_hash', hash('sha256', $requestToken));
        if ($restaurant !== null) {
            $query->where('restaurant_id', $restaurant->id);
        }
        $order = $query->firstOrFail();
        abort_unless($order->bill_requested_at !== null && $order->payment_method === 'upi' && $order->payment_status === 'pending', 404);
        abort_if($order->payment_due_at === null || ! $order->payment_due_at->isFuture(), 410);

        abort_unless(filled($order->upi_vpa_snapshot) && filled($order->upi_payee_name_snapshot), 404);

        $qr = ($this->buildUpiPaymentQr)(
            (string) $order->upi_vpa_snapshot,
            (string) $order->upi_payee_name_snapshot,
            (int) ($order->grand_total_minor ?? $order->total_minor),
            $order->display_number ?: $order->order_number,
        );
        $filename = 'tableleaf-order-'.preg_replace('/[^A-Za-z0-9-]/', '', $order->display_number ?: $order->order_number).'-upi.svg';

        return response($qr['svg'], 200, [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function appendItems(Request $request, string $requestToken): RedirectResponse
    {
        $validated = $request->validate([
            'menu_id' => ['required', 'integer', 'min:1'],
            'table_key' => ['required', 'string', 'regex:/\A[0-9A-HJKMNP-TV-Z]{26}\z/i'],
            'submission_token' => ['required', 'string', 'regex:/\A[A-Za-z0-9]{64}\z/'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*' => ['required', 'array:public_id,quantity,variant_id'],
            'items.*.public_id' => ['required', 'string', 'regex:/\A[0-9A-HJKMNP-TV-Z]{26}\z/i'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10'],
            'items.*.variant_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);
        $validated['menu_id'] = (int) $validated['menu_id'];
        foreach ($validated['items'] as $index => $item) {
            $validated['items'][$index]['quantity'] = (int) $item['quantity'];
            if (isset($item['variant_id'])) {
                $validated['items'][$index]['variant_id'] = (int) $item['variant_id'];
            }
        }

        $order = $this->publicOrder($request, $requestToken);
        ($this->appendOrderItems)($order->restaurant, $order, $validated);
        $routeName = $this->domains->isPlatformHost($request->getHost())
            ? 'guest-orders.confirmation'
            : 'restaurant-domain-public.order-confirmation';

        return redirect(route($routeName, ['requestToken' => $requestToken], absolute: false))
            ->header('Cache-Control', 'no-store')
            ->with('status', 'Additional items were sent to the kitchen.');
    }

    /** @return array{menu_id: int, table_key: string, request_token: string, customer_phone_e164?: string|null, whatsapp_order_updates_opt_in?: bool, items: list<array{public_id: string, quantity: int, variant_id?: int|null}>} */
    private function validatedInput(Request $request): array
    {
        $validated = $request->validate([
            'menu_id' => ['required', 'integer', 'min:1'],
            'table_key' => ['required', 'string', 'regex:/\A[0-9A-HJKMNP-TV-Z]{26}\z/i'],
            'request_token' => ['required', 'string', 'regex:/\A[A-Za-z0-9]{64}\z/'],
            'customer_phone_e164' => ['nullable', 'string', 'regex:/\A\+[1-9][0-9]{7,14}\z/'],
            'whatsapp_order_updates_opt_in' => ['sometimes', 'accepted'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*' => ['required', 'array:public_id,quantity,variant_id'],
            'items.*.public_id' => ['required', 'string', 'regex:/\A[0-9A-HJKMNP-TV-Z]{26}\z/i'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10'],
            'items.*.variant_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);

        if (($validated['whatsapp_order_updates_opt_in'] ?? false) && blank($validated['customer_phone_e164'] ?? null)) {
            throw ValidationException::withMessages([
                'customer_phone_e164' => 'Enter a WhatsApp number to receive order updates.',
            ]);
        }
        $validated['whatsapp_order_updates_opt_in'] = (bool) ($validated['whatsapp_order_updates_opt_in'] ?? false);

        $validated['menu_id'] = (int) $validated['menu_id'];
        foreach ($validated['items'] as $index => $item) {
            $validated['items'][$index]['quantity'] = (int) $item['quantity'];
            if (isset($item['variant_id'])) {
                $validated['items'][$index]['variant_id'] = (int) $item['variant_id'];
            }
        }

        return $validated;
    }

    private function submit(Request $request, Restaurant $restaurant): RedirectResponse
    {
        $order = ($this->placeOrder)($restaurant, $this->validatedInput($request));
        $routeName = $this->domains->isPlatformHost($request->getHost())
            ? 'guest-orders.confirmation'
            : 'restaurant-domain-public.order-confirmation';
        $location = route($routeName, ['requestToken' => $request->input('request_token')], absolute: false);

        return redirect($location)->header('Cache-Control', 'no-store');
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
}
