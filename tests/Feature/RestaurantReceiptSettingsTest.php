<?php

namespace Tests\Feature;

use App\Domain\Restaurants\RestaurantRole;
use App\Models\Restaurant;
use App\Models\RestaurantPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RestaurantReceiptSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_manage_per_restaurant_taxes_business_profile_and_receipt_fields(): void
    {
        [$restaurant, $owner] = $this->restaurantWithReceipts();
        $this->actingAs($owner)->get(route('workspace.receipt-settings.edit', $restaurant->slug))
            ->assertOk()
            ->assertSee('Business details')
            ->assertSee('Tax breakdown')
            ->assertSee('Extra receipt fields')
            ->assertSee('Statutory GST tax invoices are not issued yet');

        $this->put(route('workspace.receipt-settings.update', $restaurant->slug), [
            'tax_mode' => 'exclusive',
            'taxes' => [
                ['key' => 'cgst', 'label' => 'CGST', 'rate' => '2.50', 'active' => '1'],
                ['key' => 'sgst', 'label' => 'SGST', 'rate' => '2.50', 'active' => '1'],
            ],
            'receipt_fields' => [
                ['key' => 'fssai', 'label' => 'FSSAI', 'value' => '12345678901234', 'active' => '1'],
            ],
            'profile' => [
                'legal_name' => 'Harbor Foods LLP',
                'supplier_address' => '12 Marine Drive, Mumbai',
                'gstin' => '22AAAAA0000A1Z5',
                'state_code' => '27',
                'invoice_prefix' => 'HBR/27',
                'business_phone' => '+91 22 5555 1234',
            ],
        ])->assertRedirect(route('workspace.receipt-settings.edit', $restaurant->slug));

        $this->assertDatabaseHas('restaurant_taxes', [
            'restaurant_id' => $restaurant->id,
            'key' => 'cgst',
            'rate_basis_points' => 250,
            'active' => true,
        ]);
        $this->assertDatabaseHas('restaurant_receipt_fields', [
            'restaurant_id' => $restaurant->id,
            'key' => 'fssai',
            'value' => '12345678901234',
            'active' => true,
        ]);
        $this->assertSame('exclusive', $restaurant->fresh()->receipt_tax_mode);
        $this->assertSame('22AAAAA0000A1Z5', $restaurant->fresh()->receipt_profile['gstin']);
    }

    public function test_owner_cannot_save_duplicate_keys_or_tax_rates_above_one_hundred_percent(): void
    {
        [$restaurant, $owner] = $this->restaurantWithReceipts();
        $url = route('workspace.receipt-settings.update', $restaurant->slug);

        $this->actingAs($owner)->from(route('workspace.receipt-settings.edit', $restaurant->slug))->put($url, [
            'tax_mode' => 'inclusive',
            'taxes' => [
                ['key' => 'gst', 'label' => 'GST', 'rate' => '60', 'active' => '1'],
                ['key' => 'cgst', 'label' => 'CGST', 'rate' => '41', 'active' => '1'],
            ],
        ])->assertSessionHasErrors('taxes');

        $this->put($url, [
            'tax_mode' => 'inclusive',
            'taxes' => [
                ['key' => 'gst', 'label' => 'GST', 'rate' => '5', 'active' => '1'],
                ['key' => 'GST', 'label' => 'Another GST', 'rate' => '2', 'active' => '1'],
            ],
        ])->assertSessionHasErrors('taxes.1.key');
        $this->assertDatabaseCount('restaurant_taxes', 0);
    }

    public function test_menu_editors_viewers_and_restaurants_without_receipt_entitlement_cannot_manage_receipt_settings(): void
    {
        [$restaurant, $owner] = $this->restaurantWithReceipts();
        $menuEditor = User::factory()->create();
        $restaurant->users()->attach($menuEditor, ['role' => RestaurantRole::MenuEditor->value]);

        $this->actingAs($menuEditor)->get(route('workspace.receipt-settings.edit', $restaurant->slug))->assertForbidden();

        $otherPlan = RestaurantPlan::factory()->create(['features' => ['order_receipts' => false]]);
        $other = Restaurant::create(['name' => 'No receipt service', 'slug' => 'no-receipt-service']);
        $other->plan()->associate($otherPlan);
        $other->restaurant_plan_snapshot = $otherPlan->assignmentSnapshot();
        $other->feature_preferences = ['order_receipts' => true];
        $other->save();
        $other->users()->attach($owner, ['role' => RestaurantRole::Owner->value]);

        $this->actingAs($owner)->get(route('workspace.receipt-settings.edit', $other->slug))->assertNotFound();
    }

    /** @return array{Restaurant, User} */
    private function restaurantWithReceipts(): array
    {
        $plan = RestaurantPlan::factory()->create(['features' => [
            'table_management' => true,
            'guest_ordering' => true,
            'kitchen_display' => true,
            'customer_order_tracking' => true,
            'order_receipts' => true,
        ]]);
        $restaurant = Restaurant::create(['name' => 'Harbor-order', 'slug' => 'harbor-order']);
        $restaurant->plan()->associate($plan);
        $restaurant->restaurant_plan_snapshot = $plan->assignmentSnapshot();
        $restaurant->feature_preferences = [
            'table_management' => true,
            'guest_ordering' => true,
            'kitchen_display' => true,
            'customer_order_tracking' => true,
            'order_receipts' => true,
        ];
        $restaurant->save();
        $owner = User::factory()->create();
        $restaurant->users()->attach($owner, ['role' => RestaurantRole::Owner->value]);

        return [$restaurant->fresh(), $owner];
    }
}
