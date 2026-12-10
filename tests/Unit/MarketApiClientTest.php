<?php

namespace Tests\Unit;

use App\Services\Nobitex\MarketApiClient;
use App\Services\Nobitex\MarketApiException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MarketApiClientTest extends TestCase
{
    #[Test]
    public function it_extracts_base_and_quote_symbols_from_the_api_response(): void
    {
        Http::fake([
            '*' => Http::response([
                'status' => 'ok',
                'stats' => [
                    'btc-rls' => ['isClosed' => false],
                    'eth-usdt' => ['isClosed' => false],
                    '1k_shib-usdt' => ['isClosed' => false],
                ],
            ]),
        ]);

        $markets = $this->client()->fetchMarkets();

        $this->assertSame([
            [
                'symbol' => 'BTC-RLS',
                'base_symbol' => 'BTC',
                'quote_symbol' => 'RLS',
                'is_closed' => false,
                'is_active' => true,
            ],
            [
                'symbol' => 'ETH-USDT',
                'base_symbol' => 'ETH',
                'quote_symbol' => 'USDT',
                'is_closed' => false,
                'is_active' => true,
            ],
            [
                'symbol' => '1K_SHIB-USDT',
                'base_symbol' => '1K_SHIB',
                'quote_symbol' => 'USDT',
                'is_closed' => false,
                'is_active' => true,
            ],
        ], $markets);
    }

    #[Test]
    public function it_marks_closed_markets_and_ignores_invalid_entries(): void
    {
        Http::fake([
            '*' => Http::response([
                'status' => 'ok',
                'stats' => [
                    'btc-rls' => ['isClosed' => false],
                    'pmn-rls' => ['isClosed' => true],
                    'invalid-market-symbol' => ['isClosed' => false],
                    'notamarket' => ['isClosed' => false],
                    'eth-usdt' => 'invalid payload',
                ],
            ]),
        ]);

        $markets = collect($this->client()->fetchMarkets())->keyBy('symbol');

        $this->assertCount(2, $markets);
        $this->assertTrue($markets['PMN-RLS']['is_closed']);
        $this->assertFalse($markets['PMN-RLS']['is_active']);
        $this->assertTrue($markets['BTC-RLS']['is_active']);
    }

    #[Test]
    public function it_fails_when_the_api_returns_an_error_status(): void
    {
        Http::fake([
            '*' => Http::response(['status' => 'error'], 200),
        ]);

        $this->expectException(MarketApiException::class);
        $this->expectExceptionMessage('Invalid response received');

        $this->client()->fetchMarkets();
    }

    #[Test]
    public function it_fails_when_the_api_is_unreachable(): void
    {
        Http::fake([
            '*' => Http::response('Service unavailable', 503),
        ]);

        $this->expectException(MarketApiException::class);
        $this->expectExceptionMessage('Could not connect to the Nobitex market API');

        $this->client()->fetchMarkets();
    }

    #[Test]
    public function it_fails_when_no_valid_market_is_returned(): void
    {
        Http::fake([
            '*' => Http::response([
                'status' => 'ok',
                'stats' => [
                    'notamarket' => ['isClosed' => false],
                ],
            ]),
        ]);

        $this->expectException(MarketApiException::class);
        $this->expectExceptionMessage('did not return any valid market');

        $this->client()->fetchMarkets();
    }

    private function client(): MarketApiClient
    {
        return new MarketApiClient('https://nobitex.test', 1);
    }
}
