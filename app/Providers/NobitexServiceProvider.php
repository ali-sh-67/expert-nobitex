<?php

namespace App\Providers;

use App\Services\Nobitex\MarketDataManager;
use App\Services\Nobitex\MarketDataMessageRouter;
use App\Services\Nobitex\SimpleStrategy;
use App\Services\Nobitex\StrategyRegistry;
use App\Services\Nobitex\SubscriptionManager;
use App\Services\Nobitex\UserPairService;
use Illuminate\Support\ServiceProvider;

class NobitexServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->singleton(SimpleStrategy::class);

        $this->app->tag(
            [SimpleStrategy::class],
            'nobitex.strategies'
        );

        $this->app->singleton(
            StrategyRegistry::class,
            fn ($app) => new StrategyRegistry(
                $app->tagged('nobitex.strategies')
            )
        );

        $this->app->singleton(
            MarketDataManager::class,
            function ($app) {
                $manager = new MarketDataManager;

                $symbols = config('nobitex.markets.symbols', []);
                $userId = config('nobitex.markets.user_id');

                if ($userId !== null && $userId !== '') {
                    $symbols = $app->make(UserPairService::class)
                        ->getSelectedSymbols((int) $userId);
                }

                $manager->registerMarkets($symbols);

                return $manager;
            }
        );

        $this->app->singleton(MarketDataMessageRouter::class);

        $this->app->singleton(SubscriptionManager::class);
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        //
    }
}
