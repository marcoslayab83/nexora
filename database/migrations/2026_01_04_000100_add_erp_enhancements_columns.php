<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('can_manage_inventory_movements')->default(false)->after('role');
        });

        Schema::table('sales', function (Blueprint $table): void {
            $table->timestamp('reversed_at')->nullable()->after('sold_at');
            $table->foreignId('reversed_by')->nullable()->after('reversed_at')->constrained('users')->nullOnDelete();
            $table->string('reversal_reason', 255)->nullable()->after('reversed_by');
        });

        Schema::table('inventory_movements', function (Blueprint $table): void {
            $table->string('reason_category', 50)->nullable()->index()->after('movement_type');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table): void {
            $table->dropColumn('reason_category');
        });

        Schema::table('sales', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('reversed_by');
            $table->dropColumn(['reversed_at', 'reversal_reason']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('can_manage_inventory_movements');
        });
    }
};
