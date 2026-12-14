<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Perpanjang sewa: pembayaran berjenis perpanjangan membawa jumlah hari tambahan (tambah_hari), diterapkan ke pesanan saat lunas.
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE pembayaran MODIFY jenis ENUM('sewa','tambahan','refund','perpanjangan') NOT NULL DEFAULT 'sewa'");
        Schema::table('pembayaran', function (Blueprint $t) {
            $t->unsignedSmallInteger('tambah_hari')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pembayaran', function (Blueprint $t) {
            $t->dropColumn('tambah_hari');
        });
        DB::statement("DELETE FROM pembayaran WHERE jenis = 'perpanjangan'");
        DB::statement("ALTER TABLE pembayaran MODIFY jenis ENUM('sewa','tambahan','refund') NOT NULL DEFAULT 'sewa'");
    }
};
