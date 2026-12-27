<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_active')->default(true);

            $table->string('trigger', 30);
            $table->foreignId('stage_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('wait_days')->nullable();
            $table->string('source', 20)->nullable();
            $table->unsignedBigInteger('min_value')->nullable();

            $table->string('action', 30);
            $table->string('title')->nullable();
            $table->string('activity_type', 20)->nullable();
            $table->unsignedSmallInteger('due_days')->nullable();
            $table->unsignedTinyInteger('due_hour')->nullable();
            $table->string('recipient', 20)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('target_stage_id')->nullable()->constrained('stages')->nullOnDelete();
            $table->foreignId('tag_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_id', 'trigger', 'is_active']);
        });

        Schema::create('automation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('automation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('deal_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('status', 10);
            $table->string('message')->nullable();
            $table->timestamp('created_at')->index();
            $table->index(['automation_id', 'deal_id', 'created_at']);
        });

        Schema::table('deals', function (Blueprint $table) {
            $table->timestamp('stage_changed_at')->nullable();
            $table->index(['workspace_id', 'stage_changed_at']);
        });

        // Perkiraan terbaik untuk deal lama, karena waktu pindah tahapnya belum pernah dicatat.
        DB::table('deals')->update(['stage_changed_at' => DB::raw('coalesce(closed_at, updated_at)')]);
    }

    public function down(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->dropIndex(['workspace_id', 'stage_changed_at']);
            $table->dropColumn('stage_changed_at');
        });
        Schema::dropIfExists('automation_runs');
        Schema::dropIfExists('automations');
    }
};
