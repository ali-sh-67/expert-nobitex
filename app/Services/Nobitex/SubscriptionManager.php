<?php

namespace App\Services\Nobitex;

use App\Support\MarketSymbol;
use Throwable;

class SubscriptionManager
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_SUBSCRIBED = 'subscribed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_DISCONNECTED = 'disconnected';

    /**
     * وضعیت مستقل هر کانال
     */
    private array $subscriptions = [];

    /**
     * Symbols that should be subscribed on the current connection.
     *
     * This is the desired market set (selected and enabled pairs). It is
     * kept separately from the Centrifugo recovery positions above so the
     * snapshot mode, which has no epoch/offset state, can still track and
     * restore subscriptions per market.
     *
     * @var array<string, true>
     */
    private array $desiredSymbolSet = [];

    /**
     * Last known subscription state per channel.
     *
     * @var array<string, array{symbol: string|null, channel: string, status: string, error: string|null}>
     */
    private array $subscriptionStates = [];

    /**
     * ثبت اولیه Subscription
     */
    public function register(
        string $channel,
        ?string $epoch,
        int $offset,
        bool $recoverable,
        bool $positioned,
        bool $recovered = false
    ): void {
        $this->subscriptions[$channel] = [
            'channel' => $channel,
            'epoch' => $epoch,
            'offset' => $offset,
            'recoverable' => $recoverable,
            'positioned' => $positioned,
            'recovered' => $recovered,
        ];
    }

    /**
     * به‌روزرسانی اطلاعات دریافتی از پاسخ Subscribe
     */
    public function updateSubscription(
        string $channel,
        ?string $epoch,
        int $offset,
        bool $recoverable,
        bool $positioned,
        bool $wasRecovering,
        bool $recovered
    ): bool {
        $previous = $this->get($channel);

        // اولین Subscribe
        // Subscribe بدون درخواست Recovery
        if (! $wasRecovering) {
            // اگر موقعیت قبلی نامعتبر شده، تا زمان همگام‌سازی
            // مجدد نباید آن را معتبر اعلام کنیم.
            $keepUnpositioned = $previous !== null
                && ! $previous['positioned'];

            $this->subscriptions[$channel] = [
                'channel' => $channel,
                'epoch' => $epoch,
                'offset' => $offset,
                'recoverable' => $recoverable,
                'positioned' => $keepUnpositioned ? false : $positioned,
                'recovered' => false,
            ];

            return false;
        }

        // Recovery موفق با همان Epoch
        if (
            $recovered &&
            $previous !== null &&
            $epoch !== null &&
            $previous['epoch'] === $epoch &&
            $recoverable &&
            $positioned
        ) {
            $this->subscriptions[$channel] = [
                'channel' => $channel,
                'epoch' => $epoch,
                'offset' => $previous['offset'],
                'recoverable' => $recoverable,
                'positioned' => true,
                'recovered' => true,
            ];

            return true;
        }

        // Recovery ناموفق؛ موقعیت جدید هنوز قابل استفاده نیست.
        $this->subscriptions[$channel] = [
            'channel' => $channel,
            'epoch' => $epoch,
            'offset' => $offset,
            'recoverable' => $recoverable,
            'positioned' => false,
            'recovered' => false,
        ];

        return false;
    }

    /**
     * دریافت وضعیت یک کانال
     */
    public function get(string $channel): ?array
    {
        return $this->subscriptions[$channel] ?? null;
    }

    /**
     * دریافت موقعیت موردنیاز برای Recovery
     */
    public function getRecoveryPosition(string $channel): ?array
    {
        $subscription = $this->get($channel);

        if (
            ! $subscription ||
            ! $subscription['recoverable'] ||
            ! $subscription['positioned'] ||
            ! $subscription['epoch']
        ) {
            return null;
        }

        return [
            'epoch' => $subscription['epoch'],
            'offset' => $subscription['offset'],
        ];
    }

    /**
     * به‌روزرسانی Offset پس از پردازش پیام معتبر
     */
    public function updateOffset(string $channel, int $offset): bool
    {
        if (! isset($this->subscriptions[$channel])) {
            return false;
        }

        if ($offset <= $this->subscriptions[$channel]['offset']) {
            return false;
        }

        $this->subscriptions[$channel]['offset'] = $offset;

        return true;
    }

    /**
     * نامعتبر کردن موقعیت Recovery
     */
    public function invalidate(string $channel): void
    {
        if (! isset($this->subscriptions[$channel])) {
            return;
        }

        $this->subscriptions[$channel]['epoch'] = null;
        $this->subscriptions[$channel]['offset'] = 0;
        $this->subscriptions[$channel]['positioned'] = false;
        $this->subscriptions[$channel]['recovered'] = false;
    }

    /**
     * دریافت وضعیت تمام کانال‌ها
     */
    public function all(): array
    {
        return $this->subscriptions;
    }

    /**
     * Replace the desired market set without contacting the server.
     *
     * Symbols are normalized with MarketSymbol, invalid entries are
     * reported and skipped, and duplicates are removed. Markets that are
     * no longer desired lose their subscription state and recovery
     * position, so they are not restored after a reconnection.
     *
     * @param  array<int, mixed>  $symbols
     * @return array{desired: array<int, string>, desired_channels: array<int, string>, added: array<int, string>, removed: array<int, string>, invalid: array<int, mixed>}
     */
    public function setDesiredSymbols(array $symbols): array
    {
        $invalid = [];
        $normalized = $this->normalizeSymbols($symbols, $invalid);

        $previous = $this->desiredSymbols();
        $removed = array_values(array_diff($previous, $normalized));

        foreach ($removed as $symbol) {
            $this->forgetChannel($this->channelForSymbol($symbol));
        }

        $this->desiredSymbolSet = array_fill_keys($normalized, true);

        return [
            'desired' => $normalized,
            'desired_channels' => $this->desiredChannels(),
            'added' => array_values(array_diff($normalized, $previous)),
            'removed' => $removed,
            'invalid' => $invalid,
        ];
    }

    /**
     * Reconcile the desired market set with the live connection.
     *
     * Channels that are no longer desired are unsubscribed (when an
     * unsubscribe callback is given and the channel was active) and then
     * forgotten locally. New, failed or disconnected channels are
     * subscribed; channels that are already subscribed are not sent to
     * the server again. A failure for one market never aborts the others.
     *
     * @param  array<int, mixed>  $symbols
     * @param  callable(string): void  $subscribe
     * @param  null|callable(string): void  $unsubscribe
     * @return array{desired: array<int, string>, desired_channels: array<int, string>, added: array<int, string>, removed: array<int, string>, subscribed: array<int, string>, already_subscribed: array<int, string>, failed: array<string, string>, unsubscribe_failed: array<string, string>, invalid: array<int, mixed>}
     */
    public function reconcileDesiredSymbols(
        array $symbols,
        callable $subscribe,
        ?callable $unsubscribe = null,
    ): array {
        $invalid = [];
        $normalized = $this->normalizeSymbols($symbols, $invalid);

        $previous = $this->desiredSymbols();
        $removed = array_values(array_diff($previous, $normalized));

        $report = [
            'desired' => $normalized,
            'desired_channels' => [],
            'added' => array_values(array_diff($normalized, $previous)),
            'removed' => $removed,
            'subscribed' => [],
            'already_subscribed' => [],
            'failed' => [],
            'unsubscribe_failed' => [],
            'invalid' => $invalid,
        ];

        foreach ($removed as $symbol) {
            $channel = $this->channelForSymbol($symbol);
            $status = $this->subscriptionStates[$channel]['status'] ?? null;

            if (
                $unsubscribe !== null
                && in_array($status, [self::STATUS_SUBSCRIBED, self::STATUS_PENDING], true)
            ) {
                try {
                    $unsubscribe($channel);
                } catch (Throwable $e) {
                    $report['unsubscribe_failed'][$channel] = $e->getMessage();
                }
            }

            $this->forgetChannel($channel);
        }

        $this->desiredSymbolSet = array_fill_keys($normalized, true);

        foreach ($normalized as $symbol) {
            $channel = $this->channelForSymbol($symbol);
            $status = $this->subscriptionStates[$channel]['status'] ?? null;

            if (in_array($status, [self::STATUS_SUBSCRIBED, self::STATUS_PENDING], true)) {
                $report['already_subscribed'][] = $channel;

                continue;
            }

            try {
                $subscribe($channel);
            } catch (Throwable $e) {
                $this->markFailed($channel, $e->getMessage());
                $report['failed'][$channel] = $e->getMessage();

                continue;
            }

            $this->markSubscribed($channel);
            $report['subscribed'][] = $channel;
        }

        $report['desired_channels'] = $this->desiredChannels();

        return $report;
    }

    /**
     * Re-subscribe every desired channel, normally after a reconnection.
     *
     * Each market is attempted independently: a failure is recorded in
     * the returned report and in the per-channel state, and does not stop
     * the remaining markets from being subscribed. When no desired set
     * was configured, channels with a known recovery position are used as
     * a fallback so the existing delta workflow keeps working.
     *
     * @param  callable(string): void  $subscribe
     * @return array{desired: array<int, string>, desired_channels: array<int, string>, subscribed: array<int, string>, failed: array<string, string>}
     */
    public function restoreDesiredSubscriptions(callable $subscribe): array
    {
        $channels = $this->desiredChannels();

        if ($channels === []) {
            $channels = array_keys($this->subscriptions);
        }

        $report = [
            'desired' => $this->desiredSymbols(),
            'desired_channels' => $channels,
            'subscribed' => [],
            'failed' => [],
        ];

        foreach ($channels as $channel) {
            try {
                $subscribe($channel);
            } catch (Throwable $e) {
                $this->markFailed($channel, $e->getMessage());
                $report['failed'][$channel] = $e->getMessage();

                continue;
            }

            $this->markSubscribed($channel);
            $report['subscribed'][] = $channel;
        }

        $report['desired'] = $this->desiredSymbols();
        $report['desired_channels'] = $this->desiredChannels();

        return $report;
    }

    /**
     * Forget a channel completely: desired set, state and recovery position.
     */
    public function forgetChannel(string $channel): void
    {
        unset($this->subscriptions[$channel], $this->subscriptionStates[$channel]);

        $symbol = $this->symbolFromChannel($channel);

        if ($symbol !== null) {
            unset($this->desiredSymbolSet[$symbol]);
        }
    }

    public function markPending(string $channel): void
    {
        $this->setSubscriptionState($channel, self::STATUS_PENDING, null);
    }

    public function markSubscribed(string $channel): void
    {
        $this->setSubscriptionState($channel, self::STATUS_SUBSCRIBED, null);
    }

    public function markFailed(string $channel, ?string $error = null): void
    {
        $this->setSubscriptionState($channel, self::STATUS_FAILED, $error);
    }

    /**
     * Mark active subscriptions as disconnected, for use when the
     * WebSocket connection is lost. Desired markets are kept so they can
     * be restored on the next connection.
     */
    public function markAllDisconnected(): void
    {
        foreach ($this->subscriptionStates as $channel => $state) {
            if (in_array($state['status'], [self::STATUS_SUBSCRIBED, self::STATUS_PENDING], true)) {
                $this->subscriptionStates[$channel]['status'] = self::STATUS_DISCONNECTED;
                $this->subscriptionStates[$channel]['error'] = null;
            }
        }
    }

    public function isSubscribed(string $channel): bool
    {
        return ($this->subscriptionStates[$channel]['status'] ?? null)
            === self::STATUS_SUBSCRIBED;
    }

    public function hasActiveSubscription(string $channel): bool
    {
        return in_array(
            $this->subscriptionStates[$channel]['status'] ?? null,
            [self::STATUS_SUBSCRIBED, self::STATUS_PENDING],
            true
        );
    }

    /**
     * @return array{symbol: string|null, channel: string, status: string, error: string|null}|null
     */
    public function subscriptionState(string $channel): ?array
    {
        return $this->subscriptionStates[$channel] ?? null;
    }

    /**
     * @return array<string, array{symbol: string|null, channel: string, status: string, error: string|null}>
     */
    public function subscriptionStates(): array
    {
        return $this->subscriptionStates;
    }

    /**
     * @return array<int, string>
     */
    public function desiredSymbols(): array
    {
        $symbols = array_keys($this->desiredSymbolSet);
        sort($symbols);

        return $symbols;
    }

    /**
     * @return array<int, string>
     */
    public function desiredChannels(): array
    {
        return array_map(
            fn (string $symbol): string => $this->channelForSymbol($symbol),
            $this->desiredSymbols()
        );
    }

    private function setSubscriptionState(
        string $channel,
        string $status,
        ?string $error,
    ): void {
        $symbol = $this->symbolFromChannel($channel);

        if ($symbol !== null) {
            $this->desiredSymbolSet[$symbol] = true;
        }

        $this->subscriptionStates[$channel] = [
            'symbol' => $symbol,
            'channel' => $channel,
            'status' => $status,
            'error' => $error,
        ];
    }

    private function channelForSymbol(string $symbol): string
    {
        return "public:orderbook-{$symbol}";
    }

    private function symbolFromChannel(string $channel): ?string
    {
        if (preg_match('/^public:orderbook-([A-Z0-9_-]+)$/D', $channel, $matches) !== 1) {
            return null;
        }

        return $matches[1];
    }

    /**
     * @param  array<int, mixed>  $symbols
     * @param  array<int, mixed>  $invalid
     * @return array<int, string>
     */
    private function normalizeSymbols(array $symbols, array &$invalid): array
    {
        $normalized = [];

        foreach ($symbols as $symbol) {
            $normalizedSymbol = is_string($symbol)
                ? MarketSymbol::normalize($symbol)
                : null;

            if ($normalizedSymbol === null) {
                $invalid[] = $symbol;

                continue;
            }

            $normalized[$normalizedSymbol] = true;
        }

        $result = array_keys($normalized);
        sort($result);

        return $result;
    }
}
