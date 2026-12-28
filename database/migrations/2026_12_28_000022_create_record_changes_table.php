<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('record_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('subject_type', 20);
            $table->unsignedBigInteger('subject_id');
            // Nama saat itu, supaya tetap terbaca setelah datanya diganti nama atau dihapus.
            $table->string('subject_name');
            $table->string('event', 10);
            // Kosong kalau yang mengubah bukan anggota, misalnya otomatisasi atau API.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 100)->nullable();
            // kolom => {label, from, to}, berupa teks yang siap dibaca.
            $table->json('diff')->nullable();
            $table->timestamp('created_at');
            $table->index(['workspace_id', 'subject_type', 'subject_id', 'id']);
            $table->index(['workspace_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('record_changes');
    }
};
