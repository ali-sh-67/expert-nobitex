<?php

use App\Support\MarketSymbol;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_pair_selections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('symbol', 64);
            $table->boolean('enabled')->default(true);
            $table->timestamps();

            $table->unique(['user_id', 'symbol']);
            $table->index(['user_id', 'enabled']);
        });

        $this->migrateLegacySelections();
    }

    public function down(): void
    {
        Schema::dropIfExists('user_pair_selections');
    }

    /**
     * Copy the previous JSON selection into the normalized table so current
     * installations keep their choices after upgrading.
     */
    private function migrateLegacySelections(): void
    {
        if (! Schema::hasTable('user_pairs')) {
            return;
        }

        $now = now();
        $records = DB::table('user_pairs')
            ->select(['user_id', 'setting'])
            ->orderBy('id')
            ->get();

        foreach ($records as $record) {
            $setting = is_string($record->setting)
                ? json_decode($record->setting, true)
                : $record->setting;

            $pairs = is_array($setting) ? ($setting['pairs'] ?? []) : [];

            if (! is_array($pairs)) {
                continue;
            }

            $rows = [];

            foreach ($pairs as $pair) {
                $symbol = is_string($pair)
                    ? $pair
                    : (is_array($pair) ? ($pair['symbol'] ?? null) : null);

                if (! is_string($symbol)) {
                    continue;
                }

                $normalized = MarketSymbol::normalize($symbol);

                if ($normalized === null) {
                    continue;
                }

                $rows[$normalized] = [
                    'user_id' => $record->user_id,
                    'symbol' => $normalized,
                    'enabled' => is_array($pair) ? (bool) ($pair['enabled'] ?? true) : true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($rows !== []) {
                DB::table('user_pair_selections')->insertOrIgnore(array_values($rows));
            }
        }
    }
};
