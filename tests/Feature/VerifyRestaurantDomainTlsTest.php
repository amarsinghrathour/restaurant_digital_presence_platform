<?php

namespace Tests\Feature;

use App\Domain\Restaurants\ResolveRestaurantDomainIpv4Addresses;
use App\Domain\Restaurants\RestaurantDomainTlsCurlClient;
use App\Domain\Restaurants\VerifyRestaurantDomainTls;
use App\Models\Restaurant;
use App\Models\RestaurantDomain;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VerifyRestaurantDomainTlsTest extends TestCase
{
    use RefreshDatabase;

    public function test_static_https_response_does_not_pass_a_tls_preflight(): void
    {
        $domain = $this->domain('b');
        $this->mock(ResolveRestaurantDomainIpv4Addresses::class)
            ->shouldReceive('publicAddresses')->once()->with($domain->domain)->andReturn(['93.184.216.34']);
        $oversizedWriteResult = null;
        $this->mock(RestaurantDomainTlsCurlClient::class)
            ->shouldReceive('get')->once()->withArgs(function (
                string $url,
                string $host,
                string $address,
                callable $writeProof,
            ) use ($domain, &$oversizedWriteResult): bool {
                parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
                $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $query['nonce']);
                $this->assertSame($domain->domain, $host);
                $this->assertSame('93.184.216.34', $address);
                $writeProof(null, 'tableleaf-tls-preflight-ok');
                $oversizedWriteResult = $writeProof(null, str_repeat('x', 65));

                return true;
            })->andReturn(200);

        $this->assertFalse(app(VerifyRestaurantDomainTls::class)->isReady($domain));
        $this->assertSame(0, $oversizedWriteResult);
    }

    public function test_preflight_accepts_only_the_fresh_app_signed_domain_proof(): void
    {
        $domain = $this->domain('c');
        $this->mock(ResolveRestaurantDomainIpv4Addresses::class)
            ->shouldReceive('publicAddresses')->once()->with($domain->domain)->andReturn(['93.184.216.34']);
        $this->mock(RestaurantDomainTlsCurlClient::class)
            ->shouldReceive('get')->once()->withArgs(function (
                string $url,
                string $host,
                string $address,
                callable $writeProof,
            ) use ($domain): bool {
                parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
                $nonce = $query['nonce'];
                $proof = hash_hmac(
                    'sha256',
                    $domain->domain."\n".$domain->verification_value_hash."\n".$nonce,
                    (string) config('app.key'),
                );

                return $host === $domain->domain && $address === '93.184.216.34'
                    && $writeProof(null, $proof) === 64;
            })->andReturn(200);

        $this->assertTrue(app(VerifyRestaurantDomainTls::class)->isReady($domain));
    }

    public function test_curl_client_pins_public_host_disables_proxy_and_bounds_proof_bytes(): void
    {
        $responseProof = '';
        $options = app(RestaurantDomainTlsCurlClient::class)->options(
            'https://menu.garden.example.com/check?nonce=123',
            'menu.garden.example.com',
            '93.184.216.34',
            static function (mixed $handle, string $chunk) use (&$responseProof): int {
                if (strlen($responseProof) + strlen($chunk) > 64) {
                    return 0;
                }

                $responseProof .= $chunk;

                return strlen($chunk);
            },
        );

        $this->assertSame('https://menu.garden.example.com/check?nonce=123', $options[CURLOPT_URL]);
        $this->assertFalse($options[CURLOPT_FOLLOWLOCATION]);
        $this->assertSame('https', $options[CURLOPT_PROTOCOLS_STR]);
        $this->assertTrue($options[CURLOPT_SSL_VERIFYPEER]);
        $this->assertSame(2, $options[CURLOPT_SSL_VERIFYHOST]);
        $this->assertSame('', $options[CURLOPT_PROXY]);
        $this->assertSame(CURL_IPRESOLVE_V4, $options[CURLOPT_IPRESOLVE]);
        $this->assertSame(['menu.garden.example.com:443:93.184.216.34'], $options[CURLOPT_RESOLVE]);
        $this->assertIsCallable($options[CURLOPT_WRITEFUNCTION]);
        $this->assertSame(64, $options[CURLOPT_WRITEFUNCTION](null, str_repeat('a', 64)));
        $this->assertSame(0, $options[CURLOPT_WRITEFUNCTION](null, 'b'));
    }

    private function domain(string $digestCharacter): RestaurantDomain
    {
        $restaurant = Restaurant::create(['name' => 'Garden', 'slug' => 'garden']);

        return RestaurantDomain::factory()->create([
            'restaurant_id' => $restaurant->id,
            'domain' => 'menu.garden.example.com',
            'verification_value_hash' => str_repeat($digestCharacter, 64),
        ]);
    }
}
