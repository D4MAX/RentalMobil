<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Data form pendaftaran yang menunggu verifikasi email; dipindah ke akun + pelanggan saat tautan diklik. */
class PendaftaranTertunda extends Model
{
    protected $table = 'pendaftaran_tertunda';
    protected $primaryKey = 'id_pendaftaran';
    protected $guarded = [];
    protected $hidden = ['password', 'token_hash'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'kedaluwarsa_at' => 'datetime'];
    }
}
