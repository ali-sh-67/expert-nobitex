<?php

namespace App\Services\Nobitex;

use App\Models\Pairs;
use App\Models\UserPairs;
use InvalidArgumentException;

class UserPairService
{
    /**
     * لیست جفت‌ارزهای انتخاب‌شده کاربر را برمی‌گرداند.
     *
     * @return array<int, array{symbol: string, enabled: bool}>
     */
    public function getPairs(int $userId): array
    {
        $record = UserPairs::query()
            ->where('user_id', $userId)
            ->orderBy('id')
            ->first();

        if ($record === null) {
            return [];
        }

        $pairs = $record->setting['pairs'] ?? [];

        if (! is_array($pairs)) {
            return [];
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

        return $this->normalizeStoredPairs($pairs);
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
        UserPairs::query()->updateOrCreate(
            ['user_id' => $userId],
            [
                'setting' => [
                    'pairs' => array_values($pairs),
                ],
            ]
        );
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

        $active = Pairs::query()
            ->whereIn('symbol', $symbols)
            ->where('is_active', true)
            ->pluck('symbol')
            ->all();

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
                    'Invalid pair symbol. Use symbols like BTCIRT or ETHIRT.'
                );
            }

            $normalized[] = $symbol;
        }

        return array_values(array_unique($normalized));
    }

    protected function normalizeSymbol(string $symbol): ?string
    {
        $symbol = strtoupper(trim($symbol));

        if ($symbol === '' || ! preg_match('/^[A-Z0-9]+$/', $symbol)) {
            return null;
        }

        return $symbol;
    }
}
