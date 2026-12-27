<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Keadaan saat biaya naik paket dihitung. Kalau sudah berubah ketika dibayar, biayanya tidak berlaku lagi. */
    public function up(): void
    {
        Schema::table('payment_orders', function (Blueprint $table) {
            $table->foreignId('upgrade_from_plan_id')->nullable()->constrained('plans')->nullOnDelete();
            $table->date('upgrade_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payment_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('upgrade_from_plan_id');
            $table->dropColumn('upgrade_until');
        });
    }
};
