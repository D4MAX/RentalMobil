<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Thumbnail kartu katalog terpisah dari galeri (tipe_foto). Kosong = katalog memakai foto galeri pertama.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tipe_kendaraan', function (Blueprint $t) {
            $t->string('thumbnail_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tipe_kendaraan', function (Blueprint $t) {
            $t->dropColumn('thumbnail_path');
        });
    }
};
