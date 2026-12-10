<?php

namespace App\Console\Prompts;

/**
 * Terminal presentation for the market selection service.
 *
 * The prompt only receives the already-loaded active markets. It does not
 * call the Nobitex API or touch the database, which keeps it reusable for
 * other terminals or future frontends.
 */
class MarketSelectionPrompt
{
    /** @var array<string, string> */
    private array $options;

    /**
     * @param  array<int, array{
     *     symbol: string,
     *     base_symbol: string|null,
     *     quote_symbol: string|null,
     *     is_closed: bool
     * }>  $markets
     */
    public function __construct(array $markets)
    {
        $this->options = [];

        foreach ($markets as $market) {
            $symbol = $market['symbol'];
            $base = $market['base_symbol'];
            $quote = $market['quote_symbol'];

            $this->options[$symbol] = $base !== null && $quote !== null
                ? "{$base}/{$quote}  ({$symbol})"
                : $symbol;
        }
    }

    /**
     * @param  array<int, string>  $selectedSymbols
     * @return array<int, string>
     */
    public function select(array $selectedSymbols): array
    {
        $prompt = new MarketMultiSelectPrompt(
            label: 'My Selected Pairs',
            options: fn (string $query): array => $this->filter($query),
            placeholder: 'Search symbols, e.g. BTC or USDT...',
            scroll: 12,
            required: false,
            hint: 'Space: Toggle selection | Enter: Confirm | Ctrl+G: Select all | Ctrl+X: Clear all',
            info: fn (): string => count($this->options).' active markets',
        );

        $prompt->values = array_intersect_key(
            $this->options,
            array_flip($this->normalizeSelected($selectedSymbols))
        );

        /** @var array<int|string, string> $selected */
        $selected = $prompt->prompt();

        return array_values(array_map('strval', $selected));
    }

    /**
     * @return array<string, string>
     */
    public function filter(string $query): array
    {
        $query = strtoupper(trim($query));

        if ($query === '') {
            return $this->options;
        }

        return array_filter(
            $this->options,
            fn (string $label, string $symbol): bool => str_contains($symbol, $query)
                || str_contains(strtoupper($label), $query),
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * @param  array<int, string>  $symbols
     * @return array<int, string>
     */
    private function normalizeSelected(array $symbols): array
    {
        $normalized = [];

        foreach ($symbols as $symbol) {
            $symbol = strtoupper(trim((string) $symbol));

            if ($symbol !== '' && isset($this->options[$symbol])) {
                $normalized[] = $symbol;
            }
        }

        return array_values(array_unique($normalized));
    }
}
