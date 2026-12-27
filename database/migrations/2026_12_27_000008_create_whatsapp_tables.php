<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('phone_number_id', 50);
            $table->string('business_account_id', 50);
            $table->text('access_token'); // terenkripsi
            $table->text('app_secret'); // terenkripsi
            $table->string('webhook_token', 40)->unique();
            $table->string('verify_token', 40);
            $table->string('display_phone', 40)->nullable();
            $table->string('verified_name')->nullable();
            $table->timestamp('verified_at')->nullable(); // Meta berhasil membuka alamat webhook
            $table->timestamp('received_at')->nullable(); // kiriman terakhir yang sah
            $table->timestamp('rejected_at')->nullable(); // kiriman dengan tanda tangan salah
            $table->string('token_error')->nullable();
            $table->timestamps();
        });

        Schema::create('chats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->string('wa_id', 30)->nullable(); // nomor tanpa +, kosong kalau pelanggan menyembunyikannya
            $table->string('wa_user_id')->nullable(); // ID pengguna dari Meta (BSUID)
            $table->string('profile_name')->nullable();
            $table->string('preview')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('last_incoming_at')->nullable();
            $table->timestamp('awaiting_since')->nullable(); // menunggu balasan sejak
            $table->timestamps();
            $table->unique(['workspace_id', 'wa_id']);
            $table->unique(['workspace_id', 'wa_user_id']);
            $table->index(['workspace_id', 'last_message_at']);
            $table->index(['workspace_id', 'awaiting_since']);
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('chat_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // pengirim dari tim
            $table->string('wa_message_id');
            $table->string('type', 20)->default('text');
            $table->string('status', 20);
            $table->text('body')->nullable();
            $table->string('error')->nullable();
            $table->string('media_id')->nullable();
            $table->string('media_mime', 100)->nullable();
            $table->string('media_name')->nullable();
            $table->string('media_path')->nullable();
            $table->timestamp('sent_at');
            $table->timestamps();
            $table->unique(['workspace_id', 'wa_message_id']);
            $table->index(['chat_id', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chats');
        Schema::dropIfExists('whatsapp_connections');
    }
};
