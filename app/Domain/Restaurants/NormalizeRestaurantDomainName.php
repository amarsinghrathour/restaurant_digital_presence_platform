<?php

namespace App\Domain\Restaurants;

use Illuminate\Validation\ValidationException;

class NormalizeRestaurantDomainName
{
    public function normalize(string $domain): string
    {
        $candidate = strtolower(rtrim(trim($domain), '.'));
        if ($candidate === '' || strlen($candidate) > 253 || str_contains($candidate, '/')
            || str_contains($candidate, ':') || str_contains($candidate, '@')
            || preg_match('/\A[a-z0-9.-]+\z/', $candidate) !== 1
            || filter_var($candidate, FILTER_VALIDATE_IP) !== false
            || substr_count($candidate, '.') < 1) {
            throw ValidationException::withMessages([
                'domain' => 'Enter a hostname such as menu.example.com without a scheme or path.',
            ]);
        }

        foreach (explode('.', $candidate) as $label) {
            if (strlen($label) < 1 || strlen($label) > 63
                || preg_match('/\A[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\z/', $label) !== 1) {
                throw ValidationException::withMessages([
                    'domain' => 'Enter a valid hostname with no wildcard or empty label.',
                ]);
            }
        }

        return $candidate;
    }
}
