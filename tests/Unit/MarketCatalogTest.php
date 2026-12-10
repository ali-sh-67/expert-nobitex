<?php

namespace Tests\Unit;

use App\Models\Pairs;
use App\Services\Nobitex\MarketApiClient;
use App\Services\Nobitex\MarketCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MarketCatalogTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_synchronizes_market_metadata_and_only_exposes_active_markets(): void
    {
        Http::fake(['*' => $this->response()]);

        Pairs::query()->create([
            'symbol' => 'DOGEIRT',
            'is_closed' => false,
            'is_active' => true,
        ]);

        $summary = $this->catalog()->refresh();

        $this->assertSame(4, $summary['total']);
        $this->assertSame(3, $summary['active']);
        $this->assertSame(1, $summary['closed']);
        $this->assertSame(1, $summary['deactivated']);

        $this->assertDatabaseHas('pairs', [
            'symbol' => 'BTC-RLS',
            'base_symbol' => 'BTC',
            'quote_symbol' => 'RLS',
            'is_closed' => false,
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('pairs', [
            'symbol' => 'PMN-RLS',
            'is_closed' => true,
            'is_active' => false,
        ]);

        $this->assertDatabaseHas('pairs', [
            'symbol' => 'DOGEIRT',
            'is_active' => false,
        ]);

        $this->assertSame([
            '1K_SHIB-USDT',
            'BTC-RLS',
            'ETH-USDT',
        ], $this->catalog()->activeSymbols());
    }

    #[Test]
    public function it_updates_existing_markets_without_creating_duplicates(): void
    {
        Http::fake(['*' => $this->response()]);

        Pairs::query()->create([
            'symbol' => 'BTC-RLS',
            'base_symbol' => 'OLD',
            'quote_symbol' => 'OLD',
            'is_closed' => true,
            'is_active' => false,
        ]);

        $this->catalog()->refresh();
        $this->catalog()->refresh();

        $this->assertDatabaseCount('pairs', 4);
        $this->assertDatabaseHas('pairs', [
            'symbol' => 'BTC-RLS',
            'base_symbol' => 'BTC',
            'quote_symbol' => 'RLS',
            'is_closed' => false,
            'is_active' => true,
        ]);
    }

    #[Test]
    public function it_does_not_call_the_api_again_while_the_catalog_is_fresh(): void
    {
        Http::fake(['*' => $this->response()]);

        $catalog = $this->catalog();

        $this->assertTrue($catalog->refreshIfStale());
        $this->assertFalse($catalog->refreshIfStale());

        Http::assertSentCount(1);
        $this->assertNotNull($catalog->lastSynchronizedAt());
    }

    /**
     * @return array<string, mixed>
     */
    private function response(): array
    {
        return [
            'status' => 'ok',
            'stats' => [
                'btc-rls' => ['isClosed' => false],
                'eth-usdt' => ['isClosed' => false],
                '1k_shib-usdt' => ['isClosed' => false],
                'pmn-rls' => ['isClosed' => true],
                'invalid-market-symbol' => ['isClosed' => false],
            ],
        ];
    }

    private function catalog(): MarketCatalog
    {
        return new MarketCatalog(new MarketApiClient('https://nobitex.test', 1));
    }
}
