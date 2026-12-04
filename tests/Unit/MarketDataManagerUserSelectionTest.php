<?php

namespace Tests\Unit;

use App\Models\Pairs;
use App\Models\User;
use App\Services\Nobitex\MarketDataManager;
use App\Services\Nobitex\UserPairService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MarketDataManagerUserSelectionTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_uses_the_configured_user_selection_when_available(): void
    {
        $user = User::factory()->create();

        foreach (['BTCIRT', 'ETHIRT', 'USDTIRT'] as $symbol) {
            Pairs::query()->create([
                'symbol' => $symbol,
                'is_closed' => false,
                'is_active' => true,
            ]);
        }

        app(UserPairService::class)->replace($user->id, ['ETHIRT', 'USDTIRT']);

        config([
            'nobitex.markets.user_id' => $user->id,
            'nobitex.markets.symbols' => ['BTCIRT'],
        ]);

        $this->app->forgetInstance(MarketDataManager::class);

        $manager = $this->app->make(MarketDataManager::class);

        $this->assertSame(['ETHIRT', 'USDTIRT'], $manager->symbols());
    }

    #[Test]
    public function it_falls_back_to_configured_symbols_without_a_user(): void
    {
        config([
            'nobitex.markets.user_id' => null,
            'nobitex.markets.symbols' => ['BTCIRT', 'ETHIRT'],
        ]);

        $this->app->forgetInstance(MarketDataManager::class);

        $manager = $this->app->make(MarketDataManager::class);

        $this->assertSame(['BTCIRT', 'ETHIRT'], $manager->symbols());
    }

    #[Test]
    public function it_excludes_disabled_pairs_from_the_bot(): void
    {
        $user = User::factory()->create();

        foreach (['BTCIRT', 'ETHIRT'] as $symbol) {
            Pairs::query()->create([
                'symbol' => $symbol,
                'is_closed' => false,
                'is_active' => true,
            ]);
        }

        $service = app(UserPairService::class);
        $service->replace($user->id, ['BTCIRT', 'ETHIRT']);
        $service->setEnabled($user->id, ['ETHIRT'], false);

        config([
            'nobitex.markets.user_id' => $user->id,
            'nobitex.markets.symbols' => [],
        ]);

        $this->app->forgetInstance(MarketDataManager::class);

        $manager = $this->app->make(MarketDataManager::class);

        $this->assertSame(['BTCIRT'], $manager->symbols());
    }
}
