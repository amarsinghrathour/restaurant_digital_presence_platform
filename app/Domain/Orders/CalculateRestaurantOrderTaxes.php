<?php

namespace App\Domain\Orders;

use Illuminate\Support\Collection;
use LogicException;

class CalculateRestaurantOrderTaxes
{
    /**
     * @param  Collection<int, object{key: string, label: string, rate_basis_points: int}>  $taxes
     * @return array{taxes: list<array{key: string, label: string, rate_basis_points: int, taxable_minor: int, amount_minor: int}>, tax_total_minor: int, grand_total_minor: int}
     */
    public function __invoke(int $subtotalMinor, string $mode, Collection $taxes): array
    {
        if ($subtotalMinor < 0 || ! in_array($mode, ['inclusive', 'exclusive'], true)) {
            throw new LogicException('Order taxes require a non-negative subtotal and a supported tax mode.');
        }

        $activeTaxes = $taxes->values();
        foreach ($activeTaxes as $tax) {
            if ($tax->rate_basis_points < 0 || $tax->rate_basis_points > 10000) {
                throw new LogicException('Restaurant tax rates must be between 0 and 100 percent.');
            }
        }

        $rateTotal = (int) $activeTaxes->sum('rate_basis_points');
        if ($rateTotal > 10000) {
            throw new LogicException('Combined restaurant tax rates cannot exceed 100 percent.');
        }

        $taxableMinor = $mode === 'inclusive'
            ? $this->roundedRatio($subtotalMinor, 10000, 10000 + $rateTotal)
            : $subtotalMinor;
        $inclusiveTaxTotal = $mode === 'inclusive' ? $subtotalMinor - $taxableMinor : 0;
        $inclusiveAllocations = $mode === 'inclusive'
            ? $this->allocateInclusiveTax($inclusiveTaxTotal, $activeTaxes, $rateTotal)
            : [];
        $lines = [];
        $taxTotalMinor = 0;

        foreach ($activeTaxes as $index => $tax) {
            $amountMinor = $mode === 'inclusive'
                ? $inclusiveAllocations[$index]
                : $this->roundedRatio($taxableMinor, (int) $tax->rate_basis_points, 10000);
            $lines[] = [
                'key' => $tax->key,
                'label' => $tax->label,
                'rate_basis_points' => (int) $tax->rate_basis_points,
                'taxable_minor' => $taxableMinor,
                'amount_minor' => $amountMinor,
            ];
            $taxTotalMinor += $amountMinor;
        }

        return [
            'taxes' => $lines,
            'tax_total_minor' => $taxTotalMinor,
            'grand_total_minor' => $mode === 'inclusive' ? $subtotalMinor : $subtotalMinor + $taxTotalMinor,
        ];
    }

    /**
     * @param  Collection<int, object{key: string, label: string, rate_basis_points: int}>  $taxes
     * @return list<int>
     */
    private function allocateInclusiveTax(int $taxTotalMinor, Collection $taxes, int $rateTotal): array
    {
        if ($taxes->isEmpty() || $rateTotal === 0) {
            return array_fill(0, $taxes->count(), 0);
        }

        $allocations = [];
        $remainders = [];
        $allocatedTotal = 0;
        foreach ($taxes as $index => $tax) {
            $rate = (int) $tax->rate_basis_points;
            $amountMinor = $this->roundedRatio($taxTotalMinor, $rate, $rateTotal);
            $allocations[$index] = $amountMinor;
            $allocatedTotal += $amountMinor;
            $remainders[$index] = ($taxTotalMinor % $rateTotal) * $rate;
        }

        $roundingDifference = $taxTotalMinor - $allocatedTotal;
        if ($roundingDifference !== 0) {
            $indices = array_keys($allocations);
            $direction = $roundingDifference > 0 ? 1 : -1;
            usort($indices, fn (int $left, int $right): int => $direction > 0
                ? $remainders[$right] <=> $remainders[$left]
                : $remainders[$left] <=> $remainders[$right]);
            for ($offset = 0; $offset < abs($roundingDifference); $offset++) {
                $index = $indices[$offset % count($indices)];
                $allocations[$index] += $direction;
            }
        }

        ksort($allocations);

        return array_values($allocations);
    }

    private function roundedRatio(int $amount, int $multiplier, int $divisor): int
    {
        if ($divisor <= 0) {
            throw new LogicException('A tax calculation divisor must be positive.');
        }

        $whole = intdiv($amount, $divisor);
        $remainder = $amount % $divisor;

        return ($whole * $multiplier) + intdiv(($remainder * $multiplier) + intdiv($divisor, 2), $divisor);
    }
}
