<?php

namespace App\Console\Commands;

use App\Enums\OrderBookMode;
use App\Services\Nobitex\MarketDataManager;
use App\Services\Nobitex\NobitexHttpClient;
use App\Services\Nobitex\NobitexWebSocketClient;
use App\Services\Nobitex\OrderBookMonitor;
use App\Services\Nobitex\UserPairService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Swoole\Coroutine;
use Throwable;

use function Swoole\Coroutine\go;
use function Swoole\Coroutine\run;

#[Signature('nobitex:orderbook')]
#[Description('Listen to multiple Nobitex order books')]
class NobitexOrderBook extends Command
{
    public function handle(
        NobitexWebSocketClient $client,
        OrderBookMonitor $monitor,
        NobitexHttpClient $httpClient,
        MarketDataManager $marketDataManager,
        UserPairService $userPairService,
    ): int {
        $symbols = $marketDataManager->symbols();

        if (empty($symbols)) {
            $this->error('No markets configured.');

            return self::FAILURE;
        }

        $mode = OrderBookMode::from(
            config('nobitex.orderbook_mode', 'snapshot')
        );

        $channels = $this->prepareMarkets(
            $mode,
            $symbols,
            $httpClient,
            $marketDataManager
        );

        $loadSelectedSymbols = $this->selectedSymbolsLoader(
            $userPairService,
            $httpClient,
            $marketDataManager,
            $mode,
        );

                $refreshSeconds = (int) config(
            'nobitex.markets.subscription_refresh_seconds',
            30
        );

        Coroutine::set(['hook_flags' => 0]);
        run(function () use ($client, $monitor, $channels, $loadSelectedSymbols, $refreshSeconds) {
            go(function () use ($client, $channels, $loadSelectedSymbols) {
                $client->run($channels, $loadSelectedSymbols);
            });

            go(function () use ($monitor) {
                while (true) {
                    Coroutine::sleep(5);
                    $monitor->printState();
                }
            });

            if ($refreshSeconds > 0) {
                go(function () use ($client, $loadSelectedSymbols, $refreshSeconds) {
                    while (true) {
                        Coroutine::sleep($refreshSeconds);

                        try {
                            $client->syncSubscriptions($loadSelectedSymbols());
                        } catch (Throwable $e) {
                            Log::error('Failed to synchronize market subscriptions', [
                                'message' => $e->getMessage(),
                            ]);
                        }
                    }
                });
            }
        });

        return self::SUCCESS;
    }

    /**
     * Build the loader used to (re)read the selected and enabled markets.
     *
     * With a configured user, the loader reads that user's enabled pair
     * selection; otherwise it falls back to the markets already
     * registered in the market data manager. In delta mode, markets that
     * appear later are initialized from the REST order book before they
     * are returned; markets without an initial order book are skipped
     * (and retried on the next load) instead of aborting the bot.
     *
     * @return callable(): array<int, string>
     */
    protected function selectedSymbolsLoader(
        UserPairService $userPairService,
        NobitexHttpClient $httpClient,
        MarketDataManager $marketDataManager,
        OrderBookMode $mode,
    ): callable {
        $userId = config('nobitex.markets.user_id');
        $userId = ($userId === null || $userId === '') ? null : (int) $userId;

        return function () use (
            $userId,
            $userPairService,
            $httpClient,
            $marketDataManager,
            $mode,
        ): array {
            try {
                $symbols = $userId !== null
                    ? $userPairService->getSelectedSymbols($userId)
                    : $marketDataManager->symbols();
            } catch (Throwable $e) {
                Log::error('Failed to load selected markets', [
                    'message' => $e->getMessage(),
                ]);

                return $marketDataManager->symbols();
            }

            if ($mode === OrderBookMode::DELTA) {
                $candidates = array_values(array_diff(
                    $symbols,
                    $marketDataManager->symbols()
                ));

                if ($candidates !== []) {
                    try {
                        $orderBooks = $httpClient->getOrderBook('all');
                    } catch (Throwable $e) {
                        Log::error('Failed to load initial order books for newly selected markets', [
                            'message' => $e->getMessage(),
                            'symbols' => $candidates,
                        ]);

                        $orderBooks = [];
                    }

                    foreach ($candidates as $symbol) {
                        if (! isset($orderBooks[$symbol]) || ! is_array($orderBooks[$symbol])) {
                            Log::warning('Initial order book not found for newly selected market', [
                                'symbol' => $symbol,
                            ]);

                            continue;
                        }

                        $marketDataManager->registerMarket($symbol);
                        $marketDataManager->initialize($symbol, $orderBooks[$symbol]);
                    }

                    $symbols = array_values(array_intersect(
                        $symbols,
                        $marketDataManager->symbols()
                    ));
                }
            }

            return $symbols;
        };
    }

    protected function prepareMarkets(
        OrderBookMode $mode,
        array $symbols,
        NobitexHttpClient $httpClient,
        MarketDataManager $marketDataManager,
    ): array {
        $orderBooks = [];

        if ($mode === OrderBookMode::DELTA) {
            $orderBooks = $httpClient->getOrderBook('all');
        }

        $channels = [];

        foreach ($symbols as $symbol) {
            if ($mode === OrderBookMode::DELTA) {
                if (! isset($orderBooks[$symbol])) {
                    throw new \RuntimeException(
                        "Initial order book not found: {$symbol}"
                    );
                }

                $marketDataManager->initialize(
                    $symbol,
                    $orderBooks[$symbol]
                );
            }

            $channels[] = "public:orderbook-{$symbol}";
        }

        return $channels;
    }
}
