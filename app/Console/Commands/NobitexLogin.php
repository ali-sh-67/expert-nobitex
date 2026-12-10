<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class NobitexLogin extends Command
{
    protected $signature = 'nobitex:login';

    protected $description = 'Login or register using Iranian national code';

    public function handle(): int
    {
        $this->info('NOBITEX TRADING BOT');
        $this->newLine();

        $nationalCode = trim(
            $this->ask('Enter your national code')
        );

        if (! $this->isValidNationalCode($nationalCode)) {
            $this->error('Invalid national code.');
            return self::FAILURE;
        }

        $user = User::where('national_code', $nationalCode)->first();

        if ($user) {
            $this->newLine();
            $this->info('You are successfully logged in.');
            $this->line("User ID: {$user->id}");

            return self::SUCCESS;
        }

        $user = User::create([
            'national_code' => $nationalCode,
        ]);

        $this->newLine();
        $this->info('Registration completed successfully.');
        $this->line("User ID: {$user->id}");

        return self::SUCCESS;
    }

    private function isValidNationalCode(string $code): bool
    {
        if (! preg_match('/^\d{10}$/', $code)) {
            return false;
        }

        if (preg_match('/^(\d)\1{9}$/', $code)) {
            return false;
        }

        $sum = 0;

        for ($i = 0; $i < 9; $i++) {
            $sum += (int) $code[$i] * (10 - $i);
        }

        $remainder = $sum % 11;
        $checkDigit = (int) $code[9];

        return $remainder < 2
            ? $checkDigit === $remainder
            : $checkDigit === 11 - $remainder;
    }
}
