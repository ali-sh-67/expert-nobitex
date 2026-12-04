<?php

namespace App\Console\Commands;

use App\Models\Pairs;
use App\Models\User;
use App\Services\Nobitex\UserPairService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Laravel\Prompts\MultiSearchPrompt;

#[Signature('nobitex:select-pairs
    {user : User ID or email}
    {symbols?* : Pair symbols, for example BTCIRT ETHIRT}
    {--add : Add the given symbols to the current selection}
    {--remove : Remove the given symbols from the current selection}
    {--enable : Enable the given selected symbols}
    {--disable : Disable the given selected symbols}
    {--list : Show the current selection}
    {--available : Show all active pairs}')]
#[Description('Select the market pairs tracked for a user')]
class SelectUserPairs extends Command
{
    public function handle(UserPairService $service): int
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

        if ($this->option('list')) {
            $this->renderSelection($service, $user);

            return self::SUCCESS;
        }

        if ($this->option('available')) {
            $this->renderAvailablePairs();

            return self::SUCCESS;
        }

        $isReadOnly = ! $add && ! $remove && ! $enable && ! $disable;

        if ($isReadOnly && $symbols === []) {
            if (! $this->isInteractive()) {
                $this->renderSelection($service, $user);

                return self::SUCCESS;
            }

            return $this->chooseInteractively($service, $user);
        }

        if ($symbols === []) {
            $this->error('No pair symbols were given.');

            return self::FAILURE;
        }

        try {
            if ($remove) {
                $service->remove($user->id, $symbols);
            } elseif ($add) {
                $service->add($user->id, $symbols);
            } elseif ($enable || $disable) {
                $service->setEnabled($user->id, $symbols, $enable);
            } else {
                $service->replace($user->id, $symbols);
            }
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->renderSelection($service, $user);

        return self::SUCCESS;
    }

    protected function chooseInteractively(UserPairService $service, User $user): int
    {
        $activePairs = Pairs::query()
            ->where('is_active', true)
            ->orderBy('symbol')
            ->get();

        if ($activePairs->isEmpty()) {
            $this->error('No active pairs found. Run "php artisan nobitex:smp" first.');

            return self::FAILURE;
        }

        $activeSymbols = $activePairs->pluck('symbol')->all();

        $current = array_filter(
            $service->getPairs($user->id),
            fn (array $pair): bool => in_array($pair['symbol'], $activeSymbols, true)
        );

        $prompt = new MultiSearchPrompt(
            label: 'ارزهای من',
            options: fn (string $query): array => $this->pairOptions($activePairs, $query),
            placeholder: 'جستجوی نماد...',
            scroll: 10,
            required: false,
            hint: 'با Space انتخاب یا حذف کنید و با Enter تأیید کنید.',
        );

        $prompt->values = [];

        foreach ($current as $pair) {
            $prompt->values[$pair['symbol']] = $pair['symbol'];
        }

        try {
            $selected = $prompt->prompt();

            $service->replace($user->id, $selected);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->renderSelection($service, $user);

        return self::SUCCESS;
    }

    /**
     * @param  Collection<int, Pairs>  $pairs
     * @return array<string, string>
     */
    protected function pairOptions($pairs, string $query): array
    {
        $query = strtoupper(trim($query));
        $options = [];

        foreach ($pairs as $pair) {
            if ($query !== '' && ! str_contains($pair->symbol, $query)) {
                continue;
            }

            $options[$pair->symbol] = $pair->symbol
                .($pair->is_closed ? ' (بسته)' : '');
        }

        return $options;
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
            return null;
        }

        if (ctype_digit($value)) {
            return User::query()->find((int) $value);
        }

        return User::query()->where('email', $value)->first();
    }

    protected function renderSelection(UserPairService $service, User $user): void
    {
        $pairs = $service->getPairs($user->id);

        if ($pairs === []) {
            $this->warn("No pairs selected for user {$user->id}.");

            return;
        }

        $metadata = Pairs::query()
            ->whereIn('symbol', array_column($pairs, 'symbol'))
            ->get()
            ->keyBy('symbol');

        $rows = array_map(function (array $pair) use ($metadata): array {
            $info = $metadata->get($pair['symbol']);

            return [
                $pair['symbol'],
                $pair['enabled'] ? 'فعال' : 'غیرفعال',
                $info === null ? 'نامشخص' : ((bool) $info->is_closed ? 'بسته' : 'باز'),
            ];
        }, $pairs);

        $this->info('ارزهای من');

        $this->table(['نماد', 'انتخاب', 'وضعیت بازار'], $rows);
    }

    protected function renderAvailablePairs(): void
    {
        $pairs = Pairs::query()
            ->where('is_active', true)
            ->orderBy('symbol')
            ->get();

        if ($pairs->isEmpty()) {
            $this->warn('No active pairs found. Run "php artisan nobitex:smp" first.');

            return;
        }

        $rows = $pairs
            ->map(fn (Pairs $pair): array => [
                $pair->symbol,
                $pair->is_closed ? 'بسته' : 'باز',
            ])
            ->all();

        $this->info('همه جفت‌ارزهای فعال');

        $this->table(['نماد', 'وضعیت بازار'], $rows);
    }
}
