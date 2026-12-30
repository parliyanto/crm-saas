<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invitations', function (Blueprint $table) {
            $table->string('message', 500)->nullable();
        });

        Schema::create('invite_links', function (Blueprint $table) {
            $table->id();
            // Satu perusahaan paling banyak punya satu tautan.
            $table->foreignId('workspace_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('role', 20);
            // Dienkripsi supaya bisa disalin lagi; pencariannya memakai hash.
            $table->text('token');
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invite_links');
        Schema::table('invitations', fn (Blueprint $table) => $table->dropColumn('message'));
    }
};
