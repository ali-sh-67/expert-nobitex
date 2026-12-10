<?php

namespace Tests\Unit;

use App\Models\Pairs;
use App\Models\User;
use App\Models\UserPairSelection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SelectUserPairsCommandTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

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
    public function it_replaces_the_selection_by_default(): void
    {
        $this->artisan('nobitex:select-pairs', [
            'user' => $this->user->id,
            'symbols' => ['BTCIRT', 'ETHIRT'],
        ])->assertSuccessful();

        $this->assertDatabaseHas('user_pair_selections', [
            'user_id' => $this->user->id,
            'symbol' => 'BTCIRT',
        ]);

        $this->assertSame([
            ['symbol' => 'BTCIRT', 'enabled' => true],
            ['symbol' => 'ETHIRT', 'enabled' => true],
        ], $this->selectedPairs());
    }

    #[Test]
    public function it_adds_removes_and_toggles_pairs(): void
    {
        $this->artisan('nobitex:select-pairs', [
            'user' => $this->user->id,
            'symbols' => ['BTCIRT'],
        ])->assertSuccessful();

        $this->artisan('nobitex:select-pairs', [
            'user' => $this->user->id,
            'symbols' => ['ETHIRT'],
            '--add' => true,
        ])->assertSuccessful();

        $this->artisan('nobitex:select-pairs', [
            'user' => $this->user->id,
            'symbols' => ['ETHIRT'],
            '--disable' => true,
        ])->assertSuccessful();

        $this->assertSame([
            ['symbol' => 'BTCIRT', 'enabled' => true],
            ['symbol' => 'ETHIRT', 'enabled' => false],
        ], $this->selectedPairs());

        $this->artisan('nobitex:select-pairs', [
            'user' => $this->user->id,
            'symbols' => ['BTCIRT'],
            '--remove' => true,
        ])->assertSuccessful();

        $this->assertSame([
            ['symbol' => 'ETHIRT', 'enabled' => false],
        ], $this->selectedPairs());
    }

    #[Test]
    public function it_clears_all_selections_when_an_empty_list_is_replaced(): void
    {
        $this->artisan('nobitex:select-pairs', [
            'user' => $this->user->id,
            'symbols' => ['BTCIRT', 'ETHIRT'],
        ])->assertSuccessful();

        $this->artisan('nobitex:select-pairs', [
            'user' => $this->user->id,
            '--clear' => true,
        ])->assertSuccessful();

        $this->assertSame([], $this->selectedPairs());
        $this->assertDatabaseCount('user_pair_selections', 0);
    }

    #[Test]
    public function it_lists_the_selection_when_no_symbol_is_given(): void
    {
        $this->artisan('nobitex:select-pairs', [
            'user' => $this->user->id,
            'symbols' => ['BTCIRT'],
        ])->assertSuccessful();

        $this->artisan('nobitex:select-pairs', [
            'user' => $this->user->id,
        ])->expectsOutputToContain('BTCIRT')->assertSuccessful();
    }

    #[Test]
    public function it_lists_all_active_pairs_with_the_available_option(): void
    {
        $this->artisan('nobitex:select-pairs', [
            'user' => $this->user->id,
            '--available' => true,
        ])->expectsOutputToContain('BTCIRT')
            ->expectsOutputToContain('ETHIRT')
            ->assertSuccessful();
    }

    #[Test]
    public function it_refreshes_the_market_catalog_from_the_api(): void
    {
        Http::fake([
            '*' => Http::response([
                'status' => 'ok',
                'stats' => [
                    'btc-rls' => ['isClosed' => false],
                    'eth-usdt' => ['isClosed' => false],
                    'old-market' => ['isClosed' => true],
                ],
            ]),
        ]);

        $this->artisan('nobitex:select-pairs', [
            'user' => $this->user->id,
            '--available' => true,
            '--refresh' => true,
        ])->expectsOutputToContain('BTC-RLS')
            ->expectsOutputToContain('ETH-USDT')
            ->assertSuccessful();

        $this->assertDatabaseHas('pairs', [
            'symbol' => 'BTC-RLS',
            'base_symbol' => 'BTC',
            'quote_symbol' => 'RLS',
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('pairs', [
            'symbol' => 'BTCIRT',
            'is_active' => false,
        ]);
    }

    #[Test]
    public function it_reports_api_failures(): void
    {
        Http::fake([
            '*' => Http::response('Service unavailable', 503),
        ]);

        $this->artisan('nobitex:select-pairs', [
            'user' => $this->user->id,
            '--available' => true,
            '--refresh' => true,
        ])->expectsOutputToContain('Could not connect to the Nobitex market API')
            ->assertFailed();
    }

    #[Test]
    public function it_uses_the_configured_user_when_the_user_argument_is_omitted(): void
    {
        config(['nobitex.markets.user_id' => $this->user->id]);

        $this->artisan('nobitex:select-pairs', [
            'symbols' => ['BTCIRT'],
        ])->assertSuccessful();

        $this->assertSame([
            ['symbol' => 'BTCIRT', 'enabled' => true],
        ], $this->selectedPairs());
    }

    #[Test]
    public function it_fails_for_an_unknown_user(): void
    {
        $this->artisan('nobitex:select-pairs', [
            'user' => 'missing@example.com',
            'symbols' => ['BTCIRT'],
        ])->expectsOutput('User not found.')
            ->assertFailed();
    }

    #[Test]
    public function it_fails_for_an_invalid_pair(): void
    {
        $this->artisan('nobitex:select-pairs', [
            'user' => $this->user->id,
            'symbols' => ['DOGEIRT'],
        ])->expectsOutputToContain('Unknown or inactive pairs: DOGEIRT')
            ->assertFailed();
    }

    #[Test]
    public function it_fails_when_add_and_remove_are_combined(): void
    {
        $this->artisan('nobitex:select-pairs', [
            'user' => $this->user->id,
            'symbols' => ['BTCIRT'],
            '--add' => true,
            '--remove' => true,
        ])->expectsOutput('The --add and --remove options cannot be used together.')
            ->assertFailed();
    }

    /**
     * @return array<int, array{symbol: string, enabled: bool}>
     */
    private function selectedPairs(): array
    {
        return UserPairSelection::query()
            ->where('user_id', $this->user->id)
            ->orderBy('symbol')
            ->get()
            ->map(fn (UserPairSelection $selection): array => [
                'symbol' => $selection->symbol,
                'enabled' => $selection->enabled,
            ])
            ->all();
    }
}
