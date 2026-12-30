<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('terms_version', 20)->nullable();
            $table->timestamp('terms_accepted_at')->nullable();
        });

        Schema::table('workspaces', function (Blueprint $table) {
            $table->timestamp('delete_after')->nullable()->index();
            // Email, bukan foreign key: tetap menjadi bukti walau akunnya ikut dihapus.
            $table->string('deletion_requested_by')->nullable();
            $table->timestamp('erased_at')->nullable();
            $table->timestamp('guide_hidden_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropIndex(['delete_after']);
            $table->dropColumn(['delete_after', 'deletion_requested_by', 'erased_at', 'guide_hidden_at']);
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['terms_version', 'terms_accepted_at']));
    }
};
