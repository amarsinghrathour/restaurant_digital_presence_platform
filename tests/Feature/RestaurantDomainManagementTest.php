<?php

namespace Tests\Feature;

use App\Domain\Restaurants\VerifyRestaurantDomainDns;
use App\Domain\Restaurants\VerifyRestaurantDomainTls;
use App\Models\Restaurant;
use App\Models\RestaurantDomain;
use App\Models\RestaurantPlan;
use App\Models\RestaurantQrCode;
use App\Models\RestaurantSitePage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RestaurantDomainManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_adds_a_normalized_domain_and_it_stays_unavailable_until_dns_and_tls_pass(): void
    {
        $restaurant = $this->restaurant();
        $this->assignDomainPlan($restaurant);
        $owner = $this->owner($restaurant);
        $this->actingAs($owner, 'web');
        $this->withServerVariables(['HTTPS' => 'on', 'SERVER_PORT' => '443']);

        $this->get(route('restaurant-domains.index', $restaurant->slug))->assertOk()
            ->assertSee('Custom domains');
        $response = $this->post(route('restaurant-domains.store', $restaurant->slug), [
            'domain' => ' Menu.Garden.Example.COM. ',
        ])->assertRedirect(route('restaurant-domains.index', $restaurant->slug))
            ->assertSessionHas('dns_record', fn (array $record): bool => $record['name'] === '_tableleaf-verify.menu.garden.example.com');

        $domain = RestaurantDomain::sole();
        $this->assertSame('menu.garden.example.com', $domain->domain);
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $domain->verification_value_hash);
        $this->assertNull($domain->verified_at);
        $this->assertNull($domain->tls_verified_at);

        $this->mock(VerifyRestaurantDomainDns::class)
            ->shouldReceive('hasMatchingTxtRecord')->once()->withArgs(fn (RestaurantDomain $record): bool => $record->is($domain))->andReturn(true);
        $this->post(route('restaurant-domains.verify-dns', [$restaurant->slug, $domain->id]))
            ->assertRedirect(route('restaurant-domains.index', $restaurant->slug));
        $this->assertNotNull($domain->refresh()->verified_at);
        $this->assertNull($domain->tls_verified_at);
        $this->mock(VerifyRestaurantDomainTls::class)
            ->shouldReceive('isReady')->once()->withArgs(fn (RestaurantDomain $record): bool => $record->is($domain))->andReturn(true);
        $this->post(route('restaurant-domains.verify-tls', [$restaurant->slug, $domain->id]))
            ->assertRedirect(route('restaurant-domains.index', $restaurant->slug));
        $this->assertNotNull($domain->refresh()->tls_verified_at);
        $nonce = str_repeat('a', 64);
        $responseProof = hash_hmac(
            'sha256',
            $domain->domain."\n".$domain->verification_value_hash."\n".$nonce,
            (string) config('app.key'),
        );
        $this->secureGet('https://menu.garden.example.com/.well-known/tableleaf-domain-tls-check/'
            .$domain->verification_value_hash.'?nonce='.$nonce)->assertOk()->assertSeeText($responseProof);
        $this->secureGet('https://menu.garden.example.com/menu')->assertOk();
        $this->secureGet('https://menu.garden.example.com')->assertOk()->assertSee('Garden');
        $this->secureGet('https://menu.garden.example.com/app/manage/garden/domains')->assertNotFound();
        $this->secureGet('https://menu.garden.example.com/r/garden/menu')->assertNotFound();
        $this->assertDatabaseHas('restaurant_audit_entries', [
            'restaurant_id' => $restaurant->id,
            'actor_id' => $owner->id,
            'action' => 'domain.tls_verified',
        ]);
    }

    public function test_domain_plan_limit_is_checked_server_side_and_domain_rows_are_tenant_scoped(): void
    {
        $restaurant = $this->restaurant();
        $owner = $this->owner($restaurant);
        $this->actingAs($owner, 'web');
        $this->post(route('restaurant-domains.store', $restaurant->slug), ['domain' => 'menu.garden.example.com'])
            ->assertSessionHasErrors('plan_limit');
        $this->assertDatabaseCount('restaurant_domains', 0);

        $this->assignDomainPlan($restaurant);
        $domain = RestaurantDomain::factory()->for($restaurant)->create(['domain' => 'menu.garden.example.com']);
        $other = $this->restaurant('other');
        $this->assignDomainPlan($other);
        $otherOwner = $this->owner($other);
        $this->actingAs($otherOwner, 'web');
        $this->delete(route('restaurant-domains.destroy', [$other->slug, $domain->id]))->assertNotFound();
        $this->post(route('restaurant-domains.store', $other->slug), ['domain' => 'menu.garden.example.com'])
            ->assertSessionHasErrors('domain');
        $this->assertDatabaseHas('restaurant_domains', ['id' => $domain->id, 'restaurant_id' => $restaurant->id]);
    }

    public function test_only_owner_and_manager_can_manage_domains_and_removal_frees_the_plan_limit(): void
    {
        $restaurant = $this->restaurant();
        $this->assignDomainPlan($restaurant);
        $this->withServerVariables(['HTTPS' => 'on', 'SERVER_PORT' => '443']);
        $viewer = User::factory()->create();
        $restaurant->users()->attach($viewer, ['role' => 'viewer']);
        $domain = RestaurantDomain::factory()->for($restaurant)->create(['domain' => 'menu.garden.example.com']);
        $this->actingAs($viewer, 'web');

        $this->get(route('restaurant-domains.index', $restaurant->slug))->assertForbidden();
        $this->post(route('restaurant-domains.store', $restaurant->slug), ['domain' => 'second.garden.example.com'])->assertForbidden();
        $this->post(route('restaurant-domains.verify-dns', [$restaurant->slug, $domain->id]))->assertForbidden();
        $this->post(route('restaurant-domains.verify-tls', [$restaurant->slug, $domain->id]))->assertForbidden();
        $this->delete(route('restaurant-domains.destroy', [$restaurant->slug, $domain->id]))->assertForbidden();

        $owner = $this->owner($restaurant);
        $this->actingAs($owner, 'web');
        $this->delete(route('restaurant-domains.destroy', [$restaurant->slug, $domain->id]))->assertRedirect();
        $this->post(route('restaurant-domains.store', $restaurant->slug), ['domain' => 'second.garden.example.com'])
            ->assertRedirect(route('restaurant-domains.index', $restaurant->slug));
        $this->assertDatabaseCount('restaurant_domains', 1);
    }

    public function test_expired_unverified_claims_release_the_hostname_and_plan_capacity(): void
    {
        $restaurant = $this->restaurant();
        $this->assignDomainPlan($restaurant);
        $owner = $this->owner($restaurant);
        $expired = RestaurantDomain::factory()->for($restaurant)->create([
            'domain' => 'menu.garden.example.com',
            'verified_at' => null,
            'tls_verified_at' => null,
            'created_at' => now()->subDay()->subSecond(),
        ]);
        $this->actingAs($owner, 'web');

        $this->post(route('restaurant-domains.store', $restaurant->slug), ['domain' => 'menu.garden.example.com'])
            ->assertRedirect(route('restaurant-domains.index', $restaurant->slug));

        $this->assertDatabaseMissing('restaurant_domains', ['id' => $expired->id]);
        $this->assertDatabaseHas('restaurant_domains', [
            'restaurant_id' => $restaurant->id,
            'domain' => 'menu.garden.example.com',
        ]);
        $this->assertDatabaseCount('restaurant_domains', 1);
    }

    public function test_expired_pending_claim_cannot_be_verified_without_reclaiming_it(): void
    {
        $restaurant = $this->restaurant();
        $this->assignDomainPlan($restaurant);
        $owner = $this->owner($restaurant);
        $domain = RestaurantDomain::factory()->for($restaurant)->create([
            'domain' => 'menu.garden.example.com',
            'verified_at' => null,
            'tls_verified_at' => null,
            'created_at' => now()->subDay()->subSecond(),
        ]);
        $this->mock(VerifyRestaurantDomainDns::class)->shouldNotReceive('hasMatchingTxtRecord');
        $this->actingAs($owner, 'web')
            ->post(route('restaurant-domains.verify-dns', [$restaurant->slug, $domain->id]))
            ->assertRedirect(route('restaurant-domains.index', $restaurant->slug))
            ->assertSessionHasErrors('domain');

        $this->assertNull($domain->refresh()->verified_at);
    }

    public function test_verified_custom_host_renders_custom_root_paths_and_never_switches_tenants(): void
    {
        $restaurant = $this->restaurant();
        $this->assignDomainPlan($restaurant);
        RestaurantDomain::factory()->for($restaurant)->create([
            'domain' => 'menu.garden.example.com',
            'verified_at' => now(),
            'tls_verified_at' => now(),
        ]);
        RestaurantSitePage::updateOrCreate(
            ['restaurant_id' => $restaurant->id, 'type' => 'about'],
            ['title' => 'About Garden', 'body' => 'Fresh food', 'enabled' => true, 'position' => 0],
        );

        $this->secureGet('https://menu.garden.example.com')->assertOk()
            ->assertSee('https://menu.garden.example.com', false)->assertDontSee('/r/garden');
        $this->secureGet('https://menu.garden.example.com/menu')->assertOk();
        $this->secureGet('https://menu.garden.example.com/q/'.$restaurant->qr_key)->assertRedirect('/menu');
        $this->secureGet('https://menu.garden.example.com/about')->assertOk()->assertSee('About Garden');
        $this->secureGet('https://menu.garden.example.com/sitemap.xml')->assertOk()->assertSee('https://menu.garden.example.com/', false);
        $this->secureGet('https://menu.garden.example.com/platform')->assertNotFound();
        $this->secureGet('https://menu.garden.example.com/app/manage/garden/domains')->assertNotFound();
        $otherRestaurant = $this->restaurant('other');
        $this->secureGet('https://menu.garden.example.com/q/'.$otherRestaurant->qr_key)->assertNotFound();
        $this->secureGet('https://unknown.example.net/r/garden/menu')->assertNotFound();
    }

    public function test_custom_domain_table_qr_keeps_its_table_context(): void
    {
        $restaurant = $this->restaurant();
        $snapshot = $restaurant->planSnapshot();
        $snapshot['features']['table_management'] = true;
        $restaurant->forceFill([
            'restaurant_plan_snapshot' => $snapshot,
            'feature_preferences' => ['table_management' => true],
        ])->save();
        RestaurantDomain::factory()->for($restaurant)->create([
            'domain' => 'menu.garden.example.com',
            'verified_at' => now(),
            'tls_verified_at' => now(),
        ]);
        $table = $restaurant->tables()->create(['name' => 'Patio 4']);
        $code = RestaurantQrCode::factory()->for($restaurant)->create([
            'destination' => 'table',
            'table_id' => $table->id,
            'table_label' => $table->name,
        ]);

        $this->secureGet('https://menu.garden.example.com/q/'.$code->key)
            ->assertRedirect('/menu?table_key='.$table->public_key);
    }

    public function test_host_names_reject_urls_ports_ips_wildcards_and_invalid_labels(): void
    {
        config([
            'app.url' => 'https://platform.garden.example.com',
            'app.trusted_hosts' => ['localhost', 'another.platform.example.com'],
        ]);
        $owner = $this->owner($this->restaurant());
        $this->actingAs($owner, 'web');
        $store = route('restaurant-domains.store', 'garden');
        foreach ([
            'https://menu.garden.example.com', 'menu.garden.example.com/path', 'menu.garden.example.com:443',
            '*.garden.example.com', '127.0.0.1', 'menu..example.com', 'platform.garden.example.com',
            'another.platform.example.com',
        ] as $domain) {
            $this->post($store, ['domain' => $domain])->assertSessionHasErrors('domain');
        }
        $this->assertDatabaseCount('restaurant_domains', 0);
    }

    public function test_unverified_registered_host_blocks_root_menu_and_qr_paths(): void
    {
        $restaurant = $this->restaurant();
        $this->assignDomainPlan($restaurant);
        RestaurantDomain::factory()->for($restaurant)->create([
            'domain' => 'menu.garden.example.com',
            'verified_at' => null,
            'tls_verified_at' => null,
        ]);

        $this->secureGet('https://menu.garden.example.com')->assertNotFound();
        $this->secureGet('https://menu.garden.example.com/r/garden/menu')->assertNotFound();
        $this->secureGet('https://menu.garden.example.com/q/'.$restaurant->qr_key)->assertNotFound();
    }

    private function restaurant(string $slug = 'garden'): Restaurant
    {
        return Restaurant::create(['name' => ucfirst($slug), 'slug' => $slug, 'published_at' => now()]);
    }

    private function owner(Restaurant $restaurant): User
    {
        $owner = User::factory()->create();
        $restaurant->users()->attach($owner, ['role' => 'owner']);

        return $owner;
    }

    private function assignDomainPlan(Restaurant $restaurant): void
    {
        $plan = RestaurantPlan::factory()->create(['max_custom_domains' => 1]);
        $restaurant->forceFill(['restaurant_plan_id' => $plan->id])->save();
    }

    private function secureGet(string $url): TestResponse
    {
        $this->withServerVariables(['HTTPS' => 'on', 'SERVER_PORT' => '443']);

        return $this->get($url);
    }
}
