<?php

namespace Tests\Feature;

use App\Domain\Restaurants\QrScanReport;
use App\Domain\Restaurants\RecordQrScan;
use App\Domain\Restaurants\RestaurantQrDestination;
use App\Models\AvailabilityWindow;
use App\Models\Restaurant;
use App\Models\RestaurantQrCode;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class QrAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_redirects_record_only_successful_get_visits_and_never_depend_on_analytics(): void
    {
        $restaurant = $this->restaurant('harbor');
        $code = RestaurantQrCode::factory()->create(['restaurant_id' => $restaurant->id]);
        $disabled = RestaurantQrCode::factory()->create(['restaurant_id' => $restaurant->id, 'active' => false]);

        $this->get(route('menu.qr', $restaurant->qr_key))->assertRedirect(route('menu.show', $restaurant->slug));
        $this->get(route('menu.qr', $code->key))->assertRedirect(route('menu.show', $restaurant->slug));
        $this->get(route('menu.qr', $disabled->key))->assertNotFound();
        $this->call('HEAD', route('menu.qr', $code->key))->assertRedirect();
        $this->assertDatabaseCount('restaurant_qr_scans', 2);
        $this->assertDatabaseHas('restaurant_qr_scans', ['restaurant_id' => $restaurant->id, 'qr_type' => 'legacy', 'qr_code_id' => null]);
        $this->assertDatabaseHas('restaurant_qr_scans', [
            'restaurant_id' => $restaurant->id, 'qr_type' => 'managed',
            'qr_code_id' => $code->id, 'destination' => 'default_menu',
        ]);

        $this->mock(RecordQrScan::class)->shouldReceive('__invoke')->once()->andThrow(new RuntimeException('Analytics unavailable'));
        $this->get(route('menu.qr', $code->key))->assertRedirect(route('menu.show', $restaurant->slug));
    }

    public function test_scan_stores_coarse_metadata_only_and_visitor_keys_are_scoped_to_day_and_tenant(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-30 23:59', 'Asia/Kolkata'));
        $restaurant = $this->restaurant('harbor');
        $other = $this->restaurant('other');
        $request = Request::create('/q/example', server: [
            'REMOTE_ADDR' => '192.0.2.10',
            'HTTP_USER_AGENT' => 'Mozilla/5.0 iPhone Mobile private-ua-marker',
            'HTTP_REFERER' => 'https://News.Example.org/private/path?token=private-token',
        ]);
        $request->setLaravelSession(app('session')->driver());
        $record = app(RecordQrScan::class);

        $record($request, $restaurant, null);
        $record($request, $restaurant, null);
        $record($request, $other, null);
        $this->travel(2)->minutes();
        $request->headers->set('referer', 'https://192.0.2.10/hidden?secret=1');
        $record($request, $restaurant, null);

        [$first, $repeat, $crossTenant, $nextDay] = DB::table('restaurant_qr_scans')->orderBy('id')->get()->all();
        $this->assertSame('news.example.org', $first->referrer_host);
        $this->assertSame('mobile', $first->device);
        $this->assertSame('2026-11-30', $first->scan_date);
        $this->assertSame('2026-12-01', $nextDay->scan_date);
        $this->assertNull($nextDay->referrer_host);
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $first->visitor_key);
        $this->assertSame($first->visitor_key, $repeat->visitor_key);
        $this->assertNotSame($first->visitor_key, $crossTenant->visitor_key);
        $this->assertNotSame($first->visitor_key, $nextDay->visitor_key);

        $persisted = json_encode([$first, $repeat, $crossTenant, $nextDay], JSON_THROW_ON_ERROR);
        foreach (['192.0.2.10', 'private-ua-marker', '/private/path', 'private-token', $request->session()->getId()] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $persisted);
        }
    }

    public function test_unavailable_managed_default_and_table_codes_do_not_redirect_or_record_scans(): void
    {
        $restaurant = $this->restaurant('harbor');
        $defaultMenu = $restaurant->defaultMenu;
        $defaultCode = RestaurantQrCode::factory()->for($restaurant)->create([
            'destination' => RestaurantQrDestination::DefaultMenu,
        ]);
        $tableCode = RestaurantQrCode::factory()->for($restaurant)->create([
            'destination' => RestaurantQrDestination::Table,
            'table_label' => 'Patio 4',
        ]);

        $defaultMenu->update(['enabled' => false]);
        $this->get(route('menu.qr', $defaultCode->key))->assertNotFound();
        $this->get(route('menu.qr', $tableCode->key))->assertNotFound();
        $this->assertDatabaseCount('restaurant_qr_scans', 0);

        $this->travelTo(CarbonImmutable::parse('2026-11-30 12:30:00', 'Asia/Kolkata'));
        $defaultMenu->update(['enabled' => true]);
        AvailabilityWindow::create([
            'restaurant_id' => $restaurant->id,
            'menu_id' => $defaultMenu->id,
            'iso_weekday' => 1,
            'starts_at_minute' => 10 * 60,
            'ends_at_minute' => 11 * 60,
        ]);

        $this->get(route('menu.qr', $defaultCode->key))->assertNotFound();
        $this->get(route('menu.qr', $tableCode->key))->assertNotFound();
        $this->assertDatabaseCount('restaurant_qr_scans', 0);

        $this->get(route('menu.qr', $restaurant->qr_key))->assertRedirect(route('menu.show', $restaurant->slug));
        $this->assertDatabaseCount('restaurant_qr_scans', 1);
    }

    public function test_reports_group_daily_estimates_by_month_and_respect_code_and_tenant_filters(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00', 'Asia/Kolkata'));
        $restaurant = $this->restaurant('harbor');
        $other = $this->restaurant('other');
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $restaurant->users()->attach($owner, ['role' => 'owner']);
        $restaurant->users()->attach($viewer, ['role' => 'viewer']);
        $code = RestaurantQrCode::factory()->create([
            'restaurant_id' => $restaurant->id, 'name' => 'Patio card',
            'destination' => RestaurantQrDestination::Table, 'table_label' => 'Patio 7',
        ]);
        $otherCode = RestaurantQrCode::factory()->create(['restaurant_id' => $other->id, 'name' => 'Private asset']);
        $request = Request::create('/q/example', server: ['HTTP_REFERER' => 'https://ref.example/ignored']);
        $request->setLaravelSession(app('session')->driver());
        $record = app(RecordQrScan::class);
        $record($request, $restaurant, $code);
        $record($request, $restaurant, $code);
        $record($request, $restaurant, null);
        $record($request, $other, $otherCode);
        $this->travel(-1)->days();
        $record($request, $restaurant, $code);
        $this->travel(1)->days();

        $report = app(QrScanReport::class)->summarize($restaurant, 7, 'month', (string) $code->id, 'table');
        $this->assertSame(['2026-12', '2026-11'], $report['periods']->pluck('period')->all());
        $this->assertSame([2, 1], $report['periods']->pluck('total_scans')->map(fn ($count) => (int) $count)->all());
        $this->assertSame([1, 1], $report['periods']->pluck('daily_visitors')->map(fn ($count) => (int) $count)->all());
        $this->assertSame('ref.example', $report['referrers']->sole()->referrer_host);
        $this->assertSame('unknown', $report['devices']->sole()->device);

        $url = route('qr-analytics.index', $restaurant->slug);
        $this->actingAs($owner)->get($url.'?grouping=month&code='.$code->id)->assertOk()
            ->assertSee('Patio 7')->assertSee('2026-12')->assertSee('ref.example')->assertDontSee('Private asset');
        $this->get($url.'?code='.$otherCode->id)->assertNotFound();
        $this->get(route('qr-analytics.index', $other->slug))->assertNotFound();
        $this->actingAs($viewer)->get($url)->assertForbidden();
    }

    public function test_pruner_preserves_rows_at_the_retention_boundary(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 12:00', 'UTC'));
        $restaurant = $this->restaurant('harbor');
        $base = ['restaurant_id' => $restaurant->id, 'qr_type' => 'legacy', 'device' => 'unknown'];
        $boundary = now()->subDays(QrScanReport::RETENTION_DAYS);
        foreach ([$boundary->copy()->subSecond(), $boundary, now()] as $time) {
            DB::table('restaurant_qr_scans')->insert($base + ['scanned_at' => $time, 'scan_date' => $time->toDateString()]);
        }

        $this->artisan('qr:prune-scans')->expectsOutput('Removed 1 expired QR scans.')->assertSuccessful();
        $this->assertDatabaseCount('restaurant_qr_scans', 2);
        $this->assertDatabaseHas('restaurant_qr_scans', ['scanned_at' => $boundary]);
    }

    private function restaurant(string $slug): Restaurant
    {
        return Restaurant::create(['name' => ucfirst($slug), 'slug' => $slug, 'published_at' => now()]);
    }
}
