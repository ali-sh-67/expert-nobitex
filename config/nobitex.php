<?php

return [
    'market' => [
        'max_order_book_age_ms' => (int) env(
            'NOBITEX_MAX_ORDER_BOOK_AGE_MS',
            1500
        ),
    ],

    'strategies' => [
        'mode' => env('NOBITEX_STRATEGY_MODE', 'single'),

        'active' => array_values(array_filter(
            array_map(
                'trim',
                explode(',', env(
                    'NOBITEX_ACTIVE_STRATEGIES',
                    'simple_orderbook'
                ))
            )
        )),
    ],
    'markets' => [
        /*
        |--------------------------------------------------------------------------
        | Nobitex Market API
        |--------------------------------------------------------------------------
        |
        | The market catalog is refreshed from this endpoint. The cached list is
        | reused for this many seconds before the terminal selector asks the API
        | for a fresh copy again.
        |
        */

        'api_url' => env('NOBITEX_MARKETS_API_URL', 'https://apiv2.nobitex.ir'),
        'http_timeout' => (int) env('NOBITEX_MARKETS_HTTP_TIMEOUT', 20),
        'cache_ttl' => (int) env('NOBITEX_MARKETS_CACHE_TTL', 21600),

        /*
        |--------------------------------------------------------------------------
        | User Selected Markets
        |--------------------------------------------------------------------------
        |
        | When set, the bot reads the selected pairs of this user from the
        | user_pair_selections table instead of the NOBITEX_MARKETS list below.
        |
        */

        'user_id' => env('NOBITEX_USER_ID'),

        /*
        | How often (in seconds) the running bot reloads the selected and
        | enabled markets and synchronizes its WebSocket subscriptions.
        | Set to 0 to only synchronize on (re)connection.
        */
        'subscription_refresh_seconds' => (int) env(
            'NOBITEX_SUBSCRIPTION_REFRESH_SECONDS',
            30
        ),

        'symbols' => array_values(array_filter(
            array_map(
                'trim',
                explode(',', env(
                    'NOBITEX_MARKETS',
                    'BTCIRT,ETHIRT,USDTIRT'
                ))
            )
        )),
    ],
    /*
    |--------------------------------------------------------------------------
    | Order Book Processing Mode
    |--------------------------------------------------------------------------
    |
    | snapshot: Receive and process complete order books.
    | delta: Receive and apply incremental order book updates.
    |
    */

    'orderbook_mode' => env('NOBITEX_ORDERBOOK_MODE', 'snapshot'),
];
