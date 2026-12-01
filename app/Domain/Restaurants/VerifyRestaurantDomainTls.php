<?php

namespace App\Domain\Restaurants;

use App\Models\RestaurantDomain;

class VerifyRestaurantDomainTls
{
    public function __construct(
        private readonly ResolveRestaurantDomainIpv4Addresses $addresses,
        private readonly RestaurantDomainTlsCurlClient $client,
    ) {}

    public function isReady(RestaurantDomain $domain): bool
    {
        if (! defined('CURLOPT_RESOLVE') || ! extension_loaded('curl')) {
            return false;
        }

        $address = $this->addresses->publicAddresses($domain->domain)[0] ?? null;
        if ($address === null) {
            return false;
        }

        $nonce = bin2hex(random_bytes(32));
        $path = '/.well-known/tableleaf-domain-tls-check/'.$domain->verification_value_hash;
        $responseProof = '';
        $writeProof = static function (mixed $handle, string $chunk) use (&$responseProof): int {
            $length = strlen($chunk);
            if (strlen($responseProof) + $length > 64) {
                return 0;
            }

            $responseProof .= $chunk;

            return $length;
        };
        $url = 'https://'.$domain->domain.$path.'?'.http_build_query(['nonce' => $nonce]);
        $status = $this->client->get($url, $domain->domain, $address, $writeProof);

        $expected = hash_hmac(
            'sha256',
            $domain->domain."\n".$domain->verification_value_hash."\n".$nonce,
            (string) config('app.key'),
        );

        return $status === 200 && hash_equals($expected, trim($responseProof));
    }
}
