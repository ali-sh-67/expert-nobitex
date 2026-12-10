<?php

namespace Tests\Unit;

use App\Services\Nobitex\MarketDataManager;
use App\Services\Nobitex\MarketDataMessageRouter;
use App\Services\Nobitex\NobitexWebSocketClient;
use App\Services\Nobitex\SubscriptionManager;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

class SubscriptionManagementTest extends TestCase
{
    private MarketDataManager $marketDataManager;

    private SubscriptionManager $subscriptionManager;

    private FakeSubscriptionWebSocketClient $client;

    protected function setUp(): void
    {
        parent::setUp();

        config(['nobitex.orderbook_mode' => 'snapshot']);

        $this->marketDataManager = new MarketDataManager;
        $this->subscriptionManager = new SubscriptionManager;

        $this->client = new FakeSubscriptionWebSocketClient(
            $this->marketDataManager,
            new MarketDataMessageRouter($this->marketDataManager),
            $this->subscriptionManager,
        );
    }

    #[Test]
    public function it_subscribes_all_selected_markets_once_with_normalization(): void
    {
        $report = $this->client->syncSubscriptions([
            'btcirt',
            'BTCIRT',
            ' ethirt ',
        ]);

        $this->assertSame(
            ['public:orderbook-BTCIRT', 'public:orderbook-ETHIRT'],
            $report['subscribed']
        );
        $this->assertSame(['BTCIRT', 'ETHIRT'], $report['registered']);
        $this->assertSame(['BTCIRT', 'ETHIRT'], $this->marketDataManager->symbols());
        $this->assertSame(
            ['BTCIRT', 'ETHIRT'],
            $this->subscriptionManager->desiredSymbols()
        );
        $this->assertSame([
            ['id' => 2, 'subscribe' => ['channel' => 'public:orderbook-BTCIRT']],
            ['id' => 3, 'subscribe' => ['channel' => 'public:orderbook-ETHIRT']],
        ], $this->client->sentPayloads);
    }

    #[Test]
    public function it_prevents_duplicate_subscriptions_on_repeated_sync(): void
    {
        $this->client->syncSubscriptions(['BTCIRT', 'ETHIRT']);
        $report = $this->client->syncSubscriptions(['BTCIRT', 'ETHIRT']);

        $this->assertCount(2, $this->client->sentPayloads);
        $this->assertSame([], $report['subscribed']);
        $this->assertSame(
            ['public:orderbook-BTCIRT', 'public:orderbook-ETHIRT'],
            $report['already_subscribed']
        );
    }

    #[Test]
    public function it_prevents_duplicate_direct_subscribe_calls(): void
    {
        $this->marketDataManager->registerMarket('BTCIRT');

        $this->client->subscribe('public:orderbook-BTCIRT');
        $this->client->subscribe('public:orderbook-BTCIRT');

        $this->assertCount(1, $this->client->sentPayloads);
        $this->assertSame(
            SubscriptionManager::STATUS_PENDING,
            $this->subscriptionManager
                ->subscriptionState('public:orderbook-BTCIRT')['status']
        );
    }

    #[Test]
    public function it_skips_invalid_symbols_without_aborting(): void
    {
        $report = $this->client->syncSubscriptions([
            'BTCIRT',
            'bad symbol!',
            '',
        ]);

        $this->assertSame(['bad symbol!', ''], $report['invalid']);
        $this->assertSame(['BTCIRT'], $this->marketDataManager->symbols());
        $this->assertSame(
            ['public:orderbook-BTCIRT'],
            $report['subscribed']
        );
    }

    #[Test]
    public function it_unsubscribes_and_unregisters_markets_no_longer_selected(): void
    {
        $this->client->syncSubscriptions(['BTCIRT', 'ETHIRT']);

        $report = $this->client->syncSubscriptions(['BTCIRT']);

        $this->assertSame(['ETHIRT'], $report['removed']);
        $this->assertSame(['ETHIRT'], $report['unregistered']);
        $this->assertSame(['BTCIRT'], $this->marketDataManager->symbols());
        $this->assertSame(
            ['BTCIRT'],
            $this->subscriptionManager->desiredSymbols()
        );
        $this->assertNull(
            $this->subscriptionManager->subscriptionState('public:orderbook-ETHIRT')
        );
        $this->assertSame(
            ['id' => 4, 'unsubscribe' => ['channel' => 'public:orderbook-ETHIRT']],
            $this->client->sentPayloads[2]
        );
    }

    #[Test]
    public function it_restores_subscriptions_after_reconnection(): void
    {
        $this->client->syncSubscriptions(['BTCIRT', 'ETHIRT']);

        // Simulate the WebSocket connection being lost.
        $this->subscriptionManager->markAllDisconnected();

        $report = $this->client->restoreSubscriptions();

        $this->assertSame(
            ['public:orderbook-BTCIRT', 'public:orderbook-ETHIRT'],
            $report['subscribed']
        );
        $this->assertCount(4, $this->client->sentPayloads);
        $this->assertTrue(
            $this->subscriptionManager->isSubscribed('public:orderbook-BTCIRT')
        );
        $this->assertTrue(
            $this->subscriptionManager->isSubscribed('public:orderbook-ETHIRT')
        );
    }

    #[Test]
    public function it_restores_only_currently_selected_markets_on_reconnection(): void
    {
        $this->client->syncSubscriptions(['BTCIRT', 'ETHIRT']);

        $this->subscriptionManager->markAllDisconnected();

        // The user deselected BTCIRT while the connection was down; the
        // run loop resolves the fresh selection before reconnecting.
        $channels = $this->client->prepare(['ETHIRT']);
        $report = $this->client->restoreSubscriptions();

        $this->assertSame(['public:orderbook-ETHIRT'], $channels);
        $this->assertSame(
            ['public:orderbook-ETHIRT'],
            $report['subscribed']
        );
        $this->assertSame(['ETHIRT'], $this->marketDataManager->symbols());
        $this->assertCount(3, $this->client->sentPayloads);
    }

    #[Test]
    public function it_isolates_a_subscription_failure_from_other_markets(): void
    {
        $this->client->failChannels = ['public:orderbook-ETHIRT'];

        $report = $this->client->syncSubscriptions(['BTCIRT', 'ETHIRT']);

        $this->assertSame(['public:orderbook-BTCIRT'], $report['subscribed']);
        $this->assertArrayHasKey('public:orderbook-ETHIRT', $report['failed']);
        $this->assertSame(
            SubscriptionManager::STATUS_FAILED,
            $this->subscriptionManager
                ->subscriptionState('public:orderbook-ETHIRT')['status']
        );
        $this->assertSame(
            ['BTCIRT', 'ETHIRT'],
            $this->marketDataManager->symbols()
        );

        $this->client->failChannels = [];

        $retry = $this->client->syncSubscriptions(['BTCIRT', 'ETHIRT']);

        $this->assertSame(['public:orderbook-ETHIRT'], $retry['subscribed']);
        $this->assertSame(
            ['public:orderbook-BTCIRT'],
            $retry['already_subscribed']
        );
    }

    #[Test]
    public function it_marks_a_failed_direct_subscribe_and_rethrows(): void
    {
        $this->marketDataManager->registerMarket('BTCIRT');
        $this->client->failChannels = ['public:orderbook-BTCIRT'];

        try {
            $this->client->subscribe('public:orderbook-BTCIRT');
            $this->fail('Expected the subscription failure to be rethrown.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Send failed', $e->getMessage());
        }

        $this->assertSame(
            SubscriptionManager::STATUS_FAILED,
            $this->subscriptionManager
                ->subscriptionState('public:orderbook-BTCIRT')['status']
        );
        $this->assertSame([], $this->client->sentPayloads);
    }

    #[Test]
    public function it_handles_a_server_subscribe_error_without_disconnecting_others(): void
    {
        $this->client->syncSubscriptions(['BTCIRT', 'ETHIRT']);

        // id 2 is the BTCIRT subscribe request; the server rejects it.
        $this->invokeSubscribeReply(2, [
            'error' => ['code' => 403, 'message' => 'Forbidden'],
        ]);

        $state = $this->subscriptionManager
            ->subscriptionState('public:orderbook-BTCIRT');

        $this->assertSame(SubscriptionManager::STATUS_FAILED, $state['status']);
        $this->assertStringContainsString(
            'Subscribe failed for public:orderbook-BTCIRT',
            (string) $state['error']
        );
        $this->assertTrue(
            $this->subscriptionManager->isSubscribed('public:orderbook-ETHIRT')
        );
    }

    #[Test]
    public function it_feeds_subscribe_reply_publications_through_the_router(): void
    {
        $this->client->syncSubscriptions(['BTCIRT']);

        $this->invokeSubscribeReply(2, [
            'subscribe' => [
                'publications' => [
                    [
                        'data' => [
                            'bids' => [['100', '2'], ['99', '3']],
                            'asks' => [['101', '4'], ['102', '5']],
                            'lastTradePrice' => '100.5',
                            'lastUpdate' => 1000,
                        ],
                    ],
                ],
            ],
        ]);

        $handler = $this->marketDataManager->getHandler('BTCIRT');

        $this->assertTrue($handler->isValid());
        $this->assertSame('100', $handler->getBestBidPrice());
        $this->assertSame('101', $handler->getBestAskPrice());
        $this->assertTrue(
            $this->subscriptionManager->isSubscribed('public:orderbook-BTCIRT')
        );
    }

    #[Test]
    public function run_rejects_an_empty_market_selection_without_reconnect_loop(): void
    {
        $this->marketDataManager->registerMarket('BTCIRT');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No valid market channels provided.');

        $this->client->run(
            ['public:orderbook-BTCIRT'],
            fn (): array => ['not a symbol!'],
        );
    }

    private function invokeSubscribeReply(int $requestId, array $response): void
    {
        $method = new ReflectionMethod(
            NobitexWebSocketClient::class,
            'handleSubscribeReply'
        );

        $method->invoke($this->client, $requestId, $response);
    }
}

class FakeSubscriptionWebSocketClient extends NobitexWebSocketClient
{
    /** @var array<int, array<string, mixed>> */
    public array $sentPayloads = [];

    /** @var array<int, string> */
    public array $failChannels = [];

    protected function send(array $payload): void
    {
        $channel = $payload['subscribe']['channel']
            ?? $payload['unsubscribe']['channel']
            ?? null;

        if ($channel !== null && in_array($channel, $this->failChannels, true)) {
            throw new RuntimeException("Send failed for {$channel}");
        }

        $this->sentPayloads[] = $payload;
    }

    /**
     * @param  array<int, mixed>  $symbols
     * @return array<int, string>
     */
    public function prepare(array $symbols): array
    {
        return $this->prepareDesiredMarkets($symbols);
    }
}
