<?php

namespace Tests\Feature;

use App\Domain\Orders\RenderRestaurantOrderReceipt;
use App\Domain\Restaurants\RestaurantRole;
use App\Models\Menu;
use App\Models\Restaurant;
use App\Models\RestaurantDomain;
use App\Models\RestaurantOrder;
use App\Models\RestaurantOrderLine;
use App\Models\RestaurantPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RestaurantOrderReceiptTest extends TestCase
{
    use RefreshDatabase;

    public function test_inr_formatter_uses_indian_grouping_and_two_minor_digits(): void
    {
        $this->assertSame('INR 1,23,456.78', RenderRestaurantOrderReceipt::formatAmount(12345678, 'INR'));
        $this->assertSame('INR 12.05', RenderRestaurantOrderReceipt::formatAmount(1205, 'INR'));
        $this->assertSame('INR 0.00', RenderRestaurantOrderReceipt::formatAmount(0, 'INR'));
    }

    public function test_guest_and_staff_receipts_are_pdf_attachments_with_private_headers_and_snapshot_data(): void
    {
        [$restaurant, $order, $owner, $token, $menu] = $this->receiptOrder();
        $oldRestaurantName = $order->restaurant_name;
        $oldMenuName = $order->menu_name;
        $restaurant->update(['name' => 'Renamed Restaurant']);
        $menu->update(['name' => 'Renamed Menu']);
        $restaurant->items()->update(['name' => 'Renamed dish', 'price_minor' => 9999999]);
        $restaurant->tables()->update(['name' => 'Renamed table']);

        $guestReceipt = $this->get('/o/'.$token.'/receipt.pdf')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="tableleaf-receipt-'.$order->order_number.'.pdf"')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $guestPdf = $guestReceipt->getContent();
        $this->assertStringStartsWith('%PDF-', $guestPdf);
        $this->assertStringContainsString($oldRestaurantName, $guestPdf);
        $this->assertStringContainsString($oldMenuName, $guestPdf);
        $this->assertStringContainsString('Paneer Tikka - Large', $guestPdf);
        $this->assertMatchesRegularExpression('/Date:.*(?:UTC|IST)/', $guestPdf);
        $this->assertStringContainsString('INR 1,23,456.78', $guestPdf);
        $this->assertStringContainsString('INR 61,728.39', $guestPdf);
        $this->assertStringNotContainsString('INR 99,999.99', $guestPdf);
        $this->assertStringContainsString('Garden 6', $guestPdf);
        $this->assertStringNotContainsString('Renamed Restaurant', $guestPdf);
        $this->assertStringNotContainsString('Renamed Menu', $guestPdf);
        $this->assertStringNotContainsString('Renamed dish', $guestPdf);
        $this->assertStringNotContainsString($token, $guestPdf);
        $this->assertStringNotContainsString('Tax Invoice', $guestPdf);

        $this->actingAs($owner)->get(route('restaurant-orders.receipt', [$restaurant->slug, $order->id]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="tableleaf-receipt-'.$order->order_number.'.pdf"');
        $staffPng = $this->actingAs($owner)
            ->get(route('restaurant-orders.receipt-format', [$restaurant->slug, $order->id, 'png']))
            ->assertOk()->assertHeader('Content-Type', 'image/png')->getContent();
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $staffPng);
        $this->actingAs($owner)->get(route('restaurant-orders.receipt-format', [$restaurant->slug, $order->id, 'svg']))
            ->assertOk()->assertHeader('Content-Type', 'image/svg+xml')->assertSee('<svg', false);

        $png = $this->get('/o/'.$token.'/receipt.png')->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Content-Disposition', 'attachment; filename="tableleaf-receipt-'.$order->order_number.'.png"')
            ->getContent();
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $png);
        $this->get('/o/'.$token.'/receipt.svg')->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml')
            ->assertSee('<svg', false)
            ->assertSee('ORDER / TAX RECEIPT', false);
    }

    public function test_receipt_routes_enforce_grant_opt_in_and_active_plan_term(): void
    {
        [$restaurant, $order, $owner, $token] = $this->receiptOrder();
        $guestRoute = '/o/'.$token.'/receipt.pdf';
        $staffRoute = route('restaurant-orders.receipt', [$restaurant->slug, $order->id]);
        $this->actingAs($owner);

        $this->get($guestRoute)->assertOk();
        $this->get($staffRoute)->assertOk();

        $restaurant->feature_preferences = ['table_management' => true, 'guest_ordering' => true, 'kitchen_display' => true, 'order_receipts' => false];
        $restaurant->save();
        $this->get($guestRoute)->assertNotFound();
        $this->get($staffRoute)->assertNotFound();
        $this->get(route('restaurant-orders.kitchen.poll', $restaurant->slug))
            ->assertOk()->assertJsonPath('receipts_enabled', false);

        $restaurant->feature_preferences = ['table_management' => true, 'guest_ordering' => true, 'kitchen_display' => true, 'order_receipts' => true];
        $snapshot = $restaurant->restaurant_plan_snapshot;
        $snapshot['features']['order_receipts'] = false;
        $restaurant->restaurant_plan_snapshot = $snapshot;
        $restaurant->save();
        $this->get($guestRoute)->assertNotFound();
        $this->get($staffRoute)->assertNotFound();

        $snapshot['features']['order_receipts'] = true;
        $restaurant->restaurant_plan_snapshot = $snapshot;
        $restaurant->plan_expires_at = now()->subSecond();
        $restaurant->save();
        $this->get($guestRoute)->assertNotFound();
        $this->get($staffRoute)->assertNotFound();
    }

    public function test_foreign_guest_tokens_custom_domains_and_staff_orders_cannot_cross_tenants(): void
    {
        [$restaurant, $order, $owner, $token] = $this->receiptOrder();
        [$otherRestaurant, $otherOrder, , $otherToken] = $this->receiptOrder('other-receipts');
        RestaurantDomain::factory()->for($restaurant)->create([
            'domain' => 'receipts.example', 'verified_at' => now(), 'tls_verified_at' => now(),
        ]);
        $this->get('/o/'.$token)->assertOk()
            ->assertViewHas('receiptsEnabled', true)
            ->assertViewHas('receiptUrl', fn (string $url): bool => str_ends_with($url, '/o/'.$token.'/receipt.pdf'));

        $this->withServerVariables(['HTTPS' => 'on', 'SERVER_PORT' => '443']);

        $this->get('https://receipts.example/order/'.$token.'/receipt.pdf')->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->get('https://receipts.example/order/'.$token)->assertOk()
            ->assertViewHas('receiptsEnabled', true)
            ->assertViewHas('receiptUrl', '/order/'.$token.'/receipt.pdf');
        $this->get('https://receipts.example/order/'.$otherToken.'/receipt.pdf')->assertNotFound();
        $this->actingAs($owner)->get(route('restaurant-orders.receipt', [$restaurant->slug, $otherOrder->id]))
            ->assertNotFound();
        $this->get('http://localhost:8000/o/'.$otherToken.'/receipt.pdf')->assertOk();
        $this->get('http://localhost:8000/o/'.Str::random(64).'/receipt.pdf')->assertNotFound();
        $this->assertNotSame($restaurant->id, $otherRestaurant->id);
    }

    public function test_kitchen_role_can_download_but_viewer_cannot_download_receipts(): void
    {
        [$restaurant, $order] = $this->receiptOrder();
        $kitchen = User::factory()->create();
        $viewer = User::factory()->create();
        $restaurant->users()->attach($kitchen, ['role' => RestaurantRole::Kitchen->value]);
        $restaurant->users()->attach($viewer, ['role' => RestaurantRole::Viewer->value]);

        $this->actingAs($kitchen)->get(route('restaurant-orders.receipt', [$restaurant->slug, $order->id]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('restaurant-orders.kitchen', $restaurant->slug))->assertViewHas('receiptsEnabled', true);
        $this->get(route('restaurant-orders.kitchen.poll', $restaurant->slug))->assertJsonPath('receipts_enabled', true);
        $this->actingAs($viewer)->get(route('restaurant-orders.receipt', [$restaurant->slug, $order->id]))
            ->assertForbidden();
    }

    public function test_long_orders_are_paginated_without_splitting_or_omitting_snapshot_lines(): void
    {
        [$restaurant, $order, , $token] = $this->receiptOrder();
        for ($index = 1; $index <= 90; $index++) {
            RestaurantOrderLine::query()->create([
                'restaurant_id' => $restaurant->id,
                'restaurant_order_id' => $order->id,
                'menu_name' => $order->menu_name,
                'category_name' => 'Sides',
                'item_name' => 'Long line '.$index.' with details for a family sized serving',
                'variant_name' => $index % 2 === 0 ? 'Extra large' : null,
                'quantity' => 1,
                'unit_price_minor' => 100,
                'line_total_minor' => 100,
            ]);
        }

        $pdf = $this->get('/o/'.$token.'/receipt.pdf')->assertOk()->getContent();
        preg_match_all('/\/Type \/Page\b/', $pdf, $matches);
        $this->assertCount(1, $matches[0]);
        $this->assertStringContainsString('Long line 1 with details for a', $pdf);
        $this->assertStringContainsString('Long line 90 with details for a', $pdf);
    }

    public function test_non_latin_snapshot_names_receive_core_font_safe_contextual_fallbacks(): void
    {
        [, $order, , $token] = $this->receiptOrder();
        $order->forceFill([
            'restaurant_name' => '日本語のみ',
            'menu_name' => '日本語のメニュー',
            'table_name' => '日本語のテーブル',
        ])->save();
        $order->lines()->firstOrFail()->forceFill(['item_name' => '日本語の料理'])->save();

        $pdf = $this->get('/o/'.$token.'/receipt.pdf')->assertOk()->getContent();
        $this->assertStringContainsString('Restaurant', $pdf);
        $this->assertStringContainsString('Table: Table', $pdf);
        $this->assertStringContainsString('Menu: Menu', $pdf);
        $this->assertStringContainsString('Menu item', $pdf);
    }

    public function test_thermal_receipt_renders_snapshotted_tax_and_business_fields(): void
    {
        [$restaurant, $order, , $token] = $this->receiptOrder();
        $order->forceFill([
            'invoice_profile_snapshot' => [
                'legal_name' => 'Snapshot Foods LLP',
                'gstin' => '22AAAAA0000A1Z5',
                'supplier_address' => 'Mumbai',
            ],
            'receipt_fields_snapshot' => [['label' => 'FSSAI', 'value' => '12345678901234']],
        ])->save();
        $order->taxes()->create([
            'restaurant_id' => $restaurant->id,
            'key' => 'cgst',
            'label' => 'CGST',
            'rate_basis_points' => 250,
            'taxable_minor' => 10000,
            'amount_minor' => 250,
        ]);

        $pdf = $this->get('/o/'.$token.'/receipt.pdf')->assertOk()->getContent();

        $this->assertStringContainsString('ORDER / TAX RECEIPT', $pdf);
        $this->assertStringContainsString('Snapshot Foods LLP', $pdf);
        $this->assertStringContainsString('GSTIN: 22AAAAA0000A1Z5', $pdf);
        $this->assertStringContainsString('CGST \\(2.50%\\)', $pdf);
        $this->assertStringContainsString('Taxable: INR 100.00', $pdf);
        $this->assertStringContainsString('Tax: INR 2.50', $pdf);
        $this->assertStringContainsString('FSSAI: 12345678901234', $pdf);
        $this->assertStringContainsString('TOTAL: INR 1,23,456.78', $pdf);
    }

    /** @return array{Restaurant, RestaurantOrder, User, string, Menu} */
    private function receiptOrder(string $slug = 'receipt-restaurant'): array
    {
        $plan = RestaurantPlan::factory()->create(['features' => [
            'table_management' => true,
            'guest_ordering' => true,
            'kitchen_display' => true,
            'order_receipts' => true,
        ]]);
        $restaurant = Restaurant::create(['name' => 'Snapshot Restaurant', 'slug' => $slug, 'published_at' => now()]);
        $restaurant->plan()->associate($plan);
        $restaurant->restaurant_plan_snapshot = $plan->assignmentSnapshot();
        $restaurant->feature_preferences = [
            'table_management' => true,
            'guest_ordering' => true,
            'kitchen_display' => true,
            'order_receipts' => true,
        ];
        $restaurant->save();
        $menu = $restaurant->defaultMenu;
        $menu->update(['name' => 'Snapshot Menu']);
        $category = $menu->categories()->create(['name' => 'Main course']);
        $restaurant->items()->create([
            'name' => 'Paneer Tikka',
            'menu_category_id' => $category->id,
            'price_minor' => 6172839,
            'available' => true,
        ]);
        $table = $restaurant->tables()->create(['name' => 'Garden 6']);
        $owner = User::factory()->create();
        $restaurant->users()->attach($owner, ['role' => RestaurantRole::Owner->value]);
        $token = Str::random(64);
        $order = RestaurantOrder::query()->create([
            'restaurant_id' => $restaurant->id,
            'restaurant_table_id' => $table->id,
            'menu_id' => $menu->id,
            'request_token_hash' => hash('sha256', $token),
            'restaurant_name' => 'Snapshot Restaurant',
            'menu_name' => 'Snapshot Menu',
            'table_name' => 'Garden 6',
            'currency' => 'INR',
            'payment_method' => 'at_restaurant',
            'payment_status' => 'pending',
            'bill_requested_at' => now(),
            'subtotal_minor' => 12345678,
            'total_minor' => 12345678,
            'placed_at' => now(),
        ]);
        RestaurantOrderLine::query()->create([
            'restaurant_id' => $restaurant->id,
            'restaurant_order_id' => $order->id,
            'menu_name' => 'Snapshot Menu',
            'category_name' => 'Main course',
            'item_name' => 'Paneer Tikka',
            'variant_name' => 'Large',
            'quantity' => 2,
            'unit_price_minor' => 6172839,
            'line_total_minor' => 12345678,
        ]);

        return [$restaurant->fresh(), $order->fresh()->load('lines'), $owner, $token, $menu];
    }
}
