<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pendaftaran yang belum memverifikasi email. Akun (akun + pelanggan) baru dibuat saat tautan verifikasi diklik.
 * Kata sandi disimpan sudah di-hash, token verifikasi disimpan sebagai sha256 (sama dengan token_akun).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pendaftaran_tertunda', function (Blueprint $t) {
            $t->id('id_pendaftaran');
            $t->string('email')->unique();
            $t->string('nama', 100);
            $t->string('no_hp', 20);
            $t->string('provinsi', 100);
            $t->string('kota', 100);
            $t->string('password');
            $t->string('token_hash', 64)->index();
            $t->timestamp('kedaluwarsa_at');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pendaftaran_tertunda');
    }
};
