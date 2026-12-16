<?php

namespace App\Domain\Plans;

use Illuminate\Validation\ValidationException;

class RestaurantPlanFeatures
{
    /** @var array<string, string> */
    private const DEFINITIONS = [
        'table_management' => 'Manage restaurant tables and table QR codes',
        'guest_ordering' => 'Accept orders from guests at a table',
        'kitchen_display' => 'Show orders in the kitchen workspace',
        'customer_order_tracking' => 'Show item preparation status to guests',
        'order_receipts' => 'Generate printable order receipts',
        'whatsapp_automation' => 'WhatsApp order updates and guest assistance',
    ];

    /** @var array<string, list<string>> */
    private const DEPENDENCIES = [
        'guest_ordering' => ['table_management'],
        'kitchen_display' => ['guest_ordering'],
        'customer_order_tracking' => ['guest_ordering'],
        'order_receipts' => ['guest_ordering'],
    ];

    /**
     * @return array<string, string>
     */
    public static function definitions(): array
    {
        return self::DEFINITIONS;
    }

    /** @return array<string, bool> */
    public static function defaults(): array
    {
        return array_fill_keys(array_keys(self::DEFINITIONS), false);
    }

    /** @return array<string, bool> */
    public static function normalize(mixed $features): array
    {
        $normalized = self::defaults();
        if (! is_array($features)) {
            return $normalized;
        }

        foreach ($normalized as $key => $default) {
            $value = $features[$key] ?? $default;
            if (is_bool($value)) {
                $normalized[$key] = $value;
            } elseif (is_scalar($value)) {
                $normalized[$key] = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) === true;
            }
        }

        return $normalized;
    }

    /** @param array<string, mixed> $input
     *  @return array<string, bool> */
    public static function fromInput(array $input): array
    {
        $features = self::normalize($input);
        $errors = [];

        foreach (self::DEPENDENCIES as $feature => $dependencies) {
            if (! $features[$feature]) {
                continue;
            }

            foreach ($dependencies as $dependency) {
                if (! $features[$dependency]) {
                    $errors['features.'.$feature] = self::DEFINITIONS[$feature].' requires '.self::DEFINITIONS[$dependency].'.';
                    break;
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $features;
    }
}
