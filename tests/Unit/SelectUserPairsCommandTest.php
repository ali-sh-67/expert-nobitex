<?php

namespace Tests\Unit;

use App\Models\Pairs;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        $this->assertDatabaseHas('user_pairs', [
            'user_id' => $this->user->id,
        ]);

        $setting = $this->selectedPairs();

        $this->assertSame([
            ['symbol' => 'BTCIRT', 'enabled' => true],
            ['symbol' => 'ETHIRT', 'enabled' => true],
        ], $setting);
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
        return $this->user->userPairs()->first()?->setting['pairs'] ?? [];
    }
}
