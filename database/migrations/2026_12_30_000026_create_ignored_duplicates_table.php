<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ignored_duplicates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->char('fingerprint', 40);
            $table->timestamps();
            $table->unique(['workspace_id', 'fingerprint']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ignored_duplicates');
    }
};
