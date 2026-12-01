<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_sessions', function (Blueprint $table): void {
            $table->decimal('saved_cash_bs', 14, 2)->default(0)->after('difference_usd');
            $table->decimal('saved_cash_usd', 14, 2)->default(0)->after('saved_cash_bs');
            $table->decimal('closing_exchange_rate_bs', 16, 6)->nullable()->after('saved_cash_usd');
        });
    }

    public function down(): void
    {
        Schema::table('cash_sessions', function (Blueprint $table): void {
            $table->dropColumn([
                'saved_cash_bs',
                'saved_cash_usd',
                'closing_exchange_rate_bs',
            ]);
        });
    }
};
