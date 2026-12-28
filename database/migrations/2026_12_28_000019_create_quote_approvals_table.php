<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quote_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('quote_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason');
            // Angka saat diminta. Persetujuan hanya berlaku sampai angka ini.
            $table->unsignedBigInteger('subtotal');
            $table->unsignedBigInteger('discount');
            $table->string('status', 10);
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['quote_id', 'status']);
        });

        Schema::table('quotes', function (Blueprint $table) {
            // Terisi selama menunggu keputusan.
            $table->timestamp('approval_requested_at')->nullable();
            $table->index(['workspace_id', 'approval_requested_at']);
        });

        // Diskon terbesar (persen) yang boleh dikirim sales tanpa persetujuan. Kosong: tanpa batas.
        Schema::table('workspaces', fn (Blueprint $table) => $table->decimal('discount_limit', 5, 2)->nullable());
    }

    public function down(): void
    {
        Schema::table('workspaces', fn (Blueprint $table) => $table->dropColumn('discount_limit'));
        Schema::table('quotes', function (Blueprint $table) {
            $table->dropIndex(['workspace_id', 'approval_requested_at']);
            $table->dropColumn('approval_requested_at');
        });
        Schema::dropIfExists('quote_approvals');
    }
};
