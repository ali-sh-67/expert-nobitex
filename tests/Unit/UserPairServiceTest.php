<?php

namespace Tests\Unit;

use App\Models\Pairs;
use App\Models\User;
use App\Models\UserPairs;
use App\Models\UserPairSelection;
use App\Services\Nobitex\MarketCatalog;
use App\Services\Nobitex\UserPairService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UserPairServiceTest extends TestCase
{
    use RefreshDatabase;

    private UserPairService $service;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(UserPairService::class);
        $this->user = User::factory()->create();

        foreach (['BTCIRT', 'ETHIRT', 'USDTIRT'] as $symbol) {
            Pairs::query()->create([
                'symbol' => $symbol,
                'is_closed' => false,
                'is_active' => true,
            ]);
        }
    }

    #[Test]
    public function replace_stores_symbols_as_enabled_pairs(): void
    {
        $pairs = $this->service->replace($this->user->id, ['BTCIRT', 'ETHIRT']);

        $this->assertSame([
            ['symbol' => 'BTCIRT', 'enabled' => true],
            ['symbol' => 'ETHIRT', 'enabled' => true],
        ], $pairs);

        $this->assertSame(
            ['BTCIRT', 'ETHIRT'],
            $this->service->getSelectedSymbols($this->user->id)
        );

        $this->assertDatabaseHas('user_pair_selections', [
            'user_id' => $this->user->id,
            'symbol' => 'BTCIRT',
            'enabled' => true,
        ]);

        $this->assertDatabaseCount('user_pair_selections', 2);
    }

    #[Test]
    public function add_keeps_existing_pairs_and_their_settings(): void
    {
        $this->service->replace($this->user->id, ['BTCIRT', 'ETHIRT']);
        $this->service->setEnabled($this->user->id, ['ETHIRT'], false);

        $pairs = $this->service->add($this->user->id, ['USDTIRT', 'BTCIRT']);

        $this->assertSame([
            ['symbol' => 'BTCIRT', 'enabled' => true],
            ['symbol' => 'ETHIRT', 'enabled' => false],
            ['symbol' => 'USDTIRT', 'enabled' => true],
        ], $pairs);

        $this->assertSame(
            ['BTCIRT', 'USDTIRT'],
            $this->service->getSelectedSymbols($this->user->id)
        );

        $this->assertSame(
            ['BTCIRT', 'ETHIRT', 'USDTIRT'],
            $this->service->getSelectedSymbols($this->user->id, false)
        );
    }

    #[Test]
    public function remove_deletes_only_the_given_pairs(): void
    {
        $this->service->replace($this->user->id, ['BTCIRT', 'ETHIRT', 'USDTIRT']);

        $this->service->remove($this->user->id, ['ETHIRT']);

        $this->assertSame(
            ['BTCIRT', 'USDTIRT'],
            $this->service->getSelectedSymbols($this->user->id)
        );

        $this->assertDatabaseMissing('user_pair_selections', [
            'user_id' => $this->user->id,
            'symbol' => 'ETHIRT',
        ]);
    }

    #[Test]
    public function set_enabled_requires_the_pair_to_be_selected(): void
    {
        $this->service->replace($this->user->id, ['BTCIRT']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Pairs are not selected: ETHIRT');

        $this->service->setEnabled($this->user->id, ['ETHIRT'], false);
    }

    #[Test]
    public function it_rejects_unknown_or_inactive_pairs(): void
    {
        Pairs::query()->where('symbol', 'ETHIRT')->update(['is_active' => false]);
        $this->app->make(MarketCatalog::class)->forgetCache();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown or inactive pairs: DOGEIRT, ETHIRT');

        $this->service->replace($this->user->id, ['BTCIRT', 'ETHIRT', 'DOGEIRT']);
    }

    #[Test]
    public function it_normalizes_symbols_and_ignores_duplicates(): void
    {
        $pairs = $this->service->replace($this->user->id, [' btcirt ', 'BTCIRT']);

        $this->assertSame([
            ['symbol' => 'BTCIRT', 'enabled' => true],
        ], $pairs);

        $this->assertDatabaseCount('user_pair_selections', 1);
    }

    #[Test]
    public function it_supports_the_legacy_json_format(): void
    {
        UserPairs::query()->create([
            'user_id' => $this->user->id,
            'setting' => ['pairs' => ['BTCIRT', 'ETHIRT']],
        ]);

        $this->assertSame([
            ['symbol' => 'BTCIRT', 'enabled' => true],
            ['symbol' => 'ETHIRT', 'enabled' => true],
        ], $this->service->getPairs($this->user->id));

        $this->assertDatabaseCount('user_pair_selections', 2);
        $this->assertDatabaseMissing('user_pairs', ['user_id' => $this->user->id]);
    }

    #[Test]
    public function the_database_rejects_duplicate_user_selections(): void
    {
        UserPairSelection::query()->create([
            'user_id' => $this->user->id,
            'symbol' => 'BTCIRT',
            'enabled' => true,
        ]);

        $this->expectException(QueryException::class);

        UserPairSelection::query()->create([
            'user_id' => $this->user->id,
            'symbol' => 'BTCIRT',
            'enabled' => true,
        ]);
    }
}
