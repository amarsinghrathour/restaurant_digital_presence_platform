<?php

namespace App\Http\Controllers;

use App\Models\Restaurant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RestaurantReceiptSettingsController extends Controller
{
    public function edit(Request $request, string $slug): View
    {
        $restaurant = $this->manageableRestaurant($request, $slug);

        return view('receipt-settings.edit', [
            'restaurant' => $restaurant,
            'taxes' => $restaurant->taxes,
            'receiptFields' => $restaurant->receiptFields,
            'profile' => $restaurant->receipt_profile ?? [],
        ]);
    }

    public function update(Request $request, string $slug): RedirectResponse
    {
        $restaurant = $this->manageableRestaurant($request, $slug);
        $data = $request->validate([
            'tax_mode' => ['required', 'in:inclusive,exclusive'],
            'taxes' => ['sometimes', 'array', 'max:20'],
            'taxes.*.key' => ['nullable', 'string', 'max:40', 'regex:/\A[a-zA-Z0-9_-]+\z/'],
            'taxes.*.label' => ['nullable', 'string', 'max:80'],
            'taxes.*.rate' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'taxes.*.active' => ['sometimes', 'boolean'],
            'receipt_fields' => ['sometimes', 'array', 'max:20'],
            'receipt_fields.*.key' => ['nullable', 'string', 'max:40', 'regex:/\A[a-zA-Z0-9_-]+\z/'],
            'receipt_fields.*.label' => ['nullable', 'string', 'max:80'],
            'receipt_fields.*.value' => ['nullable', 'string', 'max:255'],
            'receipt_fields.*.active' => ['sometimes', 'boolean'],
            'profile.legal_name' => ['nullable', 'string', 'max:150'],
            'profile.supplier_address' => ['nullable', 'string', 'max:500'],
            'profile.gstin' => ['nullable', 'string', 'max:15', 'regex:/\A[0-9A-Z]{15}\z/'],
            'profile.state_code' => ['nullable', 'string', 'max:2', 'regex:/\A[0-9]{2}\z/'],
            'profile.invoice_prefix' => ['nullable', 'string', 'max:8', 'regex:~\A[A-Za-z0-9/-]*\z~'],
            'profile.business_phone' => ['nullable', 'string', 'max:30'],
        ]);

        $incompleteRows = [];
        $seenTaxKeys = [];
        foreach ($data['taxes'] ?? [] as $index => $tax) {
            if (collect([$tax['key'] ?? null, $tax['label'] ?? null, $tax['rate'] ?? null])->contains(fn ($value): bool => filled($value))
                && (! filled($tax['key'] ?? null) || ! filled($tax['label'] ?? null) || ! filled($tax['rate'] ?? null))) {
                $incompleteRows['taxes.'.$index.'.key'] = 'Enter a key, label and rate for each tax row, or leave the row blank.';
            }
            $normalizedKey = strtolower(trim((string) ($tax['key'] ?? '')));
            if ($normalizedKey !== '' && in_array($normalizedKey, $seenTaxKeys, true)) {
                $incompleteRows['taxes.'.$index.'.key'] = 'Each tax key must be unique within this restaurant.';
            }
            if ($normalizedKey !== '') {
                $seenTaxKeys[] = $normalizedKey;
            }
        }
        $seenReceiptKeys = [];
        foreach ($data['receipt_fields'] ?? [] as $index => $field) {
            if (collect([$field['key'] ?? null, $field['label'] ?? null, $field['value'] ?? null])->contains(fn ($value): bool => filled($value))
                && (! filled($field['key'] ?? null) || ! filled($field['label'] ?? null) || ! filled($field['value'] ?? null))) {
                $incompleteRows['receipt_fields.'.$index.'.key'] = 'Enter a key, label and value for each receipt field, or leave the row blank.';
            }
            $normalizedKey = strtolower(trim((string) ($field['key'] ?? '')));
            if ($normalizedKey !== '' && in_array($normalizedKey, $seenReceiptKeys, true)) {
                $incompleteRows['receipt_fields.'.$index.'.key'] = 'Each receipt field key must be unique within this restaurant.';
            }
            if ($normalizedKey !== '') {
                $seenReceiptKeys[] = $normalizedKey;
            }
        }
        if ($incompleteRows !== []) {
            throw ValidationException::withMessages($incompleteRows);
        }

        $activeTaxRate = collect($data['taxes'] ?? [])->sum(function (array $tax): int {
            if (! (bool) ($tax['active'] ?? false) || ! is_numeric($tax['rate'] ?? null)) {
                return 0;
            }

            return (int) round(((float) $tax['rate']) * 100);
        });
        if ($activeTaxRate > 10000) {
            throw ValidationException::withMessages([
                'taxes' => 'The combined active tax rates cannot exceed 100%.',
            ]);
        }

        DB::transaction(function () use ($data, $restaurant): void {
            $current = Restaurant::query()->lockForUpdate()->findOrFail($restaurant->id);
            $current->receipt_tax_mode = $data['tax_mode'];
            $current->receipt_profile = collect($data['profile'] ?? [])
                ->map(fn (?string $value): string => trim((string) $value))
                ->filter(fn (string $value): bool => $value !== '')
                ->all();
            $current->save();

            $taxKeys = [];
            foreach ($data['taxes'] ?? [] as $position => $tax) {
                $key = strtolower(trim((string) ($tax['key'] ?? '')));
                $label = trim((string) ($tax['label'] ?? ''));
                $rate = $tax['rate'] ?? null;
                if ($key === '' && $label === '' && ($rate === null || $rate === '')) {
                    continue;
                }
                if ($key === '' || $label === '' || $rate === null || $rate === '') {
                    continue;
                }

                $taxKeys[] = $key;
                $current->taxes()->updateOrCreate(['key' => $key], [
                    'label' => $label,
                    'rate_basis_points' => (int) round(((float) $rate) * 100),
                    'active' => (bool) ($tax['active'] ?? false),
                    'position' => $position,
                ]);
            }
            $current->taxes()->when($taxKeys !== [], fn ($query) => $query->whereNotIn('key', $taxKeys))
                ->when($taxKeys === [], fn ($query) => $query)
                ->delete();

            $fieldKeys = [];
            foreach ($data['receipt_fields'] ?? [] as $position => $field) {
                $key = strtolower(trim((string) ($field['key'] ?? '')));
                $label = trim((string) ($field['label'] ?? ''));
                $value = trim((string) ($field['value'] ?? ''));
                if ($key === '' && $label === '' && $value === '') {
                    continue;
                }
                if ($key === '' || $label === '') {
                    continue;
                }

                $fieldKeys[] = $key;
                $current->receiptFields()->updateOrCreate(['key' => $key], [
                    'label' => $label,
                    'value' => $value,
                    'active' => (bool) ($field['active'] ?? false),
                    'position' => $position,
                ]);
            }
            $current->receiptFields()->when($fieldKeys !== [], fn ($query) => $query->whereNotIn('key', $fieldKeys))
                ->when($fieldKeys === [], fn ($query) => $query)
                ->delete();
        });

        return redirect()->route('workspace.receipt-settings.edit', $restaurant->slug)
            ->with('status', 'Receipt tax and business details saved. New orders will use these settings.');
    }

    private function manageableRestaurant(Request $request, string $slug): Restaurant
    {
        $restaurant = $request->user()->restaurants()->where('slug', $slug)->firstOrFail();
        abort_unless($request->user()->restaurantRole($restaurant)?->canManageStaff(), 403);
        abort_unless($restaurant->planSnapshot()['features']['order_receipts'], 404);
        abort_if($restaurant->plan_expires_at !== null && ! $restaurant->plan_expires_at->isFuture(), 404);

        return $restaurant;
    }
}
