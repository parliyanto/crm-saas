<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pipelines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 50);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['workspace_id', 'name']);
        });

        Schema::table('stages', fn (Blueprint $table) => $table->foreignId('pipeline_id')->nullable()->index()->constrained()->cascadeOnDelete());
        Schema::table('web_forms', fn (Blueprint $table) => $table->foreignId('pipeline_id')->nullable()->constrained()->nullOnDelete());

        // Tahap yang sudah ada menjadi pipeline pertama tiap perusahaan.
        DB::table('workspaces')->orderBy('id')->pluck('id')->each(function (int $workspaceId): void {
            $id = DB::table('pipelines')->insertGetId([
                'workspace_id' => $workspaceId, 'name' => 'Penjualan', 'position' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('stages')->where('workspace_id', $workspaceId)->update(['pipeline_id' => $id]);
        });
    }

    public function down(): void
    {
        Schema::table('web_forms', fn (Blueprint $table) => $table->dropConstrainedForeignId('pipeline_id'));
        Schema::table('stages', function (Blueprint $table) {
            $table->dropForeign(['pipeline_id']);
            $table->dropIndex(['pipeline_id']);
            $table->dropColumn('pipeline_id');
        });
        Schema::dropIfExists('pipelines');
    }
};
