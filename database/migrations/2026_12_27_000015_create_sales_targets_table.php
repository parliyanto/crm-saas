<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Peluang untuk tahap bawaan; ditulis di sini supaya migrasi tidak ikut berubah kalau modelnya berubah. */
    private const DEFAULTS = ['Prospek Baru' => 10, 'Dihubungi' => 25, 'Penawaran' => 50, 'Negosiasi' => 75];

    public function up(): void
    {
        Schema::create('sales_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('month', 7); // contoh: 2026-12
            $table->unsignedBigInteger('amount');
            $table->timestamps();
            $table->unique(['workspace_id', 'month', 'user_id']);
        });

        Schema::table('stages', fn (Blueprint $table) => $table->unsignedTinyInteger('probability')->nullable());

        // Tahap buatan sendiri diperkirakan dari urutannya: makin ke kanan, makin besar peluangnya.
        DB::table('stages')->where('type', 'open')->orderBy('workspace_id')->orderBy('position')->get()
            ->groupBy('workspace_id')
            ->each(fn ($stages) => $stages->values()->each(fn (object $stage, int $index) => DB::table('stages')
                ->where('id', $stage->id)
                ->update(['probability' => self::DEFAULTS[$stage->name] ?? (int) (round(75 * ($index + 1) / $stages->count() / 5) * 5)])));

        Schema::table('deals', fn (Blueprint $table) => $table->index(['workspace_id', 'expected_close_date']));
    }

    public function down(): void
    {
        Schema::table('deals', fn (Blueprint $table) => $table->dropIndex(['workspace_id', 'expected_close_date']));
        Schema::table('stages', fn (Blueprint $table) => $table->dropColumn('probability'));
        Schema::dropIfExists('sales_targets');
    }
};
