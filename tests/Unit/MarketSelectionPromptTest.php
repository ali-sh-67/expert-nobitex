<?php

namespace Tests\Unit;

use App\Console\Prompts\MarketMultiSelectPrompt;
use App\Console\Prompts\MarketSelectionPrompt;
use Laravel\Prompts\Key;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MarketSelectionPromptTest extends TestCase
{
    /** @var array<int, array{symbol: string, base_symbol: string, quote_symbol: string, is_closed: bool}> */
    private array $markets = [
        ['symbol' => 'BTC-RLS', 'base_symbol' => 'BTC', 'quote_symbol' => 'RLS', 'is_closed' => false],
        ['symbol' => 'ETH-USDT', 'base_symbol' => 'ETH', 'quote_symbol' => 'USDT', 'is_closed' => false],
        ['symbol' => 'USDT-RLS', 'base_symbol' => 'USDT', 'quote_symbol' => 'RLS', 'is_closed' => false],
    ];

    #[Test]
    public function it_selects_multiple_markets_with_the_space_key(): void
    {
        MarketMultiSelectPrompt::fake([
            Key::DOWN,
            Key::SPACE,
            Key::DOWN,
            Key::SPACE,
            Key::ENTER,
        ]);

        $selected = (new MarketSelectionPrompt($this->markets))->select([]);

        $this->assertSame(['BTC-RLS', 'ETH-USDT'], $selected);
        MarketMultiSelectPrompt::assertOutputContains('2 selected');
    }

    #[Test]
    public function it_searches_market_symbols(): void
    {
        MarketMultiSelectPrompt::fake([
            'e',
            't',
            'h',
            Key::DOWN,
            Key::SPACE,
            Key::ENTER,
        ]);

        $selected = (new MarketSelectionPrompt($this->markets))->select([]);

        $this->assertSame(['ETH-USDT'], $selected);
    }

    #[Test]
    public function it_restores_the_previous_selection(): void
    {
        MarketMultiSelectPrompt::fake([Key::ENTER]);

        $selected = (new MarketSelectionPrompt($this->markets))->select(['BTC-RLS', 'USDT-RLS']);

        $this->assertSame(['BTC-RLS', 'USDT-RLS'], $selected);
    }

    #[Test]
    public function it_selects_all_markets_with_ctrl_g(): void
    {
        MarketMultiSelectPrompt::fake([
            "\x07",
            Key::ENTER,
        ]);

        $selected = (new MarketSelectionPrompt($this->markets))->select([]);

        $this->assertSame(['BTC-RLS', 'ETH-USDT', 'USDT-RLS'], $selected);
    }

    #[Test]
    public function it_clears_all_markets_with_ctrl_x(): void
    {
        MarketMultiSelectPrompt::fake([
            "\x07",
            "\x18",
            Key::ENTER,
        ]);

        $selected = (new MarketSelectionPrompt($this->markets))->select([]);

        $this->assertSame([], $selected);
    }

    #[Test]
    public function it_filters_options_by_symbol_and_quote(): void
    {
        $prompt = new MarketSelectionPrompt($this->markets);

        $this->assertSame([
            'ETH-USDT' => 'ETH/USDT  (ETH-USDT)',
        ], $prompt->filter('eth'));
    }
}
