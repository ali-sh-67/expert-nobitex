<?php

namespace Tests\Unit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SyncMarketPairsCommandTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_synchronizes_the_active_market_catalog(): void
    {
        Http::fake([
            '*' => Http::response([
                'status' => 'ok',
                'stats' => [
                    'btc-rls' => ['isClosed' => false],
                    'eth-usdt' => ['isClosed' => false],
                ],
            ]),
        ]);

        $this->artisan('nobitex:smp')
            ->expectsOutputToContain('Market pairs synchronized successfully.')
            ->expectsOutputToContain('Active pairs: 2')
            ->assertSuccessful();

        $this->assertDatabaseHas('pairs', [
            'symbol' => 'BTC-RLS',
            'is_active' => true,
        ]);
    }

    #[Test]
    public function it_reports_api_errors_without_crashing(): void
    {
        Http::fake([
            '*' => Http::response('Service unavailable', 503),
        ]);

        $this->artisan('nobitex:smp')
            ->expectsOutputToContain('Could not connect to the Nobitex market API')
            ->assertFailed();

        $this->assertDatabaseCount('pairs', 0);
    }
}
