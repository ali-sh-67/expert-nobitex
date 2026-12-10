<?php

namespace App\Services\Nobitex;

use App\Support\MarketSymbol;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Fetches and validates the raw market catalog from the Nobitex API.
 *
 * This class only knows about HTTP and the API payload. Persistence and
 * caching are handled by MarketCatalog so every consumer can reuse the same
 * normalized data source.
 */
class MarketApiClient
{
    private readonly string $baseUrl;

    private readonly int $timeout;

    public function __construct(?string $baseUrl = null, ?int $timeout = null)
    {
        $this->baseUrl = rtrim(
            $baseUrl ?? (string) config('nobitex.markets.api_url', 'https://apiv2.nobitex.ir'),
            '/'
        );

        $this->timeout = $timeout ?? (int) config('nobitex.markets.http_timeout', 20);
    }

    /**
     * @return array<int, array{
     *     symbol: string,
     *     base_symbol: string,
     *     quote_symbol: string,
     *     is_closed: bool,
     *     is_active: bool
     * }>
     */
    public function fetchMarkets(): array
    {
        try {
            $response = Http::acceptJson()
                ->timeout($this->timeout)
                ->retry(3, 500)
                ->get($this->baseUrl.'/market/stats');

            $response->throw();
        } catch (ConnectionException|RequestException $exception) {
            throw new MarketApiException(
                'Could not connect to the Nobitex market API. Please try again later.',
                previous: $exception
            );
        } catch (Throwable $exception) {
            throw new MarketApiException(
                'The Nobitex market API request failed.',
                previous: $exception
            );
        }

        $payload = $response->json();

        if (! is_array($payload) || ($payload['status'] ?? null) !== 'ok') {
            throw new MarketApiException('Invalid response received from the Nobitex market API.');
        }

        $stats = $payload['stats'] ?? null;

        if (! is_array($stats) || $stats === []) {
            throw new MarketApiException('The Nobitex market API returned an empty market list.');
        }

        $markets = [];

        foreach ($stats as $rawSymbol => $options) {
            if (! is_string($rawSymbol) || ! is_array($options)) {
                continue;
            }

            $market = $this->normalizeMarket($rawSymbol, $options);

            if ($market === null) {
                continue;
            }

            $markets[$market['symbol']] = $market;
        }

        if ($markets === []) {
            throw new MarketApiException('The Nobitex market API did not return any valid market.');
        }

        return array_values($markets);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{
     *     symbol: string,
     *     base_symbol: string,
     *     quote_symbol: string,
     *     is_closed: bool,
     *     is_active: bool
     * }|null
     */
    private function normalizeMarket(string $rawSymbol, array $options): ?array
    {
        $parts = explode('-', strtolower(trim($rawSymbol)), 2);

        if (count($parts) !== 2) {
            return null;
        }

        [$base, $quote] = $parts;

        $symbol = MarketSymbol::fromParts($base, $quote);

        if ($symbol === null) {
            return null;
        }

        $isClosed = filter_var($options['isClosed'] ?? false, FILTER_VALIDATE_BOOLEAN);

        return [
            'symbol' => $symbol,
            'base_symbol' => strtoupper($base),
            'quote_symbol' => strtoupper($quote),
            'is_closed' => $isClosed,
            'is_active' => ! $isClosed,
        ];
    }
}
