<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->string('description')->nullable();
            $table->unsignedBigInteger('price'); // rupiah per bulan
            $table->unsignedInteger('max_users')->nullable(); // kosong berarti tanpa batas
            $table->boolean('is_active')->default(true); // yang tidak aktif tidak ditawarkan lagi
            $table->timestamps();
        });

        // Titik awal; harga dan batasnya diubah di panel pemilik.
        DB::table('plans')->insert(array_map(
            fn (array $plan): array => [...$plan, 'created_at' => now(), 'updated_at' => now()],
            [
                ['name' => 'Dasar', 'description' => 'Untuk tim kecil', 'price' => 149_000, 'max_users' => 5],
                ['name' => 'Bisnis', 'description' => 'Untuk tim yang berkembang', 'price' => 349_000, 'max_users' => 20],
            ],
        ));

        Schema::table('workspaces', function (Blueprint $table) {
            $table->foreignId('plan_id')->nullable()->constrained()->restrictOnDelete(); // kosong berarti masa coba
            $table->date('active_until')->nullable()->index(); // hari terakhir, termasuk; kosong berarti tanpa batas
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('plan_name', 50); // nama dan harga saat dibayar, tidak ikut berubah
            $table->unsignedBigInteger('amount');
            $table->unsignedSmallInteger('months');
            $table->date('paid_on')->index();
            $table->date('period_start');
            $table->date('period_end');
            $table->string('note')->nullable();
            // Keadaan sebelum pembayaran, untuk membatalkan salah catat.
            $table->foreignId('previous_plan_id')->nullable()->constrained('plans')->nullOnDelete();
            $table->date('previous_active_until')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'paid_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');

        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropIndex(['active_until']);
            $table->dropConstrainedForeignId('plan_id');
            $table->dropColumn('active_until');
        });

        Schema::dropIfExists('plans');
    }
};
