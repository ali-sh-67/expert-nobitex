<?php

namespace App\Services\Nobitex;

use App\Models\UserPairs;
use App\Models\UserPairSelection;
use App\Support\MarketSymbol;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Manages the markets selected by a user.
 *
 * All entry points (terminal, web and Telegram) use this service, so the
 * selection rules, validation and duplicate prevention live in one place.
 */
class UserPairService
{
    public function __construct(
        private readonly MarketCatalog $catalog,
    ) {}

    /**
     * لیست جفت‌ارزهای انتخاب‌شده کاربر را برمی‌گرداند.
     *
     * @return array<int, array{symbol: string, enabled: bool}>
     */
    public function getPairs(int $userId): array
    {
        $this->importLegacySelection($userId);

        return UserPairSelection::query()
            ->where('user_id', $userId)
            ->orderBy('symbol')
            ->get()
            ->map(fn (UserPairSelection $selection): array => [
                'symbol' => $selection->symbol,
                'enabled' => (bool) $selection->enabled,
            ])
            ->all();
    }

    /**
     * نمادهای فعال انتخاب‌شده کاربر.
     *
     * @return array<int, string>
     */
    public function getSelectedSymbols(int $userId, bool $enabledOnly = true): array
    {
        $symbols = [];

        foreach ($this->getPairs($userId) as $pair) {
            if ($enabledOnly && ! $pair['enabled']) {
                continue;
            }

            $symbols[] = $pair['symbol'];
        }

        return $symbols;
    }

    /**
     * جایگزینی کامل انتخاب‌های کاربر.
     *
     * @param  array<int, string>  $symbols
     * @return array<int, array{symbol: string, enabled: bool}>
     */
    public function replace(int $userId, array $symbols): array
    {
        $symbols = $this->validateActiveSymbols($symbols);

        $pairs = array_map(
            fn (string $symbol): array => [
                'symbol' => $symbol,
                'enabled' => true,
            ],
            $symbols
        );

        $this->store($userId, $pairs);

        return $pairs;
    }

    /**
     * افزودن جفت‌ارز به انتخاب‌های فعلی، بدون تغییر تنظیمات قبلی.
     *
     * @param  array<int, string>  $symbols
     * @return array<int, array{symbol: string, enabled: bool}>
     */
    public function add(int $userId, array $symbols): array
    {
        $symbols = $this->validateActiveSymbols($symbols);
        $pairs = $this->getPairs($userId);

        $existing = array_column($pairs, 'symbol');

        foreach ($symbols as $symbol) {
            if (in_array($symbol, $existing, true)) {
                continue;
            }

            $pairs[] = [
                'symbol' => $symbol,
                'enabled' => true,
            ];
        }

        usort($pairs, fn (array $left, array $right): int => strcmp($left['symbol'], $right['symbol']));

        $this->store($userId, $pairs);

        return $pairs;
    }

    /**
     * حذف جفت‌ارز از انتخاب‌های کاربر.
     *
     * @param  array<int, string>  $symbols
     * @return array<int, array{symbol: string, enabled: bool}>
     */
    public function remove(int $userId, array $symbols): array
    {
        $symbols = $this->normalizeSymbols($symbols);

        $pairs = array_values(array_filter(
            $this->getPairs($userId),
            fn (array $pair): bool => ! in_array($pair['symbol'], $symbols, true)
        ));

        $this->store($userId, $pairs);

        return $pairs;
    }

    /**
     * فعال یا غیرفعال کردن جفت‌ارزهای انتخاب‌شده.
     *
     * @param  array<int, string>  $symbols
     * @return array<int, array{symbol: string, enabled: bool}>
     */
    public function setEnabled(int $userId, array $symbols, bool $enabled): array
    {
        $symbols = $this->normalizeSymbols($symbols);
        $pairs = $this->getPairs($userId);

        $missing = array_values(array_diff($symbols, array_column($pairs, 'symbol')));

        if ($missing !== []) {
            throw new InvalidArgumentException(
                'Pairs are not selected: '.implode(', ', $missing)
            );
        }

        foreach ($pairs as &$pair) {
            if (in_array($pair['symbol'], $symbols, true)) {
                $pair['enabled'] = $enabled;
            }
        }
        unset($pair);

        $this->store($userId, $pairs);

        return $pairs;
    }

    /**
     * @param  array<int, array{symbol: string, enabled: bool}>  $pairs
     */
    protected function store(int $userId, array $pairs): void
    {
        $now = now();

        DB::transaction(function () use ($userId, $pairs, $now): void {
            UserPairSelection::query()
                ->where('user_id', $userId)
                ->delete();

            if ($pairs !== []) {
                UserPairSelection::query()->insert(array_map(
                    fn (array $pair): array => [
                        'user_id' => $userId,
                        'symbol' => $pair['symbol'],
                        'enabled' => $pair['enabled'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                    $pairs
                ));
            }

            // The old JSON storage is only kept for data migration. Delete it
            // after the normalized selection is written so it can never
            // resurrect a removed selection later.
            UserPairs::query()
                ->where('user_id', $userId)
                ->delete();
        });
    }

    /**
     * Import a selection stored by an older version of the application.
     */
    protected function importLegacySelection(int $userId): void
    {
        if (UserPairSelection::query()->where('user_id', $userId)->exists()) {
            return;
        }

        $record = UserPairs::query()
            ->where('user_id', $userId)
            ->orderBy('id')
            ->first();

        if ($record === null) {
            return;
        }

        $pairs = $record->setting['pairs'] ?? [];

        if (! is_array($pairs)) {
            $record->delete();

            return;
        }

        // پشتیبانی از قالب قدیمی: ["BTCIRT", "ETHIRT"]
        if (array_is_list($pairs) && isset($pairs[0]) && is_string($pairs[0])) {
            $pairs = array_map(
                fn (string $symbol): array => [
                    'symbol' => $symbol,
                    'enabled' => true,
                ],
                $pairs
            );
        }

        $this->store($userId, $this->normalizeStoredPairs($pairs));
    }

    /**
     * @param  array<int, mixed>  $pairs
     * @return array<int, array{symbol: string, enabled: bool}>
     */
    protected function normalizeStoredPairs(array $pairs): array
    {
        $normalized = [];
        $seen = [];

        foreach ($pairs as $pair) {
            if (! is_array($pair)) {
                continue;
            }

            $symbol = $this->normalizeSymbol((string) ($pair['symbol'] ?? ''));

            if ($symbol === null || isset($seen[$symbol])) {
                continue;
            }

            $seen[$symbol] = true;

            $normalized[] = [
                'symbol' => $symbol,
                'enabled' => (bool) ($pair['enabled'] ?? true),
            ];
        }

        usort($normalized, fn (array $left, array $right): int => strcmp($left['symbol'], $right['symbol']));

        return $normalized;
    }

    /**
     * @param  array<int, string>  $symbols
     * @return array<int, string>
     */
    protected function validateActiveSymbols(array $symbols): array
    {
        $symbols = $this->normalizeSymbols($symbols);

        if ($symbols === []) {
            return [];
        }

        $active = $this->catalog->activeSymbols();

        $missing = array_values(array_diff($symbols, $active));

        if ($missing !== []) {
            throw new InvalidArgumentException(
                'Unknown or inactive pairs: '.implode(', ', $missing)
                .'. Run "php artisan nobitex:smp" first.'
            );
        }

        return $symbols;
    }

    /**
     * @param  array<int, string>  $symbols
     * @return array<int, string>
     */
    protected function normalizeSymbols(array $symbols): array
    {
        $normalized = [];

        foreach ($symbols as $symbol) {
            $symbol = $this->normalizeSymbol((string) $symbol);

            if ($symbol === null) {
                throw new InvalidArgumentException(
                    'Invalid pair symbol. Use symbols like BTC-RLS or ETHUSDT.'
                );
            }

            $normalized[] = $symbol;
        }

        $normalized = array_values(array_unique($normalized));
        sort($normalized);

        return $normalized;
    }

    protected function normalizeSymbol(string $symbol): ?string
    {
        return MarketSymbol::normalize($symbol);
    }
}
