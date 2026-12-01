<?php

namespace App\Domain\Restaurants;

use Throwable;

class RestaurantDomainTlsCurlClient
{
    /** @param callable(mixed, string): int $writeProof */
    public function get(string $url, string $host, string $address, callable $writeProof): int|false
    {
        $handle = curl_init();
        if ($handle === false) {
            return false;
        }

        try {
            if (! curl_setopt_array($handle, $this->options($url, $host, $address, $writeProof))) {
                return false;
            }
            if (curl_exec($handle) === false) {
                return false;
            }

            return (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        } catch (Throwable) {
            return false;
        } finally {
            curl_close($handle);
        }
    }

    /**
     * @param  callable(mixed, string): int  $writeProof
     * @return array<int, mixed>
     */
    public function options(string $url, string $host, string $address, callable $writeProof): array
    {
        return [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_HEADER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS_STR => 'https',
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 7,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROXY => '',
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_RESOLVE => [$host.':443:'.$address],
            CURLOPT_WRITEFUNCTION => $writeProof,
        ];
    }
}
