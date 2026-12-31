<?php

namespace Tests\Feature;

use App\Enums\IconSet;
use App\Support\AppSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_reports_backend_and_database_without_any_details(): void
    {
        $this->getJson('/status')
            ->assertOk()
            ->assertJsonPath('backend', 'ok')
            ->assertJsonPath('database', 'ok')
            ->assertJsonPath('apiVersion', 'v1')
            ->assertJsonStructure(['backend', 'database', 'checkedAt', 'apiVersion', 'appVersion', 'siteName', 'icons', 'build'])
            ->assertJsonCount(8);
    }

    public function test_the_icon_set_is_readable_without_a_login(): void
    {
        $this->getJson('/status')->assertJsonPath('icons', 'free');

        AppSettings::setIconSet(IconSet::PRO);

        $this->getJson('/status')->assertJsonPath('icons', 'pro');
    }

    public function test_the_frontend_may_read_the_status_across_origins(): void
    {
        $this->getJson('/status', ['Origin' => 'http://localhost:3000'])
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000');
    }

    public function test_status_is_rate_limited_so_re_checking_cannot_be_abused(): void
    {
        for ($request = 0; $request < 30; $request++) {
            $this->getJson('/status')->assertOk();
        }

        $this->getJson('/status')->assertStatus(429);
    }

    public function test_status_needs_no_login(): void
    {
        $this->getJson('/status')->assertOk()->assertJsonMissingPath('version');
    }

    public function test_status_answers_503_when_the_database_does_not_answer(): void
    {
        DB::shouldReceive('connection')->andThrow(new \RuntimeException('database is down'));

        $this->getJson('/status')
            ->assertStatus(503)
            ->assertJson(['backend' => 'ok', 'database' => 'error', 'icons' => null])
            ->assertJsonMissingPath('message');
    }
}
