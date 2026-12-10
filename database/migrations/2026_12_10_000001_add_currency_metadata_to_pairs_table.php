<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pairs', function (Blueprint $table) {
            $table->string('base_symbol', 32)->nullable();
            $table->string('quote_symbol', 32)->nullable();
            $table->index(['is_active', 'is_closed']);
        });
    }

    public function down(): void
    {
        Schema::table('pairs', function (Blueprint $table) {
            $table->dropIndex(['is_active', 'is_closed']);
            $table->dropColumn(['base_symbol', 'quote_symbol']);
        });
    }
};
