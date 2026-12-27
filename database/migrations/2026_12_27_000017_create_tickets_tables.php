<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject');
            $table->text('description')->nullable();
            $table->string('priority', 10);
            $table->string('status', 10);
            $table->text('resolution')->nullable();
            $table->jsonb('custom')->nullable();
            $table->timestamp('due_at');
            // Selama menunggu pelanggan, batas waktunya berhenti berjalan.
            $table->timestamp('waiting_since')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['workspace_id', 'number']);
            $table->index(['workspace_id', 'status', 'due_at']);
            $table->index(['workspace_id', 'owner_id', 'status']);
            $table->index(['status', 'reminded_at', 'due_at']);
        });

        Schema::create('ticket_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            // Dicatat sistem (misalnya ganti status), bukan ditulis orang.
            $table->boolean('is_event')->default(false);
            $table->timestamps();
        });

        Schema::table('workspaces', fn (Blueprint $table) => $table->json('ticket_hours')->nullable());
    }

    public function down(): void
    {
        Schema::table('workspaces', fn (Blueprint $table) => $table->dropColumn('ticket_hours'));
        Schema::dropIfExists('ticket_notes');
        Schema::dropIfExists('tickets');
    }
};
