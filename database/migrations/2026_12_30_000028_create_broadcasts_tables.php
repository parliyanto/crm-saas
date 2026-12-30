<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('broadcasts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // pembuatnya
            $table->string('name', 100);
            $table->string('template'); // "nama|bahasa"
            $table->text('body'); // isi template saat dibuat
            $table->json('values'); // isian template => sumbernya
            $table->json('audience'); // saringan penerima, untuk ditampilkan dan disalin
            $table->string('status', 20);
            $table->string('note', 500)->nullable(); // alasan berhenti atau menunggu
            $table->timestamp('next_at')->nullable(); // kapan boleh mengirim lagi
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'next_at']);
        });

        Schema::create('broadcast_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('broadcast_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('chat_message_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('phone', 30);
            $table->string('status', 20);
            $table->string('error')->nullable();
            $table->boolean('can_retry')->default(false); // gagal karena akun atau template, bukan karena orangnya
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamps();
            $table->unique(['broadcast_id', 'phone']);
            $table->index(['broadcast_id', 'status']);
            $table->index(['workspace_id', 'phone']);
            $table->index('contact_id');
        });

        // Dicatat per nomor, bukan per kontak, supaya tetap berlaku kalau kontaknya dobel, digabung, atau diimpor ulang.
        Schema::create('broadcast_opt_outs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('phone', 30);
            $table->string('reason', 20);
            $table->timestamps();
            $table->unique(['workspace_id', 'phone']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('broadcast_opt_outs');
        Schema::dropIfExists('broadcast_recipients');
        Schema::dropIfExists('broadcasts');
    }
};
