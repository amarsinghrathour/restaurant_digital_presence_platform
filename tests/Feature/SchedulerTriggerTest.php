<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class SchedulerTriggerTest extends TestCase
{
    private const ENDPOINT = '/api/operations/scheduler/run';

    private const KEY = 'f2c640cb04c40c942e1542a4c48245f7f2c640cb04c40c942e1542a4c48245f7';

    public function test_scheduler_trigger_fails_closed_when_no_key_is_configured(): void
    {
        config()->set('scheduler.trigger_key', null);

        $this->postJson(self::ENDPOINT)->assertServiceUnavailable();
    }

    public function test_scheduler_trigger_rejects_an_invalid_bearer_key(): void
    {
        config()->set('scheduler.trigger_key', self::KEY);

        $this->postJson('https://localhost'.self::ENDPOINT, [], [
            'Authorization' => 'Bearer wrong-key',
        ])->assertUnauthorized();
    }

    public function test_scheduler_trigger_rejects_http_requests(): void
    {
        config()->set('scheduler.trigger_key', self::KEY);

        $this->postJson(self::ENDPOINT, [], [
            'Authorization' => 'Bearer '.self::KEY,
        ])->assertForbidden();
    }

    public function test_scheduler_trigger_runs_only_the_laravel_scheduler_command(): void
    {
        config()->set('scheduler.trigger_key', self::KEY);
        Artisan::shouldReceive('call')->once()->with('schedule:run')->andReturn(0);

        $this->postJson('https://localhost'.self::ENDPOINT, [], [
            'Authorization' => 'Bearer '.self::KEY,
        ])->assertOk()->assertExactJson(['status' => 'ok']);
    }

    public function test_scheduler_trigger_reports_a_non_zero_command_exit(): void
    {
        config()->set('scheduler.trigger_key', self::KEY);
        Artisan::shouldReceive('call')->once()->with('schedule:run')->andReturn(1);

        $this->postJson('https://localhost'.self::ENDPOINT, [], [
            'Authorization' => 'Bearer '.self::KEY,
        ])->assertInternalServerError()->assertExactJson(['status' => 'failed']);
    }

    public function test_scheduler_trigger_is_post_only(): void
    {
        config()->set('scheduler.trigger_key', self::KEY);

        $this->getJson('https://localhost'.self::ENDPOINT, [
            'Authorization' => 'Bearer '.self::KEY,
        ])->assertMethodNotAllowed();
    }

    public function test_scheduler_trigger_is_limited_to_two_requests_per_minute(): void
    {
        config()->set('scheduler.trigger_key', self::KEY);
        Artisan::shouldReceive('call')->twice()->with('schedule:run')->andReturn(0);
        $headers = ['Authorization' => 'Bearer '.self::KEY];

        $this->postJson('https://localhost'.self::ENDPOINT, [], $headers)->assertOk();
        $this->postJson('https://localhost'.self::ENDPOINT, [], $headers)->assertOk();
        $this->postJson('https://localhost'.self::ENDPOINT, [], $headers)->assertTooManyRequests();
    }
}
