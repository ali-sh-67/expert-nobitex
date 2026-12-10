<?php

namespace App\Services\Nobitex;

use App\Models\Pairs;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Owns the active market catalog and its persistence.
 *
 * The API response is cached in the database (pairs table) and the derived
 * active list is cached in the configured cache store, so terminal, web and
 * Telegram interfaces can all consume the same data without duplicating API
 * requests or business rules.
 */
class MarketCatalog
{
    private const ACTIVE_CACHE_KEY = 'nobitex:markets:active:v1';

    private const SYNC_CACHE_KEY = 'nobitex:markets:synchronized-at:v1';

    public function __construct(
        private readonly MarketApiClient $api,
    ) {}

    /**
     * Fetch the full market list from Nobitex and synchronize the local catalog.
     *
     * @return array{
     *     total: int,
     *     active: int,
     *     closed: int,
     *     deactivated: int,
     *     upserted: int,
     *     synchronized_at: string
     * }
     */
    public function refresh(): array
    {
        $markets = $this->api->fetchMarkets();
        $now = now();

        $rows = array_map(
            fn (array $market): array => [
                'symbol' => $market['symbol'],
                'base_symbol' => $market['base_symbol'],
                'quote_symbol' => $market['quote_symbol'],
                'is_closed' => $market['is_closed'],
                'is_active' => $market['is_active'],
                'created_at' => $now,
                'updated_at' => $now,
            ],
            $markets
        );

        $symbols = array_column($rows, 'symbol');
        $active = count(array_filter($markets, fn (array $market): bool => $market['is_active']));

        [$deactivated, $upserted] = DB::transaction(function () use ($rows, $symbols, $now): array {
            $deactivated = Pairs::query()
                ->whereNotIn('symbol', $symbols)
                ->where('is_active', true)
                ->update([
                    'is_active' => false,
                    'updated_at' => $now,
                ]);

            $upserted = 0;

            foreach (array_chunk($rows, 100) as $chunk) {
                $upserted += Pairs::query()->upsert(
                    $chunk,
                    ['symbol'],
                    ['base_symbol', 'quote_symbol', 'is_closed', 'is_active', 'updated_at'],
                );
            }

            return [$deactivated, $upserted];
        });

        $synchronizedAt = $now->toIso8601String();

        Cache::forget(self::ACTIVE_CACHE_KEY);
        Cache::put(self::SYNC_CACHE_KEY, $synchronizedAt, $this->cacheTtl());

        return [
            'total' => count($rows),
            'active' => $active,
            'closed' => count($rows) - $active,
            'deactivated' => $deactivated,
            'upserted' => $upserted,
            'synchronized_at' => $synchronizedAt,
        ];
    }

    /**
     * Refresh the catalog only when the configured cache window has elapsed.
     *
     * @return bool Whether an API request was made.
     */
    public function refreshIfStale(?int $ttl = null): bool
    {
        $ttl ??= $this->cacheTtl();

        if ($ttl > 0 && Cache::has(self::SYNC_CACHE_KEY)) {
            return false;
        }

        $this->refresh();

        return true;
    }

    /**
     * @return array<int, array{
     *     symbol: string,
     *     base_symbol: string|null,
     *     quote_symbol: string|null,
     *     is_closed: bool
     * }>
     */
    public function activeMarkets(): array
    {
        $rows = Cache::remember(
            self::ACTIVE_CACHE_KEY,
            $this->cacheTtl(),
            fn (): array => Pairs::query()
                ->where('is_active', true)
                ->where('is_closed', false)
                ->orderBy('symbol')
                ->get(['symbol', 'base_symbol', 'quote_symbol', 'is_closed'])
                ->map(fn (Pairs $pair): array => [
                    'symbol' => $pair->symbol,
                    'base_symbol' => $pair->base_symbol,
                    'quote_symbol' => $pair->quote_symbol,
                    'is_closed' => (bool) $pair->is_closed,
                ])
                ->all()
        );

        return $rows;
    }

    /**
     * @return array<int, string>
     */
    public function activeSymbols(): array
    {
        return array_column($this->activeMarkets(), 'symbol');
    }

    /**
     * Look up catalog metadata for symbols without loading them one by one.
     *
     * @param  array<int, string>  $symbols
     * @return array<string, array{
     *     symbol: string,
     *     base_symbol: string|null,
     *     quote_symbol: string|null,
     *     is_closed: bool,
     *     is_active: bool
     * }>
     */
    public function marketsBySymbols(array $symbols): array
    {
        if ($symbols === []) {
            return [];
        }

        return Pairs::query()
            ->whereIn('symbol', $symbols)
            ->orderBy('symbol')
            ->get(['symbol', 'base_symbol', 'quote_symbol', 'is_closed', 'is_active'])
            ->mapWithKeys(fn (Pairs $pair): array => [
                $pair->symbol => [
                    'symbol' => $pair->symbol,
                    'base_symbol' => $pair->base_symbol,
                    'quote_symbol' => $pair->quote_symbol,
                    'is_closed' => (bool) $pair->is_closed,
                    'is_active' => (bool) $pair->is_active,
                ],
            ])
            ->all();
    }

    public function hasActiveMarkets(): bool
    {
        return $this->activeMarkets() !== [];
    }

    public function lastSynchronizedAt(): ?Carbon
    {
        $value = Cache::get(self::SYNC_CACHE_KEY);

        if (! is_string($value) || $value === '') {
            return null;
        }

        return Carbon::parse($value);
    }

    public function forgetCache(): void
    {
        Cache::forget(self::ACTIVE_CACHE_KEY);
        Cache::forget(self::SYNC_CACHE_KEY);
    }

    private function cacheTtl(): int
    {
        return max(0, (int) config('nobitex.markets.cache_ttl', 21600));
    }
}
