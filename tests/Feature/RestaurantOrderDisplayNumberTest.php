<?php

namespace Tests\Feature;

use App\Domain\Orders\AllocateRestaurantOrderDisplayNumber;
use App\Models\Restaurant;
use App\Models\RestaurantPlan;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RestaurantOrderDisplayNumberTest extends TestCase
{
    use RefreshDatabase;

    public function test_display_number_uses_restaurant_acronym_financial_year_and_annual_sequence(): void
    {
        $restaurant = $this->restaurant('The Green Room', 'green-room');
        $allocate = app(AllocateRestaurantOrderDisplayNumber::class);

        $this->assertSame('TGR-25-26-000001', $allocate($restaurant, CarbonImmutable::parse('2026-03-31 23:59:59', 'Asia/Kolkata')));
        $this->assertSame('TGR-26-27-000001', $allocate($restaurant, CarbonImmutable::parse('2026-04-01 00:00:00', 'Asia/Kolkata')));
        $this->assertSame('TGR-26-27-000002', $allocate($restaurant, CarbonImmutable::parse('2026-12-13 12:00:00', 'Asia/Kolkata')));

        $this->assertDatabaseHas('restaurant_order_number_counters', [
            'restaurant_id' => $restaurant->id,
            'financial_year_start' => 2025,
            'prefix' => 'TGR',
            'last_sequence' => 1,
        ]);
        $this->assertDatabaseHas('restaurant_order_number_counters', [
            'restaurant_id' => $restaurant->id,
            'financial_year_start' => 2026,
            'prefix' => 'TGR',
            'last_sequence' => 2,
        ]);
    }

    public function test_each_restaurant_gets_an_independent_sequence(): void
    {
        $greenRoom = $this->restaurant('The Green Room', 'green-room');
        $harbor = $this->restaurant('Harbor Restaurant', 'harbor');
        $allocate = app(AllocateRestaurantOrderDisplayNumber::class);
        $date = CarbonImmutable::parse('2026-12-13 12:00:00', 'Asia/Kolkata');

        $this->assertSame('TGR-26-27-000001', $allocate($greenRoom, $date));
        $this->assertSame('HR-26-27-000001', $allocate($harbor, $date));
        $this->assertSame('TGR-26-27-000002', $allocate($greenRoom, $date));
    }

    public function test_single_word_and_unusable_restaurant_names_get_safe_prefixes(): void
    {
        $this->assertSame('HAR', AllocateRestaurantOrderDisplayNumber::prefixFromRestaurantName('Harbor'));
        $this->assertSame('RES', AllocateRestaurantOrderDisplayNumber::prefixFromRestaurantName('!!!'));
    }

    private function restaurant(string $name, string $slug): Restaurant
    {
        $plan = RestaurantPlan::factory()->create();
        $restaurant = Restaurant::create(['name' => $name, 'slug' => $slug]);
        $restaurant->plan()->associate($plan);
        $restaurant->restaurant_plan_snapshot = $plan->assignmentSnapshot();
        $restaurant->save();

        return $restaurant;
    }
}
