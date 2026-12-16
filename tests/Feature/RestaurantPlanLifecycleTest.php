<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Models\RestaurantPlan;
use App\Models\RestaurantPlanChange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RestaurantPlanLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_due_scheduled_plan_change_applies_its_approved_snapshot_once(): void
    {
        $restaurant = Restaurant::create(['name' => 'Harbor Table', 'slug' => 'harbor-table']);
        $sourcePlan = RestaurantPlan::factory()->create([
            'max_menus' => 10,
            'features' => [
                'table_management' => true,
                'guest_ordering' => true,
                'kitchen_display' => true,
            ],
        ]);
        $restaurant->plan()->associate($sourcePlan);
        $restaurant->save();
        $targetPlan = RestaurantPlan::factory()->create([
            'name' => 'Seasonal Plan',
            'duration_days' => 90,
            'max_menus' => 5,
            'features' => ['table_management' => true, 'guest_ordering' => true],
        ]);
        $effectiveAt = now()->subDay()->startOfSecond();
        $approvedSnapshot = $targetPlan->assignmentSnapshot();
        $approvedSnapshot['name'] = 'Seasonal Plan at Approval';

        $restaurant->forceFill(['plan_expires_at' => $effectiveAt])->save();
        $change = RestaurantPlanChange::query()->create([
            'restaurant_id' => $restaurant->id,
            'source_plan_id' => $restaurant->restaurant_plan_id,
            'target_plan_id' => $targetPlan->id,
            'change_type' => 'downgrade',
            'status' => RestaurantPlanChange::STATUS_SCHEDULED,
            'target_plan_snapshot' => $approvedSnapshot,
            'requested_at' => now()->subDays(2),
            'reviewed_at' => now()->subDay(),
            'effective_at' => $effectiveAt,
        ]);

        $targetPlan->update([
            'name' => 'Seasonal Plan Revised',
            'features' => [],
        ]);

        $this->artisan('plans:activate-scheduled')->assertSuccessful();

        $restaurant->refresh();
        $change->refresh();
        $this->assertSame($targetPlan->id, $restaurant->restaurant_plan_id);
        $this->assertSame('Seasonal Plan at Approval', $restaurant->restaurant_plan_snapshot['name']);
        $this->assertTrue($restaurant->restaurant_plan_snapshot['features']['table_management']);
        $this->assertTrue($restaurant->restaurant_plan_snapshot['features']['guest_ordering']);
        $this->assertFalse($restaurant->restaurant_plan_snapshot['features']['kitchen_display']);
        $this->assertSame($effectiveAt->toISOString(), $restaurant->restaurant_plan_snapshot['assigned_at']);
        $this->assertTrue($restaurant->plan_expires_at->equalTo($effectiveAt->copy()->addDays(90)));
        $this->assertSame(RestaurantPlanChange::STATUS_APPLIED, $change->status);

        $this->artisan('plans:activate-scheduled')->assertSuccessful();
        $this->assertSame(RestaurantPlanChange::STATUS_APPLIED, $change->fresh()->status);
    }

    public function test_future_plan_change_waits_until_its_effective_time_and_current_plan_expiry(): void
    {
        $restaurant = Restaurant::create(['name' => 'Harbor Table', 'slug' => 'harbor-table']);
        $currentPlanId = $restaurant->restaurant_plan_id;
        $targetPlan = RestaurantPlan::factory()->create();
        $effectiveAt = now()->addDays(5);
        $restaurant->forceFill(['plan_expires_at' => $effectiveAt])->save();

        RestaurantPlanChange::query()->create([
            'restaurant_id' => $restaurant->id,
            'source_plan_id' => $restaurant->restaurant_plan_id,
            'target_plan_id' => $targetPlan->id,
            'change_type' => 'downgrade',
            'status' => RestaurantPlanChange::STATUS_SCHEDULED,
            'target_plan_snapshot' => $targetPlan->assignmentSnapshot(),
            'requested_at' => now(),
            'reviewed_at' => now(),
            'effective_at' => $effectiveAt,
        ]);

        $this->artisan('plans:activate-scheduled')->assertSuccessful();

        $this->assertSame($currentPlanId, $restaurant->fresh()->restaurant_plan_id);
        $this->assertDatabaseHas('restaurant_plan_changes', ['status' => RestaurantPlanChange::STATUS_SCHEDULED]);
    }

    public function test_scheduled_downgrade_is_cancelled_when_the_source_assignment_changes(): void
    {
        $restaurant = Restaurant::create(['name' => 'Harbor Table', 'slug' => 'harbor-table']);
        $oldSourcePlanId = $restaurant->restaurant_plan_id;
        $replacementSourcePlan = RestaurantPlan::factory()->create();
        $targetPlan = RestaurantPlan::factory()->create();
        $effectiveAt = now()->subDay()->startOfSecond();
        $restaurant->forceFill([
            'restaurant_plan_id' => $replacementSourcePlan->id,
            'plan_expires_at' => now()->addDays(10),
        ])->save();
        $change = RestaurantPlanChange::query()->create([
            'restaurant_id' => $restaurant->id,
            'source_plan_id' => $oldSourcePlanId,
            'target_plan_id' => $targetPlan->id,
            'change_type' => 'downgrade',
            'status' => RestaurantPlanChange::STATUS_SCHEDULED,
            'target_plan_snapshot' => $targetPlan->assignmentSnapshot(),
            'requested_at' => now()->subDays(2),
            'reviewed_at' => now()->subDay(),
            'effective_at' => $effectiveAt,
        ]);

        $this->artisan('plans:activate-scheduled')->assertSuccessful();

        $this->assertSame($replacementSourcePlan->id, $restaurant->fresh()->restaurant_plan_id);
        $this->assertSame(RestaurantPlanChange::STATUS_CANCELLED, $change->fresh()->status);
    }

    public function test_legacy_scheduled_plan_snapshot_applies_with_new_features_disabled(): void
    {
        $restaurant = Restaurant::create(['name' => 'Harbor Table', 'slug' => 'harbor-table']);
        $targetPlan = RestaurantPlan::factory()->create();
        $effectiveAt = now()->subDay()->startOfSecond();
        $legacySnapshot = $targetPlan->assignmentSnapshot();
        unset($legacySnapshot['features']);
        $restaurant->forceFill(['plan_expires_at' => $effectiveAt])->save();

        RestaurantPlanChange::query()->create([
            'restaurant_id' => $restaurant->id,
            'source_plan_id' => $restaurant->restaurant_plan_id,
            'target_plan_id' => $targetPlan->id,
            'change_type' => 'downgrade',
            'status' => RestaurantPlanChange::STATUS_SCHEDULED,
            'target_plan_snapshot' => $legacySnapshot,
            'requested_at' => now()->subDays(2),
            'reviewed_at' => now()->subDay(),
            'effective_at' => $effectiveAt,
        ]);

        $this->artisan('plans:activate-scheduled')->assertSuccessful();

        $this->assertSame(array_fill_keys([
            'table_management', 'guest_ordering', 'kitchen_display', 'customer_order_tracking', 'order_receipts', 'whatsapp_automation',
        ], false), $restaurant->fresh()->planSnapshot()['features']);
    }
}
