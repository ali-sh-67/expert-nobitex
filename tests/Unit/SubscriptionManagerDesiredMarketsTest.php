<?php

namespace Tests\Unit;

use App\Services\Nobitex\SubscriptionManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class SubscriptionManagerDesiredMarketsTest extends TestCase
{
    private SubscriptionManager $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = new SubscriptionManager;
    }

    public function test_it_normalizes_and_deduplicates_desired_symbols(): void
    {
        $result = $this->manager->setDesiredSymbols([
            ' btc-rls ',
            'BTC-RLS',
            'ethirt',
            '',
            'bad symbol!',
            123,
        ]);

        $this->assertSame(['BTC-RLS', 'ETHIRT'], $result['desired']);
        $this->assertSame(['BTC-RLS', 'ETHIRT'], $this->manager->desiredSymbols());
        $this->assertSame(
            ['public:orderbook-BTC-RLS', 'public:orderbook-ETHIRT'],
            $this->manager->desiredChannels()
        );
        $this->assertSame(['', 'bad symbol!', 123], $result['invalid']);
    }

    public function test_it_subscribes_multiple_markets_and_prevents_duplicates(): void
    {
        $calls = [];

        $subscribe = function (string $channel) use (&$calls): void {
            $calls[] = $channel;
        };

        $first = $this->manager->reconcileDesiredSymbols(
            ['BTCIRT', 'ETHIRT'],
            $subscribe,
        );

        $second = $this->manager->reconcileDesiredSymbols(
            ['ETHIRT', 'BTCIRT'],
            $subscribe,
        );

        $this->assertSame(
            ['public:orderbook-BTCIRT', 'public:orderbook-ETHIRT'],
            $calls
        );
        $this->assertSame(
            ['public:orderbook-BTCIRT', 'public:orderbook-ETHIRT'],
            $first['subscribed']
        );
        $this->assertSame([], $second['subscribed']);
        $this->assertSame(
            ['public:orderbook-BTCIRT', 'public:orderbook-ETHIRT'],
            $second['already_subscribed']
        );
        $this->assertTrue(
            $this->manager->isSubscribed('public:orderbook-BTCIRT')
        );
        $this->assertTrue(
            $this->manager->isSubscribed('public:orderbook-ETHIRT')
        );
    }

    public function test_it_isolates_subscription_failures_per_market(): void
    {
        $failEth = true;

        $subscribe = function (string $channel) use (&$failEth): void {
            if ($failEth && $channel === 'public:orderbook-ETHIRT') {
                throw new RuntimeException('Send failed for public:orderbook-ETHIRT');
            }
        };

        $report = $this->manager->reconcileDesiredSymbols(
            ['BTCIRT', 'ETHIRT'],
            $subscribe,
        );

        $this->assertSame(['public:orderbook-BTCIRT'], $report['subscribed']);
        $this->assertSame(
            ['public:orderbook-ETHIRT' => 'Send failed for public:orderbook-ETHIRT'],
            $report['failed']
        );
        $this->assertSame(
            ['BTCIRT', 'ETHIRT'],
            $this->manager->desiredSymbols()
        );
        $this->assertSame(
            SubscriptionManager::STATUS_FAILED,
            $this->manager->subscriptionState('public:orderbook-ETHIRT')['status']
        );

        $failEth = false;

        $retry = $this->manager->reconcileDesiredSymbols(
            ['BTCIRT', 'ETHIRT'],
            $subscribe,
        );

        $this->assertSame(['public:orderbook-ETHIRT'], $retry['subscribed']);
        $this->assertSame(
            ['public:orderbook-BTCIRT'],
            $retry['already_subscribed']
        );
    }

    public function test_it_removes_obsolete_subscriptions(): void
    {
        $unsubscribed = [];

        $subscribe = function (string $channel): void {};

        $this->manager->reconcileDesiredSymbols(
            ['BTCIRT', 'ETHIRT'],
            $subscribe,
        );

        $this->manager->register(
            'public:orderbook-ETHIRT',
            'epoch-eth',
            900,
            true,
            true,
        );

        $report = $this->manager->reconcileDesiredSymbols(
            ['BTCIRT'],
            $subscribe,
            function (string $channel) use (&$unsubscribed): void {
                $unsubscribed[] = $channel;
            },
        );

        $this->assertSame(['public:orderbook-ETHIRT'], $unsubscribed);
        $this->assertSame(['ETHIRT'], $report['removed']);
        $this->assertSame(['BTCIRT'], $this->manager->desiredSymbols());
        $this->assertNull(
            $this->manager->subscriptionState('public:orderbook-ETHIRT')
        );
        $this->assertNull($this->manager->get('public:orderbook-ETHIRT'));
        $this->assertNull(
            $this->manager->getRecoveryPosition('public:orderbook-ETHIRT')
        );
    }

    public function test_it_forgets_removed_markets_even_when_unsubscribe_fails(): void
    {
        $subscribe = function (string $channel): void {};

        $this->manager->reconcileDesiredSymbols(['BTCIRT', 'ETHIRT'], $subscribe);

        $report = $this->manager->reconcileDesiredSymbols(
            ['BTCIRT'],
            $subscribe,
            function (string $channel): void {
                throw new RuntimeException('Unsubscribe failed');
            },
        );

        $this->assertSame(
            ['public:orderbook-ETHIRT' => 'Unsubscribe failed'],
            $report['unsubscribe_failed']
        );
        $this->assertSame(['ETHIRT'], $report['removed']);
        $this->assertSame(['BTCIRT'], $this->manager->desiredSymbols());
        $this->assertNull(
            $this->manager->subscriptionState('public:orderbook-ETHIRT')
        );
    }

    public function test_it_restores_desired_subscriptions_after_disconnection(): void
    {
        $calls = [];

        $subscribe = function (string $channel) use (&$calls): void {
            $calls[] = $channel;
        };

        $this->manager->reconcileDesiredSymbols(['BTCIRT', 'ETHIRT'], $subscribe);

        $this->manager->markAllDisconnected();

        $this->assertFalse(
            $this->manager->isSubscribed('public:orderbook-BTCIRT')
        );
        $this->assertSame(
            SubscriptionManager::STATUS_DISCONNECTED,
            $this->manager->subscriptionState('public:orderbook-BTCIRT')['status']
        );

        $calls = [];

        $report = $this->manager->restoreDesiredSubscriptions($subscribe);

        $this->assertSame(
            ['public:orderbook-BTCIRT', 'public:orderbook-ETHIRT'],
            $calls
        );
        $this->assertSame(
            ['public:orderbook-BTCIRT', 'public:orderbook-ETHIRT'],
            $report['subscribed']
        );
        $this->assertTrue(
            $this->manager->isSubscribed('public:orderbook-ETHIRT')
        );
    }

    public function test_it_isolates_failures_while_restoring_after_reconnection(): void
    {
        $this->manager->setDesiredSymbols(['BTCIRT', 'ETHIRT']);

        $report = $this->manager->restoreDesiredSubscriptions(
            function (string $channel): void {
                if ($channel === 'public:orderbook-BTCIRT') {
                    throw new RuntimeException('Connection reset');
                }
            },
        );

        $this->assertSame(['public:orderbook-ETHIRT'], $report['subscribed']);
        $this->assertSame(
            ['public:orderbook-BTCIRT' => 'Connection reset'],
            $report['failed']
        );
        $this->assertSame(
            ['BTCIRT', 'ETHIRT'],
            $this->manager->desiredSymbols()
        );
    }
}
