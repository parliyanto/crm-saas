<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->nullable()->unique()->constrained()->nullOnDelete(); // terisi setelah masa aktif diperpanjang
            $table->string('code', 50)->unique(); // order_id di Midtrans
            $table->string('mode', 10); // live, sandbox, atau demo
            $table->string('status', 20);
            $table->string('plan_name', 50); // nama dan harga saat dipesan, tidak ikut berubah
            $table->unsignedSmallInteger('months');
            $table->unsignedBigInteger('amount');
            $table->text('url')->nullable();
            $table->string('method', 50)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('problem')->nullable(); // untuk pemilik CRM
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_orders');
    }
};
