<?php

namespace Tests\Feature;

use App\Domain\WhatsApp\RespondToWhatsAppGuest;
use App\Models\Restaurant;
use App\Models\RestaurantSiteProfile;
use App\Models\RestaurantWhatsAppConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RestaurantWhatsAppBotTest extends TestCase
{
    use RefreshDatabase;

    public function test_menu_command_replies_with_restaurant_menu_and_human_fallback(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.reply']]], 200)]);
        [$restaurant, $connection] = $this->connectedRestaurant();

        app(RespondToWhatsAppGuest::class)->handle($connection, [
            'timestamp' => (string) now()->timestamp,
            'from' => '919876543210',
            'text' => ['body' => 'MENU'],
        ]);

        Http::assertSent(fn ($request): bool => str_contains($request['text']['body'], route('menu.show', $restaurant->slug))
            && str_contains($request['text']['body'], 'For direct help'));
    }

    public function test_hours_command_uses_published_restaurant_hours(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.reply']]], 200)]);
        [$restaurant, $connection] = $this->connectedRestaurant();
        RestaurantSiteProfile::factory()->create([
            'restaurant_id' => $restaurant->id,
            'opening_hours' => ['monday' => ['opens' => '10:00', 'closes' => '22:00']],
        ]);

        app(RespondToWhatsAppGuest::class)->handle($connection, [
            'timestamp' => (string) now()->timestamp,
            'from' => '919876543210',
            'text' => ['body' => 'HOURS'],
        ]);

        Http::assertSent(fn ($request): bool => str_contains($request['text']['body'], 'Monday: 10:00–22:00'));
    }

    public function test_bot_does_not_reply_outside_the_customer_service_window(): void
    {
        Http::fake();
        [, $connection] = $this->connectedRestaurant();

        app(RespondToWhatsAppGuest::class)->handle($connection, [
            'timestamp' => (string) now()->subHours(25)->timestamp,
            'from' => '919876543210',
            'text' => ['body' => 'MENU'],
        ]);

        Http::assertNothingSent();
    }

    /** @return array{Restaurant, RestaurantWhatsAppConnection} */
    private function connectedRestaurant(): array
    {
        $restaurant = Restaurant::create(['name' => 'Bot test', 'slug' => 'bot-test']);
        $snapshot = $restaurant->planSnapshot();
        $snapshot['features']['whatsapp_automation'] = true;
        $restaurant->forceFill([
            'restaurant_plan_snapshot' => $snapshot,
            'feature_preferences' => ['whatsapp_automation' => true],
        ])->save();
        $connection = RestaurantWhatsAppConnection::query()->create([
            'restaurant_id' => $restaurant->id,
            'business_account_id' => 'waba-bot-test',
            'phone_number_id' => 'phone-bot-test',
            'business_name' => $restaurant->name,
            'display_phone_number' => '+911234567890',
            'access_token' => 'test-token',
            'status' => 'connected',
            'connected_at' => now(),
        ]);

        return [$restaurant->fresh(), $connection];
    }
}
