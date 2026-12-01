<?php

namespace App\Domain\Restaurants;

use Throwable;

class ResolveRestaurantDomainIpv4Addresses
{
    /** @return list<string> */
    public function publicAddresses(string $host): array
    {
        try {
            $records = @dns_get_record($host, DNS_A);
        } catch (Throwable) {
            return [];
        }

        return collect(is_array($records) ? $records : [])
            ->pluck('ip')
            ->filter(fn (mixed $ip): bool => is_string($ip)
                && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE) !== false)
            ->unique()
            ->values()
            ->all();
    }
}
