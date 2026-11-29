<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_orders', function (Blueprint $table): void {
            $table->timestamp('delivery_quote_requested_at')->nullable()->after('delivery_fee_usd');
            $table->timestamp('delivery_quote_received_at')->nullable()->after('delivery_quote_requested_at');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_orders', function (Blueprint $table): void {
            $table->dropColumn(['delivery_quote_requested_at', 'delivery_quote_received_at']);
        });
    }
};
