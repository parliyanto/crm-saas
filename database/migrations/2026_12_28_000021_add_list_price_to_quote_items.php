<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quote_items', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            // Harga katalog saat barang dimasukkan. Kosong: barangnya tidak ada di katalog.
            $table->unsignedBigInteger('list_price')->nullable();
            $table->boolean('off_catalog')->default(true);
        });

        // Selisih harga satuan di bawah katalog, dijumlahkan dari semua barang.
        Schema::table('quotes', fn (Blueprint $table) => $table->unsignedBigInteger('price_cut')->default(0));

        // Barang di luar katalog yang ikut dilihat manajer saat persetujuan diminta.
        Schema::table('quote_approvals', fn (Blueprint $table) => $table->json('other_items')->nullable());

        Schema::table('workspaces', fn (Blueprint $table) => $table->boolean('approve_off_catalog')->default(false));
    }

    public function down(): void
    {
        Schema::table('workspaces', fn (Blueprint $table) => $table->dropColumn('approve_off_catalog'));
        Schema::table('quote_approvals', fn (Blueprint $table) => $table->dropColumn('other_items'));
        Schema::table('quotes', fn (Blueprint $table) => $table->dropColumn('price_cut'));
        Schema::table('quote_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_id');
            $table->dropColumn(['list_price', 'off_catalog']);
        });
    }
};
