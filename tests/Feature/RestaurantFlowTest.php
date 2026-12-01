<?php

namespace Tests\Feature;

use App\Filament\Pages\Restaurants;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class RestaurantFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_publish_a_menu_from_onboarding_through_a_stable_qr_redirect(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create();
        $admin->forceFill(['is_platform_admin' => true])->save();
        $admin->saveAppAuthenticationSecret('testing-secret');
        $this->actingAs($admin, 'platform')->get('/platform')->assertOk()->assertSee('Onboard a restaurant');

        Livewire::test(Restaurants::class)
            ->set('name', 'Green Room')
            ->set('ownerName', 'Menu Owner')
            ->set('ownerEmail', 'owner@example.com')
            ->set('password', 'local-test-password')
            ->call('onboard')
            ->assertHasNoErrors()
            ->assertSee('Green Room');

        $restaurant = Restaurant::where('slug', 'green-room')->firstOrFail();
        $owner = $restaurant->users()->sole();
        $this->assertDatabaseHas('restaurant_audit_entries', [
            'restaurant_id' => $restaurant->id,
            'actor_id' => $admin->id,
            'action' => 'restaurant.onboarded',
        ]);
        $this->actingAs($owner, 'web')->get('/app')->assertOk()->assertSee('Green Room');
        $this->get('/r/green-room/menu')->assertNotFound();

        foreach (['Starters', 'Mains', 'Desserts'] as $position => $name) {
            $this->post('/app/manage/green-room/categories', ['name' => $name, 'position' => $position, 'enabled' => 1])
                ->assertRedirect('/app?restaurant=green-room')->assertSessionHasNoErrors();
        }
        $category = $restaurant->categories()->firstOrFail();
        $this->post('/app/manage/green-room/dishes', [
            'name' => 'Tomato toast',
            'menu_category_id' => $category->id,
            'price' => '240.05',
            'available' => 1,
            'image' => UploadedFile::fake()->image('toast.jpg'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $item = $restaurant->items()->sole();
        $this->assertSame(24005, $item->price_minor);
        $media = route('menu.media', [$restaurant->slug, basename($item->image)]);
        $this->get($media)->assertNotFound();

        $this->post('/app/theme-studio/green-room', [
            'preset' => 'garden', 'layout' => 'list', 'accent' => '#225533', 'intent' => 'publish', 'revision' => 0,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $publicUrl = '/r/green-room/menu';
        $this->get($publicUrl)->assertOk()->assertSee('Tomato toast')->assertSee('₹240.05')->assertSee('#225533');
        $this->get($media)->assertOk();
        $qr = $this->get('/app/manage/green-room/qr.svg')->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $this->assertStringContainsString('<svg', $qr->getContent());
        $scanUrl = '/q/'.$restaurant->qr_key;
        $this->get($scanUrl)->assertRedirect($publicUrl);

        $this->post('/app/theme-studio/green-room', [
            'preset' => 'luxury', 'layout' => 'grid', 'accent' => '#440000', 'intent' => 'draft', 'revision' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($publicUrl)->assertSee('#225533')->assertDontSee('#440000');

        $restaurant->update(['slug' => 'green-room-new']);
        $this->get($scanUrl)->assertRedirect('/r/green-room-new/menu');
    }

    public function test_platform_session_cannot_write_to_the_restaurant_workspace(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_platform_admin' => true])->save();
        $admin->saveAppAuthenticationSecret('testing-secret');
        $admin->saveAppAuthenticationRecoveryCodes(['testing-code']);
        $restaurant = Restaurant::create(['name' => 'Green Room', 'slug' => 'green-room']);
        $restaurant->users()->attach($admin);
        $this->actingAs($admin, 'platform');

        $this->post('/app/manage/green-room/categories', ['name' => 'Mains', 'position' => 0, 'enabled' => 1])
            ->assertRedirect('/app/login');

        $this->assertSame(0, $restaurant->categories()->count());
        $this->assertArrayNotHasKey('app_authentication_secret', $admin->toArray());
        $this->assertArrayNotHasKey('app_authentication_recovery_codes', $admin->toArray());
    }

    public function test_dish_category_must_be_a_single_id(): void
    {
        $owner = User::factory()->create();
        $restaurant = Restaurant::create(['name' => 'Green Room', 'slug' => 'green-room']);
        $restaurant->users()->attach($owner);
        $category = $restaurant->categories()->create(['name' => 'Mains']);

        $this->actingAs($owner)->post('/app/manage/green-room/dishes', [
            'name' => 'Toast', 'menu_category_id' => [$category->id], 'price' => '10', 'available' => 1,
        ])->assertSessionHasErrors('menu_category_id');

        $this->post('/app/manage/green-room/dishes/18446744073709551616')->assertNotFound();
        $this->assertSame(0, $restaurant->items()->count());
    }

    public function test_restaurant_membership_scopes_record_and_media_access(): void
    {
        $owner = User::factory()->create();
        $own = Restaurant::create(['name' => 'First', 'slug' => 'first']);
        $own->users()->attach($owner);
        $other = Restaurant::create(['name' => 'Second', 'slug' => 'second', 'published_at' => now()]);
        $category = $other->categories()->create(['name' => 'Other category']);
        $item = $other->items()->create([
            'name' => 'Other dish', 'menu_category_id' => $category->id,
            'price_minor' => 200, 'image' => "restaurants/{$other->id}/test.jpg",
        ]);

        $this->actingAs($owner);
        $this->get('/platform')->assertRedirect('/platform/login');
        $this->get('/app?restaurant=second')->assertNotFound();
        $this->post('/app/theme-studio/second')->assertNotFound();
        $this->post('/app/manage/first/categories/'.$category->id)->assertNotFound();
        $this->post('/app/manage/first/dishes/'.$item->id)->assertNotFound();
        $this->delete('/app/manage/first/dishes/'.$item->id)->assertNotFound();
        $this->get('/app/manage/second/qr.svg')->assertNotFound();
        $this->get('/r/first/media/test.jpg')->assertNotFound();
        $this->post('/app/manage/first/dishes', [
            'name' => 'First dish', 'menu_category_id' => $category->id,
            'price' => '10', 'available' => 1,
        ])->assertSessionHasErrors('menu_category_id');
        $this->assertSame(200, $item->refresh()->price_minor);
    }
}
