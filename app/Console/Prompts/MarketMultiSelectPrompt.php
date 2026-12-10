<?php

namespace App\Console\Prompts;

use Closure;
use Laravel\Prompts\MultiSearchPrompt;
use Laravel\Prompts\Themes\Default\MultiSearchPromptRenderer;

/**
 * Multi search prompt with explicit select-all and clear-all shortcuts.
 *
 * Space toggles the highlighted market, Enter confirms, Ctrl+A toggles all
 * visible search results, Ctrl+G selects every market and Ctrl+X clears the
 * whole selection.
 */
class MarketMultiSelectPrompt extends MultiSearchPrompt
{
    private const CTRL_G = "\x07";

    private const CTRL_X = "\x18";

    public function __construct(
        string $label,
        Closure $options,
        string $placeholder = '',
        int $scroll = 5,
        bool|string $required = false,
        mixed $validate = null,
        string $hint = '',
        ?Closure $transform = null,
        string|Closure $info = '',
    ) {
        parent::__construct(
            label: $label,
            options: $options,
            placeholder: $placeholder,
            scroll: $scroll,
            required: $required,
            validate: $validate,
            hint: $hint,
            transform: $transform,
            info: $info,
        );

        $this->on('key', fn (string $key) => match ($key) {
            self::CTRL_G => $this->selectAllMarkets(),
            self::CTRL_X => $this->clearAllMarkets(),
            default => null,
        });
    }

    protected function getRenderer(): callable
    {
        return new MultiSearchPromptRenderer($this);
    }

    public function selectAllMarkets(): void
    {
        $matches = ($this->options)('');

        $this->values = array_is_list($matches)
            ? array_combine($matches, $matches)
            : $matches;
    }

    public function clearAllMarkets(): void
    {
        $this->values = [];
    }

    public function selectedCount(): int
    {
        return count($this->values);
    }
}
