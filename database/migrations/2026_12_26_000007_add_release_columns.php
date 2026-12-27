<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Keduanya terenkripsi dengan APP_KEY.
        Schema::table('users', function (Blueprint $table) {
            $table->text('app_authentication_secret')->nullable();
            $table->text('app_authentication_recovery_codes')->nullable();
        });

        Schema::table('workspaces', function (Blueprint $table) {
            $table->string('billing_notice', 40)->nullable(); // email jatuh tempo terakhir, contoh: "2026-12-31:week"
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['app_authentication_secret', 'app_authentication_recovery_codes']));
        Schema::table('workspaces', fn (Blueprint $table) => $table->dropColumn('billing_notice'));
    }
};
