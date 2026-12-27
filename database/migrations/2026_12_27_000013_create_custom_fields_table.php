<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['contacts', 'companies', 'deals'];

    public function up(): void
    {
        Schema::create('custom_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('entity', 20);
            $table->string('label', 60);
            $table->string('type', 20);
            $table->json('options')->nullable();
            $table->boolean('is_required')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['workspace_id', 'entity', 'label']);
        });

        foreach (self::TABLES as $name) {
            // jsonb: tipe json biasa tidak bisa dipakai bersama "distinct" di PostgreSQL.
            Schema::table($name, fn (Blueprint $table) => $table->jsonb('custom')->nullable());
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('custom'));
        }

        Schema::dropIfExists('custom_fields');
    }
};
