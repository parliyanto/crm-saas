<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_platform_owner')->default(false);
        });

        Schema::table('workspaces', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable()->index();
            $table->string('suspension_note')->nullable(); // hanya untuk pemilik, tidak ditampilkan ke pelanggan
        });

        Schema::table('memberships', function (Blueprint $table) {
            $table->timestamp('last_active_at')->nullable();
            $table->index(['workspace_id', 'last_active_at']);
        });
    }

    public function down(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->dropIndex(['workspace_id', 'last_active_at']);
            $table->dropColumn('last_active_at');
        });

        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropIndex(['suspended_at']);
            $table->dropColumn(['suspended_at', 'suspension_note']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_platform_owner');
        });
    }
};
