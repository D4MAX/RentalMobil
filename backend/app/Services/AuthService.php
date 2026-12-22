<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Mail\TautanAksi;
use App\Models\Akun;
use App\Models\Pelanggan;
use App\Models\PendaftaranTertunda;
use App\Models\TokenAkun;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthService
{
    /**
     * Daftar user baru. Akun BELUM dibuat: data form (kata sandi sudah di-hash) disimpan di pendaftaran_tertunda bersama hash
     * token verifikasi (VERIFIKASI_MENIT, bawaan 10 menit). Akun + pelanggan baru dibuat saat tautan diklik (verifikasiEmail).
     *
     * @return array{PendaftaranTertunda, bool} data tersimpan, dan apakah email verifikasi terkirim
     */
    public function register(array $data): array
    {
        $plain = Str::random(64);
        $jendela = now()->subMinutes((int) config('rental.daftar_ulang_tunggu_menit'));
        $emailDipakai = fn () => ValidationException::withMessages(['email' => ['Email sudah dipakai']]);

        try {
            $tertunda = DB::transaction(function () use ($data, $plain, $jendela, $emailDipakai) {
                $lama = Akun::where('email', $data['email'])->first();

                // Akun lama (alur sebelum pendaftaran_tertunda) belum terverifikasi, umurnya < 30 hari, dan sudah lewat jendela
                // tunggu: digantikan. Di dalam jendela pendaftaran ulang ditolak (422): kalau tidak, orang lain bisa memasang
                // kata sandinya sendiri, lalu pemilik email mengeklik tautan verifikasi yang tampak sah.
                if ($lama && $lama->role === 'user' && $lama->email_terverifikasi_at === null
                    && $lama->created_at->gt(now()->subDays(30)) && $lama->created_at->lte($jendela)) {
                    $lama->delete(); // pelanggan dan token ikut terhapus (cascade)
                } elseif ($lama) {
                    throw $emailDipakai();
                }

                // Padanan untuk data tertunda: di dalam jendela sejak didaftarkan datanya tidak bisa ditimpa (pemilik memakai
                // kirim ulang verifikasi); sesudahnya pendaftaran baru menggantikannya dengan data dan token baru.
                $tunda = PendaftaranTertunda::where('email', $data['email'])->first();
                if ($tunda && $tunda->created_at->gt($jendela)) {
                    throw $emailDipakai();
                }
                $tunda?->delete();

                return PendaftaranTertunda::create(Arr::only($data, ['email', 'nama', 'no_hp', 'provinsi', 'kota', 'password']) + [
                    'token_hash' => hash('sha256', $plain),
                    'kedaluwarsa_at' => now()->addMinutes((int) config('rental.verifikasi_menit')),
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            throw $emailDipakai(); // dua pendaftaran email sama bersamaan: yang kalah balapan
        }

        return [$tertunda, $this->kirimEmailVerifikasi($tertunda, $tertunda->nama, $plain)];
    }

    /** Token pendaftaran tertunda: akun terverifikasi dibuat dari datanya. Selain itu token akun lama (alur sebelumnya). */
    public function verifikasiEmail(string $token): void
    {
        try {
            DB::transaction(function () use ($token) {
                $tunda = PendaftaranTertunda::where('token_hash', hash('sha256', $token))->lockForUpdate()->first();
                if (! $tunda) {
                    $record = $this->cariTokenVerifikasi($token);
                    $record->update(['dipakai_at' => now()]);
                    $record->akun()->update(['email_terverifikasi_at' => now()]);

                    return;
                }
                if ($tunda->kedaluwarsa_at->lte(now())) {
                    throw new ApiException('Tautan sudah kedaluwarsa, minta tautan baru', 'TOKEN_KEDALUWARSA', 422);
                }

                $akun = Akun::create([
                    'email' => $tunda->email,
                    'password' => $tunda->password, // sudah hash; cast hashed tidak meng-hash ulang
                    'role' => 'user',
                    'email_terverifikasi_at' => now(),
                ]);
                Pelanggan::create(['id_akun' => $akun->id_akun] + $tunda->only(['nama', 'no_hp', 'provinsi', 'kota']));
                // Jejak token terpakai: klik kedua dijawab TOKEN_SUDAH_DIPAKAI, bukan "tidak valid"
                TokenAkun::create(['id_akun' => $akun->id_akun, 'jenis' => 'verifikasi_email', 'dipakai_at' => now()]
                    + $tunda->only(['token_hash', 'kedaluwarsa_at']));
                $tunda->delete();
            });
        } catch (UniqueConstraintViolationException) {
            throw new ApiException('Email sudah terdaftar, silakan masuk', 'EMAIL_SUDAH_TERDAFTAR', 409);
        }
    }

    public function kirimUlangVerifikasi(string $email): void
    {
        $akun = Akun::where('email', $email)->first();
        if ($akun?->email_terverifikasi_at) {
            throw new ApiException('Email sudah terverifikasi, silakan login', 'EMAIL_SUDAH_TERVERIFIKASI');
        }
        $tunda = $akun ? null : PendaftaranTertunda::where('email', $email)->first();
        if (! $akun && ! $tunda) {
            throw new ApiException('Email tidak terdaftar', 'EMAIL_TIDAK_TERDAFTAR', 404);
        }

        // Kirim dulu, baru ganti token: bila gagal terkirim, tautan lama tetap berlaku
        $plain = Str::random(64);
        if (! $this->kirimEmailVerifikasi($akun ?? $tunda, $akun ? $akun->pelanggan?->nama ?? $akun->nama : $tunda->nama, $plain)) {
            throw new ApiException('Email verifikasi gagal dikirim, coba lagi nanti', 'EMAIL_GAGAL_DIKIRIM', 503);
        }

        $token = ['token_hash' => hash('sha256', $plain), 'kedaluwarsa_at' => now()->addMinutes((int) config('rental.verifikasi_menit'))];
        if ($tunda) {
            $tunda->update($token); // data pendaftaran tetap

            return;
        }
        DB::transaction(function () use ($akun, $token) {
            TokenAkun::where('id_akun', $akun->id_akun)->where('jenis', 'verifikasi_email')
                ->whereNull('dipakai_at')->update(['dipakai_at' => now()]);
            TokenAkun::create(['id_akun' => $akun->id_akun, 'jenis' => 'verifikasi_email'] + $token);
        });
    }

    /** @return array{token: string, user: array} */
    public function login(string $email, string $password): array
    {
        $akun = Akun::where('email', $email)->first();

        if (! $akun || ! Hash::check($password, $akun->password)) {
            throw new ApiException('Email atau kata sandi salah', 'KREDENSIAL_SALAH', 401);
        }
        if (! $akun->aktif) {
            throw new ApiException('Akun tidak aktif', 'AKUN_NONAKTIF', 403);
        }
        if (! $akun->isAdmin() && $akun->email_terverifikasi_at === null) {
            throw new ApiException('Email belum diverifikasi', 'EMAIL_BELUM_TERVERIFIKASI', 403);
        }

        $token = $akun->createToken($akun->role, [$akun->role], now()->addMinutes($akun->masaTokenMenit()))->plainTextToken;

        return [
            'token' => $token,
            'user' => ['id' => $akun->id_akun, 'nama' => $akun->nama_tampil, 'role' => $akun->role, 'foto' => $akun->foto_url],
        ];
    }

    /** Token yang sedang dipakai tetap hidup; token lain milik akun ini dicabut. */
    public function gantiPassword(Akun $akun, string $passwordLama, string $passwordBaru): void
    {
        if (! Hash::check($passwordLama, $akun->password)) {
            throw ValidationException::withMessages(['password_lama' => ['Kata sandi lama salah']]);
        }

        DB::transaction(function () use ($akun, $passwordBaru) {
            $akun->update(['password' => $passwordBaru]);

            $aktif = $akun->currentAccessToken();
            $lain = $akun->tokens();
            if ($aktif instanceof PersonalAccessToken) {
                $lain->where('id', '!=', $aktif->getKey());
            }
            $lain->delete();
        });
    }

    /**
     * Ubah profil sendiri. User: kolom di tabel pelanggan; admin: nama di tabel akun. Email tidak pernah diubah di sini.
     * Foto (satu per akun, kolom akun.foto, disk publik): berkas baru mengganti yang lama, $hapusFoto mengosongkan, selain itu
     * foto lama tetap. Berkas lama dihapus dari disk hanya setelah transaksi berhasil; berkas baru dihapus bila transaksi gagal.
     *
     * @param  array<string,mixed>  $d  field teks hasil ProfilRequest::validated()
     */
    public function ubahProfil(Akun $akun, array $d, ?UploadedFile $foto = null, bool $hapusFoto = false): Akun
    {
        $baru = null;
        $lama = null;

        try {
            DB::transaction(function () use ($akun, $d, $foto, $hapusFoto, &$baru, &$lama) {
                if ($akun->isAdmin()) {
                    if ($kolom = Arr::only($d, ['nama'])) {
                        $akun->update($kolom);
                    }
                } elseif ($kolom = Arr::only($d, ['nama', 'no_hp', 'provinsi', 'kota'])) {
                    $akun->pelanggan()->update($kolom);
                }

                if ($foto || $hapusFoto) {
                    $lama = $akun->foto;
                    $baru = $foto ? $foto->store("profil/{$akun->id_akun}", 'public') : null;
                    $akun->update(['foto' => $baru]);
                }
            });
        } catch (\Throwable $e) {
            if ($baru) {
                Storage::disk('public')->delete($baru); // berkas yatim bila transaksi dibatalkan
            }
            throw $e;
        }

        if ($lama) {
            Storage::disk('public')->delete($lama);
        }

        return $akun->fresh('pelanggan');
    }

    /**
     * Lupa kata sandi. Tidak pernah memberi tahu apakah email terdaftar: email tidak dikenal atau akun nonaktif
     * hanya tidak mengirim apa-apa. Sesudah email terkirim, token lama akun dibatalkan dan token baru disimpan sebagai hash;
     * bila gagal terkirim, token lama tetap berlaku.
     */
    public function lupaPassword(string $email): void
    {
        $akun = Akun::where('email', $email)->where('aktif', true)->first();
        if (! $akun) {
            return;
        }

        $plain = Str::random(64);
        $menit = (int) config('rental.reset_menit');
        $url = config('rental.frontend_url').'/reset-password?token='.$plain.'&email='.urlencode($akun->email);
        try {
            Mail::to($akun->email)->send(new TautanAksi(
                'Atur ulang kata sandi akun '.config('mail.from.name'),
                'Kami menerima permintaan untuk mengatur ulang kata sandi akun Anda. Buka tautan di bawah untuk membuat kata sandi baru.',
                'Atur Ulang Kata Sandi',
                $url,
                $menit,
                $akun->pelanggan?->nama ?? $akun->nama,
                $plain,
            ));
        } catch (\Throwable $e) {
            // Jawaban tetap sama agar kegagalan kirim tidak membocorkan email terdaftar
            $this->catatGagalKirim('reset_password', $akun, $e);

            return;
        }

        DB::transaction(function () use ($akun, $plain, $menit) {
            TokenAkun::where('id_akun', $akun->id_akun)->where('jenis', 'reset_password')->delete();
            TokenAkun::create([
                'id_akun' => $akun->id_akun,
                'jenis' => 'reset_password',
                'token_hash' => hash('sha256', $plain),
                'kedaluwarsa_at' => now()->addMinutes($menit),
            ]);
        });
    }

    /**
     * Reset kata sandi dengan token. Berhasil: kata sandi baru, email dianggap terverifikasi
     * (token sampai ke kotak masuknya), semua token reset akun dihapus, dan SEMUA token Sanctum akun dicabut.
     */
    public function resetPassword(string $email, string $token, string $passwordBaru): void
    {
        DB::transaction(function () use ($email, $token, $passwordBaru) {
            $akun = Akun::where('email', $email)->where('aktif', true)->lockForUpdate()->first();
            $record = $akun ? TokenAkun::where('id_akun', $akun->id_akun)->where('jenis', 'reset_password')
                ->where('token_hash', hash('sha256', $token))->whereNull('dipakai_at')->lockForUpdate()->first() : null;

            if (! $record) {
                throw new ApiException('Token reset tidak valid', 'TOKEN_TIDAK_VALID', 422);
            }
            if ($record->kedaluwarsa_at->lte(now())) {
                throw new ApiException('Token reset sudah kedaluwarsa, minta token baru', 'TOKEN_KEDALUWARSA', 422);
            }

            $akun->update([
                'password' => $passwordBaru,
                'email_terverifikasi_at' => $akun->email_terverifikasi_at ?? now(),
            ]);
            TokenAkun::where('id_akun', $akun->id_akun)->where('jenis', 'reset_password')->delete();
            $akun->tokens()->delete();
        });
    }

    /** @return bool terkirim (diterima server email); gagal kirim dicatat di log, tidak melempar galat */
    private function kirimEmailVerifikasi(Akun|PendaftaranTertunda $penerima, ?string $nama, string $plain): bool
    {
        $url = config('rental.frontend_url').'/verifikasi-email?token='.$plain;
        $menit = (int) config('rental.verifikasi_menit');
        try {
            Mail::to($penerima->email)->send(new TautanAksi(
                'Verifikasi email akun '.config('mail.from.name'),
                'Terima kasih sudah mendaftar. Buka tautan di bawah untuk memverifikasi email dan mengaktifkan akun Anda.',
                'Verifikasi Email',
                $url,
                $menit,
                $nama,
            ));
        } catch (\Throwable $e) {
            $this->catatGagalKirim('verifikasi_email', $penerima, $e);

            return false;
        }

        return true;
    }

    /** Hanya pesan galat, bukan exception utuh: stacktrace bisa memuat potongan token dari argumen fungsi. */
    private function catatGagalKirim(string $jenis, Akun|PendaftaranTertunda $penerima, \Throwable $e): void
    {
        Log::error('Email gagal dikirim', [
            'jenis' => $jenis,
            $penerima->getKeyName() => $penerima->getKey(),
            'galat' => $e::class.': '.$e->getMessage(),
            'lokasi' => $e->getFile().':'.$e->getLine(),
        ]);
    }

    private function cariTokenVerifikasi(string $token): TokenAkun
    {
        $record = TokenAkun::where('token_hash', hash('sha256', $token))
            ->where('jenis', 'verifikasi_email')
            ->lockForUpdate()
            ->first();

        // dipakai_at juga terisi pada tautan yang diganti kirim ulang: selama akunnya belum terverifikasi, itu tautan mati biasa
        if ($record?->dipakai_at && $record->akun->email_terverifikasi_at) {
            throw new ApiException('Email sudah diverifikasi, silakan masuk', 'TOKEN_SUDAH_DIPAKAI', 422);
        }
        if (! $record || $record->dipakai_at) {
            throw new ApiException('Tautan tidak valid', 'TOKEN_TIDAK_VALID', 422);
        }
        if ($record->kedaluwarsa_at->lte(now())) {
            throw new ApiException('Tautan sudah kedaluwarsa, minta tautan baru', 'TOKEN_KEDALUWARSA', 422);
        }

        return $record;
    }
}
