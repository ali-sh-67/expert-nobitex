<?php

namespace App\Support;

/**
 * Normalizes market symbols without depending on a specific quote currency.
 *
 * Modern Nobitex symbols use the "BASE-QUOTE" format (for example BTC-RLS),
 * while older installations may still contain concatenated symbols such as
 * BTCIRT. Both formats are accepted, but every value is normalized to upper
 * case so the stored symbol is independent from how it is displayed.
 */
final class MarketSymbol
{
    private const PART_PATTERN = '/^[A-Z0-9_]+$/';

    private const SYMBOL_PATTERN = '/^[A-Z0-9_]+(?:-[A-Z0-9_]+)?$/';

    public static function normalize(string $symbol): ?string
    {
        $symbol = strtoupper(trim($symbol));

        if ($symbol === '' || ! preg_match(self::SYMBOL_PATTERN, $symbol)) {
            return null;
        }

        return $symbol;
    }

    public static function fromParts(string $base, string $quote): ?string
    {
        $base = strtoupper(trim($base));
        $quote = strtoupper(trim($quote));

        if (
            $base === ''
            || $quote === ''
            || ! preg_match(self::PART_PATTERN, $base)
            || ! preg_match(self::PART_PATTERN, $quote)
        ) {
            return null;
        }

        return "{$base}-{$quote}";
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    public static function split(string $symbol): array
    {
        $symbol = self::normalize($symbol);

        if ($symbol === null) {
            return [null, null];
        }

        if (! str_contains($symbol, '-')) {
            return [$symbol, null];
        }

        [$base, $quote] = explode('-', $symbol, 2);

        return [$base, $quote];
    }
}
