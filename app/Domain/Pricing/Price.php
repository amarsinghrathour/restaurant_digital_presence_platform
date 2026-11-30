<?php

namespace App\Domain\Pricing;

use Illuminate\Validation\ValidationException;

final readonly class Price
{
    public const AMOUNT_PATTERN = 'regex:/\A\d{1,7}(?:\.\d{1,2})?\z/';

    public const ADJUSTMENT_PATTERN = 'regex:/\A[+-]?\d{1,7}(?:\.\d{1,2})?\z/';

    public const MAX_MINOR = 999_999_999;

    public function __construct(public int $regular, public ?int $discount = null)
    {
        if ($regular < 0 || $regular > self::MAX_MINOR) {
            throw ValidationException::withMessages(['price' => 'The price must be between 0 and 9,999,999.99.']);
        }

        if ($discount !== null && ($discount < 0 || $discount >= $regular)) {
            throw ValidationException::withMessages(['discount_price' => 'The discount price must be at least 0 and lower than the regular price.']);
        }
    }

    /** Parse an already validated decimal amount as integer minor units. */
    public static function minor(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', ltrim($amount, '+-'), 2), 2, '');
        $minor = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');

        return str_starts_with($amount, '-') ? -$minor : $minor;
    }

    public static function display(int $minor): string
    {
        return sprintf('%d.%02d', intdiv($minor, 100), $minor % 100);
    }

    public function adjusted(string $mode, int $adjustment): self
    {
        if ($mode === 'percent' && ($adjustment < -10_000 || $adjustment > 100_000)) {
            throw ValidationException::withMessages(['adjustment' => 'Enter a percentage between -100 and 1,000.']);
        }

        // Round half up once, in minor units, after applying the whole adjustment.
        $adjust = fn (int $price): int => $mode === 'fixed'
            ? $price + $adjustment
            : intdiv($price * (10_000 + $adjustment) + 5_000, 10_000);

        return new self($adjust($this->regular), $this->discount === null ? null : $adjust($this->discount));
    }
}
