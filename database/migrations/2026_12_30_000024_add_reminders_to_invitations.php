<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invitations', function (Blueprint $table) {
            // Dienkripsi. Pengingat memakai tautan yang sama, supaya tombol di email pertama tetap berlaku.
            $table->text('token')->nullable();
            $table->unsignedTinyInteger('reminders_sent')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('invitations', fn (Blueprint $table) => $table->dropColumn(['token', 'reminders_sent']));
    }
};
