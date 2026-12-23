<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tarif dengan sopir dipisah per transmisi, sama seperti lepas kunci. Kedua kolom diisi dari tarif lama (termasuk tipe di tempat sampah).
 * harga_sopir_per_hari sengaja dipertahankan sebagai cadangan: tidak lagi dibaca atau ditulis aplikasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tipe_kendaraan', function (Blueprint $t) {
            $t->unsignedBigInteger('harga_sopir_manual')->nullable()->after('harga_sopir_per_hari');
            $t->unsignedBigInteger('harga_sopir_matic')->nullable()->after('harga_sopir_manual');
        });
        DB::table('tipe_kendaraan')->update([
            'harga_sopir_manual' => DB::raw('harga_sopir_per_hari'), 'harga_sopir_matic' => DB::raw('harga_sopir_per_hari'),
        ]);
    }

    public function down(): void
    {
        // Kode lama membaca kolom ini: isi dari tarif terbaru supaya tipe baru dan tarif yang sudah diubah tidak hilang
        DB::table('tipe_kendaraan')->update(['harga_sopir_per_hari' => DB::raw('COALESCE(harga_sopir_manual, harga_sopir_matic)')]);
        Schema::table('tipe_kendaraan', fn (Blueprint $t) => $t->dropColumn(['harga_sopir_manual', 'harga_sopir_matic']));
    }
};
