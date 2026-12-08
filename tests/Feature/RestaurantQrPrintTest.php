<?php

namespace Tests\Feature;

use App\Domain\Restaurants\RenderRestaurantQrExport;
use App\Models\Restaurant;
use App\Models\RestaurantDomain;
use App\Models\RestaurantQrCode;
use App\Models\RestaurantSiteImage;
use App\Models\User;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\SvgWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RestaurantQrPrintTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_download_svg_png_and_pdf_and_print_a_table_card(): void
    {
        config(['app.url' => 'https://menus.example']);
        [$restaurant, $manager] = $this->restaurant('green-room');
        $table = $restaurant->tables()->create(['name' => 'Table Seven']);
        $code = RestaurantQrCode::factory()->create([
            'restaurant_id' => $restaurant->id,
            'name' => 'Corner',
            'destination' => 'table',
            'table_id' => $table->id,
            'table_label' => 'Table Seven',
            'foreground' => '#234736',
        ]);
        $url = 'https://menus.example/q/'.$code->key;
        $this->actingAs($manager);

        $card = $this->get(route('workspace.qr-prints.show', [$restaurant->slug, strtolower($code->key)]));
        $card->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Table Seven')->assertSee('Scan for menu')->assertSee($url, false)
            ->assertSee('data:image/png;base64,', false);

        $svg = $this->get(route('workspace.qr-prints.download', [$restaurant->slug, $code->key, 'svg']));
        $svg->assertOk()->assertHeader('Content-Type', 'image/svg+xml')
            ->assertHeader('Content-Disposition', 'attachment; filename=green-room-table-seven-qr.svg');
        $independentSvg = (new SvgWriter)->write(new QrCode(
            data: $url,
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: 512,
            margin: 104,
            foregroundColor: new Color(35, 71, 54),
        ))->getString();
        $this->assertSame($independentSvg, $svg->getContent());

        $png = $this->get(route('workspace.qr-prints.download', [$restaurant->slug, $code->key, 'png']));
        $png->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Content-Disposition', 'attachment; filename=green-room-table-seven-qr.png');
        $properties = getimagesizefromstring($png->getContent());
        $this->assertSame('image/png', $properties['mime']);
        $this->assertSame($properties[0], $properties[1]);
        $this->assertGreaterThanOrEqual(700, $properties[0]);

        $pdf = $this->get(route('workspace.qr-prints.download', [$restaurant->slug, $code->key, 'pdf']));
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename=green-room-table-seven-qr.pdf')
            ->assertSee($url, false);
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());

        $matrix = app(RenderRestaurantQrExport::class)->image($restaurant, $code->key, $code, 'png')->getMatrix();
        $this->assertGreaterThanOrEqual(4 * $matrix->getBlockSize(), $matrix->getMarginLeft());

        $table->update(['name' => 'Table Eight']);
        $this->get(route('workspace.qr-prints.show', [$restaurant->slug, $code->key]))
            ->assertOk()->assertSee('Table Eight')->assertDontSee('Table Seven');
    }

    public function test_legacy_default_code_has_the_same_export_formats_even_for_draft_restaurants(): void
    {
        [$restaurant, $manager] = $this->restaurant('green-room', published: false);

        $this->actingAs($manager)
            ->get(route('workspace.qr-prints.show', [$restaurant->slug, $restaurant->qr_key]))->assertOk();
        $this->get(route('workspace.qr-prints.download', [$restaurant->slug, $restaurant->qr_key, 'pdf']))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('menu.qr', $restaurant->qr_key))->assertNotFound();
    }

    public function test_printable_qr_keeps_the_platform_origin_after_custom_domain_verification(): void
    {
        config(['app.url' => 'https://menus.example']);
        [$restaurant, $manager] = $this->restaurant('green-room');
        $code = RestaurantQrCode::factory()->create(['restaurant_id' => $restaurant->id]);
        $domain = RestaurantDomain::factory()->create([
            'restaurant_id' => $restaurant->id,
            'domain' => 'menu.green-room.example',
            'verified_at' => null,
            'tls_verified_at' => null,
        ]);
        $this->actingAs($manager);

        $pending = $this->get(route('workspace.qr-prints.show', [$restaurant->slug, $code->key]));
        $pending->assertOk()->assertSee('https://menus.example/q/'.$code->key, false);

        $domain->forceFill(['verified_at' => now(), 'tls_verified_at' => now()])->save();
        $verifiedUrl = 'https://menus.example/q/'.$code->key;
        $print = $this->get(route('workspace.qr-prints.show', [$restaurant->slug, $code->key]));
        $print->assertOk()->assertSee($verifiedUrl, false);
        $this->get(route('workspace.qr-prints.download', [$restaurant->slug, $code->key, 'pdf']))
            ->assertOk()->assertSee($verifiedUrl, false);
    }

    public function test_inactive_foreign_and_unauthorized_exports_are_unavailable(): void
    {
        [$restaurant, $manager] = $this->restaurant('green-room');
        [$other] = $this->restaurant('blue-room');
        $foreign = RestaurantQrCode::factory()->create(['restaurant_id' => $other->id]);
        $inactive = RestaurantQrCode::factory()->create(['restaurant_id' => $restaurant->id, 'active' => false]);
        $this->get(route('workspace.qr-prints.show', [$restaurant->slug, $restaurant->qr_key]))->assertRedirect();

        $this->actingAs($manager);
        $this->get(route('workspace.qr-prints.download', [$restaurant->slug, $foreign->key, 'svg']))->assertNotFound();
        $this->get(route('workspace.qr-prints.download', [$restaurant->slug, $inactive->key, 'pdf']))->assertNotFound();
        $this->get(route('workspace.qr-prints.download', [$other->slug, $other->qr_key, 'pdf']))->assertNotFound();
        $this->get(route('workspace.qr-prints.download', [$restaurant->slug, $restaurant->qr_key, 'ps']))->assertNotFound();

        $viewer = User::factory()->create();
        $restaurant->users()->attach($viewer, ['role' => 'viewer']);
        $this->actingAs($viewer)->get(route('workspace.qr-prints.show', [$restaurant->slug, $restaurant->qr_key]))
            ->assertForbidden();
    }

    public function test_export_uses_only_the_restaurants_normalized_logo(): void
    {
        Storage::fake('local');
        [$restaurant, $manager] = $this->restaurant('green-room');
        [$other] = $this->restaurant('blue-room');
        $code = RestaurantQrCode::factory()->create(['restaurant_id' => $restaurant->id, 'use_logo' => true]);
        $foreignLogo = RestaurantSiteImage::factory()->forRestaurant($other)->create(['kind' => 'logo']);
        $this->storeLogo($foreignLogo);
        $url = route('workspace.qr-prints.download', [$restaurant->slug, $code->key, 'svg']);

        $this->actingAs($manager)->get($url)->assertOk()->assertDontSee('data:image/webp;base64,', false);
        $logo = RestaurantSiteImage::factory()->forRestaurant($restaurant)->create(['kind' => 'logo']);
        $this->storeLogo($logo);
        $this->get($url)->assertOk()->assertSee('data:image/webp;base64,', false)->assertDontSee($logo->path(), false);
        $this->get(route('workspace.qr-prints.download', [$restaurant->slug, $code->key, 'png']))
            ->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_existing_unreadable_colors_fall_back_to_black_on_white(): void
    {
        [$restaurant] = $this->restaurant('green-room');
        $code = RestaurantQrCode::factory()->create([
            'restaurant_id' => $restaurant->id, 'foreground' => '#ffffff', 'background' => '#000000',
        ]);

        $svg = app(RenderRestaurantQrExport::class)->image($restaurant, $code->key, $code, 'svg')->getString();
        $this->assertStringContainsString('<rect x="0" y="0"', $svg);
        $this->assertStringContainsString('fill="#ffffff"', $svg);
        $this->assertStringContainsString('<path fill="#000000"', $svg);
    }

    private function storeLogo(RestaurantSiteImage $logo): void
    {
        $image = imagecreatetruecolor(64, 32);
        ob_start();
        imagewebp($image);
        Storage::disk('local')->put($logo->path(), ob_get_clean());
    }

    /** @return array{Restaurant, User} */
    private function restaurant(string $slug, bool $published = true): array
    {
        $user = User::factory()->create();
        $restaurant = Restaurant::create([
            'name' => ucwords(str_replace('-', ' ', $slug)),
            'slug' => $slug,
            'published_at' => $published ? now() : null,
        ]);
        $restaurant->users()->attach($user, ['role' => 'manager']);

        return [$restaurant, $user];
    }
}
