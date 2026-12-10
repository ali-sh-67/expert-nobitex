<?php

namespace App\Console\Commands;

use App\Console\Prompts\MarketSelectionPrompt;
use App\Models\User;
use App\Services\Nobitex\MarketApiException;
use App\Services\Nobitex\MarketCatalog;
use App\Services\Nobitex\UserPairService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

#[Signature('nobitex:select-pairs
    {user? : User ID or email (defaults to NOBITEX_USER_ID)}
    {symbols?* : Pair symbols, for example BTC-RLS ETHUSDT}
    {--add : Add the given symbols to the current selection}
    {--remove : Remove the given symbols from the current selection}
    {--enable : Enable the given selected symbols}
    {--disable : Disable the given selected symbols}
    {--list : Show the current selection}
    {--available : Show all active pairs}
    {--clear : Remove all selected pairs}
    {--refresh : Refresh the market list from Nobitex before continuing}')]
#[Description('Select the market pairs tracked for a user')]
class SelectUserPairs extends Command
{
    public function handle(MarketCatalog $catalog, UserPairService $service): int
    {
        $user = $this->resolveUser((string) $this->argument('user'));

        if ($user === null) {
            $this->error('User not found.');

            return self::FAILURE;
        }

        $symbols = (array) $this->argument('symbols');
        $add = (bool) $this->option('add');
        $remove = (bool) $this->option('remove');
        $enable = (bool) $this->option('enable');
        $disable = (bool) $this->option('disable');

        if ($add && $remove) {
            $this->error('The --add and --remove options cannot be used together.');

            return self::FAILURE;
        }

        if ($enable && $disable) {
            $this->error('The --enable and --disable options cannot be used together.');

            return self::FAILURE;
        }

        if ($this->option('refresh')) {
            try {
                $summary = $catalog->refresh();
            } catch (MarketApiException $exception) {
                $this->error($exception->getMessage());

                return self::FAILURE;
            }

            $this->info("Market list refreshed: {$summary['active']} active pairs.");
        }

        if ($this->option('list')) {
            $this->renderSelection($service, $catalog, $user);

            return self::SUCCESS;
        }

        if ($this->option('available')) {
            $this->renderAvailablePairs($catalog);

            return self::SUCCESS;
        }

        if ($this->option('clear')) {
            $pairs = $service->replace($user->id, []);

            $this->info('Selected pairs saved: '.count($pairs));
            $this->renderSelection($service, $catalog, $user);

            return self::SUCCESS;
        }

        $isReadOnly = ! $add && ! $remove && ! $enable && ! $disable;

        if ($isReadOnly && $symbols === []) {
            if (! $this->isInteractive()) {
                $this->renderSelection($service, $catalog, $user);

                return self::SUCCESS;
            }

            return $this->chooseInteractively($service, $catalog, $user);
        }

        if ($symbols === []) {
            $this->error('No pair symbols were given.');

            return self::FAILURE;
        }

        try {
            if ($remove) {
                $pairs = $service->remove($user->id, $symbols);
            } elseif ($add) {
                $pairs = $service->add($user->id, $symbols);
            } elseif ($enable || $disable) {
                $pairs = $service->setEnabled($user->id, $symbols, $enable);
            } else {
                $pairs = $service->replace($user->id, $symbols);
            }
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Selected pairs saved: '.count($pairs));
        $this->renderSelection($service, $catalog, $user);

        return self::SUCCESS;
    }

    protected function chooseInteractively(
        UserPairService $service,
        MarketCatalog $catalog,
        User $user,
    ): int {
        if (! $this->option('refresh')) {
            try {
                if ($catalog->refreshIfStale()) {
                    $this->info('Market list refreshed from Nobitex.');
                }
            } catch (MarketApiException $exception) {
                if (! $catalog->hasActiveMarkets()) {
                    $this->error($exception->getMessage());
                    $this->error('No cached market list is available. Run "php artisan nobitex:smp" first.');

                    return self::FAILURE;
                }

                $this->warn($exception->getMessage().' Using the cached market list.');
            }
        }

        $markets = $catalog->activeMarkets();

        if ($markets === []) {
            $this->error('No active pairs found. Run "php artisan nobitex:smp" first.');

            return self::FAILURE;
        }

        $this->renderSelection($service, $catalog, $user);

        $previous = $service->getSelectedSymbols($user->id, false);
        $selected = (new MarketSelectionPrompt($markets))->select($previous);

        try {
            $pairs = $service->replace($user->id, $selected);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Selected pairs saved: '.count($pairs));
        $this->renderSelection($service, $catalog, $user);

        return self::SUCCESS;
    }

    protected function isInteractive(): bool
    {
        if ($this->laravel->runningUnitTests()) {
            return false;
        }

        if (! $this->input->isInteractive()) {
            return false;
        }

        return defined('STDIN')
            && function_exists('stream_isatty')
            && @stream_isatty(STDIN);
    }

    protected function resolveUser(string $value): ?User
    {
        $value = trim($value);

        if ($value === '') {
            $value = trim((string) config('nobitex.markets.user_id', ''));
        }

        if ($value === '') {
            return null;
        }

        if (ctype_digit($value)) {
            return User::query()->find((int) $value);
        }

        return User::query()->where('email', $value)->first();
    }

    protected function renderSelection(
        UserPairService $service,
        MarketCatalog $catalog,
        User $user,
    ): void {
        $pairs = $service->getPairs($user->id);

        if ($pairs === []) {
            $this->warn("No pairs selected for user {$user->id}.");

            return;
        }

        $metadata = $catalog->marketsBySymbols(array_column($pairs, 'symbol'));

        $rows = array_map(function (array $pair) use ($metadata): array {
            $info = $metadata[$pair['symbol']] ?? null;

            return [
                $pair['symbol'],
                $info['base_symbol'] ?? '—',
                $info['quote_symbol'] ?? '—',
                $pair['enabled'] ? 'Enabled' : 'Disabled',
                $info === null
                    ? 'Unknown'
                    : (! $info['is_active'] ? 'Inactive' : ($info['is_closed'] ? 'Closed' : 'Open')),
            ];
        }, $pairs);

        $this->info('My Selected Pairs');

        $this->table(
            ['Symbol', 'Base', 'Quote', 'Selection', 'Market Status'],
            $rows
        );
    }

    protected function renderAvailablePairs(MarketCatalog $catalog): void
    {
        $pairs = $catalog->activeMarkets();

        if ($pairs === []) {
            $this->warn('No active pairs found. Run "php artisan nobitex:smp" first.');

            return;
        }

        $rows = array_map(fn (array $pair): array => [
            $pair['symbol'],
            $pair['base_symbol'] ?? '—',
            $pair['quote_symbol'] ?? '—',
            $pair['is_closed'] ? 'Closed' : 'Open',
        ], $pairs);

        $this->info('All Active Trading Pairs ('.count($rows).')');

        $this->table(
            ['Symbol', 'Base', 'Quote', 'Market Status'],
            $rows
        );
    }
}
