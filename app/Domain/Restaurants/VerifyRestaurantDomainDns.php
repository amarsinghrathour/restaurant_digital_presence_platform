<?php

namespace App\Domain\Restaurants;

use App\Models\RestaurantDomain;
use Throwable;

class VerifyRestaurantDomainDns
{
    public function hasMatchingTxtRecord(RestaurantDomain $domain): bool
    {
        try {
            $records = @dns_get_record('_tableleaf-verify.'.$domain->domain, DNS_TXT);
        } catch (Throwable) {
            return false;
        }

        if (! is_array($records)) {
            return false;
        }

        foreach ($records as $record) {
            $value = $record['txt'] ?? null;
            if (is_string($value) && hash_equals(
                $domain->verification_value_hash,
                hash_hmac('sha256', $value, (string) config('app.key')),
            )) {
                return true;
            }
        }

        return false;
    }
}
