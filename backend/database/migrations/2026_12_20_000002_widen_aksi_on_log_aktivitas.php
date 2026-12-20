<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Riwayat catatan admin menyimpan isi catatan (sampai 2000 karakter), lebih panjang dari VARCHAR(255).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('log_aktivitas', function (Blueprint $t) {
            $t->text('aksi')->change();
        });
    }

    public function down(): void
    {
        // Teks yang lebih dari 255 karakter dipotong agar kolom bisa dikecilkan lagi
        DB::statement('UPDATE log_aktivitas SET aksi = LEFT(aksi, 255) WHERE CHAR_LENGTH(aksi) > 255');
        Schema::table('log_aktivitas', function (Blueprint $t) {
            $t->string('aksi')->change();
        });
    }
};
