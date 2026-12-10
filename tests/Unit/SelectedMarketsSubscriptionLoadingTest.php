<?php

namespace Tests\Unit;

use App\Console\Commands\NobitexOrderBook;
use App\Enums\OrderBookMode;
use App\Models\Pairs;
use App\Models\User;
use App\Services\Nobitex\MarketDataManager;
use App\Services\Nobitex\MarketDataMessageRouter;
use App\Services\Nobitex\NobitexHttpClient;
use App\Services\Nobitex\NobitexWebSocketClient;
use App\Services\Nobitex\SubscriptionManager;
use App\Services\Nobitex\UserPairService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SelectedMarketsSubscriptionLoadingTest extends TestCase
{
    use RefreshDatabase;

    private UserPairService $service;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(UserPairService::class);
        $this->user = User::factory()->create([
            'national_code' => '0012345678',
        ]);

        foreach (['BTCIRT', 'ETHIRT', 'USDTIRT'] as $symbol) {
            Pairs::query()->create([
                'symbol' => $symbol,
                'is_closed' => false,
                'is_active' => true,
            ]);
        }

        $this->service->replace(
            $this->user->id,
            ['BTCIRT', 'ETHIRT', 'USDTIRT']
        );
        $this->service->setEnabled($this->user->id, ['USDTIRT'], false);
    }

    #[Test]
    public function it_loads_only_selected_and_enabled_markets_for_the_user(): void
    {
        $this->assertSame(
            ['BTCIRT', 'ETHIRT'],
            $this->service->getSelectedSymbols($this->user->id)
        );
        $this->assertSame(
            ['BTCIRT', 'ETHIRT', 'USDTIRT'],
            $this->service->getSelectedSymbols($this->user->id, false)
        );
    }

    #[Test]
    public function the_command_loader_subscribes_only_enabled_markets(): void
    {
        config(['nobitex.markets.user_id' => $this->user->id]);

        $manager = new MarketDataManager;
        // USDTIRT was previously registered before being disabled.
        $manager->registerMarkets(['BTCIRT', 'ETHIRT', 'USDTIRT']);

        $loader = $this->makeCommand()->loader(
            $this->service,
            $this->createMock(NobitexHttpClient::class),
            $manager,
            OrderBookMode::SNAPSHOT,
        );

        $this->assertSame(['BTCIRT', 'ETHIRT'], $loader());

        $subscriptionManager = new SubscriptionManager;
        $client = new class($manager, new MarketDataMessageRouter($manager), $subscriptionManager) extends NobitexWebSocketClient
        {
            /** @var array<int, array<string, mixed>> */
            public array $sentPayloads = [];

            protected function send(array $payload): void
            {
                $this->sentPayloads[] = $payload;
            }
        };

        $report = $client->syncSubscriptions($loader());

        $this->assertSame(
            ['public:orderbook-BTCIRT', 'public:orderbook-ETHIRT'],
            $report['subscribed']
        );
        $this->assertSame(['BTCIRT', 'ETHIRT'], $manager->symbols());
        $this->assertSame(
            ['BTCIRT', 'ETHIRT'],
            $subscriptionManager->desiredSymbols()
        );
        $this->assertCount(2, $client->sentPayloads);
    }

    #[Test]
    public function the_command_loader_falls_back_to_registered_markets(): void
    {
        config(['nobitex.markets.user_id' => null]);

        $manager = new MarketDataManager;
        $manager->registerMarkets(['BTCIRT']);

        $loader = $this->makeCommand()->loader(
            $this->service,
            $this->createMock(NobitexHttpClient::class),
            $manager,
            OrderBookMode::SNAPSHOT,
        );

        $this->assertSame(['BTCIRT'], $loader());
    }

    #[Test]
    public function the_command_loader_initializes_newly_selected_markets_in_delta_mode(): void
    {
        config(['nobitex.markets.user_id' => $this->user->id]);

        $manager = new MarketDataManager;
        $manager->registerMarkets(['BTCIRT']);

        $httpClient = $this->createMock(NobitexHttpClient::class);
        $httpClient->expects($this->once())
            ->method('getOrderBook')
            ->with('all')
            ->willReturn([
                'BTCIRT' => [
                    'bids' => [['100', '2']],
                    'asks' => [['101', '3']],
                    'lastUpdate' => 1000,
                ],
                'ETHIRT' => [
                    'bids' => [['200', '2']],
                    'asks' => [['201', '3']],
                    'lastUpdate' => 1000,
                ],
            ]);

        $loader = $this->makeCommand()->loader(
            $this->service,
            $httpClient,
            $manager,
            OrderBookMode::DELTA,
        );

        $this->assertSame(['BTCIRT', 'ETHIRT'], $loader());
        $this->assertSame(['BTCIRT', 'ETHIRT'], $manager->symbols());
        $this->assertTrue($manager->getHandler('ETHIRT')->isValid());
        $this->assertSame('200', $manager->getHandler('ETHIRT')->getBestBidPrice());
    }

    #[Test]
    public function the_command_loader_skips_new_delta_markets_without_an_initial_order_book(): void
    {
        config(['nobitex.markets.user_id' => $this->user->id]);

        $manager = new MarketDataManager;
        $manager->registerMarkets(['BTCIRT']);

        $httpClient = $this->createMock(NobitexHttpClient::class);
        $httpClient->expects($this->once())
            ->method('getOrderBook')
            ->with('all')
            ->willReturn([
                'BTCIRT' => [
                    'bids' => [['100', '2']],
                    'asks' => [['101', '3']],
                    'lastUpdate' => 1000,
                ],
            ]);

        $loader = $this->makeCommand()->loader(
            $this->service,
            $httpClient,
            $manager,
            OrderBookMode::DELTA,
        );

        $this->assertSame(['BTCIRT'], $loader());
        $this->assertSame(['BTCIRT'], $manager->symbols());
        $this->assertNull($manager->getHandler('ETHIRT'));
    }

    private function makeCommand(): NobitexOrderBook
    {
        return new class extends NobitexOrderBook
        {
            /**
             * @return callable(): array<int, string>
             */
            public function loader(
                UserPairService $userPairService,
                NobitexHttpClient $httpClient,
                MarketDataManager $marketDataManager,
                OrderBookMode $mode,
            ): callable {
                return $this->selectedSymbolsLoader(
                    $userPairService,
                    $httpClient,
                    $marketDataManager,
                    $mode,
                );
            }
        };
    }
}
