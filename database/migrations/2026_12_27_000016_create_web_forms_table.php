<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('web_forms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('token', 40)->unique();
            $table->boolean('is_active')->default(true);
            $table->string('name', 100);
            $table->string('title', 150);
            $table->text('intro')->nullable();
            $table->json('fields');
            $table->string('button', 40);
            $table->string('color', 7);
            $table->string('note')->nullable();
            $table->text('thanks');
            $table->string('source', 20);
            $table->foreignId('tag_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('creates_deal')->default(true);
            $table->json('assignees');
            // Siapa yang terakhir kebagian. Tanpa foreign key, karena hanya penanda giliran.
            $table->unsignedBigInteger('last_assignee_id')->nullable();
            $table->unsignedInteger('submissions_count')->default(0);
            $table->timestamp('last_submitted_at')->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('web_forms');
    }
};
