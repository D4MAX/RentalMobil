<?php

namespace App\Console\Commands;

use App\Models\Akun;
use App\Models\Jaminan;
use App\Models\LogAktivitas;
use App\Models\Pembayaran;
use App\Models\PendaftaranTertunda;
use App\Models\Pemesanan;
use App\Models\Pengembalian;
use App\Models\Perawatan;
use App\Models\Review;
use App\Models\SerahTerima;
use App\Models\TokenAkun;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Khusus pengujian: hapus SATU akun pelanggan beserta seluruh datanya supaya emailnya bisa dipakai mendaftar lagi.
 * Pendaftaran tertunda (belum verifikasi) dengan email yang sama ikut terhapus. Tanpa --force hanya menampilkan apa yang akan terhapus. Hanya jalan bila RENTAL_IZINKAN_HAPUS_PELANGGAN=true.
 * Berkas: profil/{id_akun} (disk public) dan jaminan|serah-terima|pengembalian/{id_pemesanan} (disk local), sesuai tempat
 * aplikasi menyimpannya. Riwayat servis unit dari pesanan ini tetap ada (unit milik rental), tautan pesanan asalnya dikosongkan.
 */
class HapusPelanggan extends Command
{
    protected $signature = 'pelanggan:hapus {email : satu alamat email persis} {--force : benar-benar hapus (setelah konfirmasi)}';

    protected $description = 'Khusus pengujian: hapus satu akun pelanggan beserta seluruh datanya';

    public function handle(): int
    {
        if (! config('rental.izinkan_hapus_pelanggan')) {
            $this->error('Ditolak: set RENTAL_IZINKAN_HAPUS_PELANGGAN=true di .env untuk memakai perintah ini.');

            return self::FAILURE;
        }

        $email = trim((string) $this->argument('email'));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/[*%?,;\s]/', $email)) {
            $this->error('Ditolak: isi tepat satu alamat email (tanpa wildcard).');

            return self::FAILURE;
        }

        $akun = Akun::with('pelanggan')->where('email', $email)->first();
        $tertunda = PendaftaranTertunda::where('email', $email)->count();
        if (! $akun && $tertunda) {
            return $this->hapusTertunda($email);
        }
        if (! $akun) {
            $this->error("Ditolak: email {$email} tidak ditemukan.");

            return self::FAILURE;
        }
        if ($akun->isAdmin()) {
            $this->error('Ditolak: akun admin tidak boleh dihapus dengan perintah ini.');

            return self::FAILURE;
        }
        if (! $akun->pelanggan) {
            $this->error('Ditolak: akun ini bukan pelanggan.');

            return self::FAILURE;
        }

        $idPesanan = Pemesanan::where('id_pelanggan', $akun->pelanggan->id_pelanggan)->pluck('id_pemesanan')->all();
        if (Pemesanan::whereIn('id_pemesanan', $idPesanan)->where('status', 'berjalan')->exists()) {
            $this->error('Ditolak: akun masih punya pesanan berjalan (unit sedang dipakai).');

            return self::FAILURE;
        }
        if (Pembayaran::whereIn('id_pemesanan', $idPesanan)->whereNotNull('refund_cara')->where('refund_selesai', false)->exists()) {
            $this->error('Ditolak: akun masih punya refund yang menunggu (dana belum dikembalikan).');

            return self::FAILURE;
        }

        $berkas = $this->berkas($akun->id_akun, $idPesanan);
        $this->table(['Data', 'Jumlah'], [
            ['Akun', "#{$akun->id_akun} {$akun->email} ({$akun->pelanggan->nama})"],
            ['Pesanan', count($idPesanan)],
            ['Pembayaran', Pembayaran::whereIn('id_pemesanan', $idPesanan)->count()],
            ['Serah terima', SerahTerima::whereIn('id_pemesanan', $idPesanan)->count()],
            ['Jaminan', Jaminan::whereIn('id_pemesanan', $idPesanan)->count()],
            ['Pengembalian', Pengembalian::whereIn('id_pemesanan', $idPesanan)->count()],
            ['Review', Review::whereIn('id_pemesanan', $idPesanan)->count()],
            ['Token akun (verifikasi/reset)', TokenAkun::where('id_akun', $akun->id_akun)->count()],
            ['Token login', $akun->tokens()->count()],
            ['Pendaftaran tertunda', $tertunda],
            ['Berkas foto profil', count($berkas['public'])],
            ['Berkas jaminan/serah terima/pengembalian', count($berkas['local'])],
        ]);

        if (! $this->option('force')) {
            $this->info('Mode lihat saja: tidak ada yang diubah. Tambahkan --force untuk menghapus.');

            return self::SUCCESS;
        }

        if ($this->ask('Ketik ulang email untuk konfirmasi') !== $email) {
            $this->error('Batal: email konfirmasi tidak cocok. Tidak ada yang dihapus.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($akun, $idPesanan) {
            $idReview = Review::whereIn('id_pemesanan', $idPesanan)->pluck('id_review');
            Perawatan::whereIn('id_pemesanan_asal', $idPesanan)->update(['id_pemesanan_asal' => null]);
            Review::whereIn('id_pemesanan', $idPesanan)->delete();
            Pengembalian::whereIn('id_pemesanan', $idPesanan)->delete(); // kondisi, foto, biaya tambahan ikut (cascade)
            Jaminan::whereIn('id_pemesanan', $idPesanan)->delete();
            SerahTerima::whereIn('id_pemesanan', $idPesanan)->delete();
            Pembayaran::whereIn('id_pemesanan', $idPesanan)->delete();
            LogAktivitas::where(fn ($q) => $q->where('objek', 'pemesanan')->whereIn('id_objek', $idPesanan))
                ->orWhere(fn ($q) => $q->where('objek', 'review')->whereIn('id_objek', $idReview))->delete();
            Pemesanan::whereIn('id_pemesanan', $idPesanan)->delete();
            $akun->tokens()->delete(); // token login Sanctum tidak ber-FK, jadi tidak ikut cascade
            $akun->delete(); // pelanggan dan token_akun ikut (cascade)
            PendaftaranTertunda::where('email', $akun->email)->delete();
        });

        // Sesudah commit: bila transaksi gagal, berkas tetap ada bersama datanya
        Storage::disk('public')->deleteDirectory("profil/{$akun->id_akun}");
        foreach ($idPesanan as $id) {
            foreach (['jaminan', 'serah-terima', 'pengembalian'] as $folder) {
                Storage::disk('local')->deleteDirectory("{$folder}/{$id}");
            }
        }

        Log::warning('pelanggan:hapus: akun pelanggan dihapus', [
            'id_akun' => $akun->id_akun, 'email' => $akun->email, 'id_pemesanan' => $idPesanan,
            'berkas' => count($berkas['public']) + count($berkas['local']),
        ]);
        $this->info("Akun {$email} dan seluruh datanya dihapus. Email bisa dipakai mendaftar lagi.");

        return self::SUCCESS;
    }

    /** Email yang hanya ada di pendaftaran_tertunda (belum diverifikasi, belum jadi akun). */
    private function hapusTertunda(string $email): int
    {
        $this->table(['Data', 'Jumlah'], [['Akun', '-'], ['Pendaftaran tertunda (belum jadi akun)', 1]]);
        if (! $this->option('force')) {
            $this->info('Mode lihat saja: tidak ada yang diubah. Tambahkan --force untuk menghapus.');

            return self::SUCCESS;
        }
        if ($this->ask('Ketik ulang email untuk konfirmasi') !== $email) {
            $this->error('Batal: email konfirmasi tidak cocok. Tidak ada yang dihapus.');

            return self::FAILURE;
        }

        PendaftaranTertunda::where('email', $email)->delete();
        Log::warning('pelanggan:hapus: pendaftaran tertunda dihapus', ['email' => $email]);
        $this->info("Pendaftaran tertunda {$email} dihapus. Email bisa dipakai mendaftar lagi.");

        return self::SUCCESS;
    }

    /** @return array{public: string[], local: string[]} */
    private function berkas(int $idAkun, array $idPesanan): array
    {
        $local = [];
        foreach ($idPesanan as $id) {
            foreach (['jaminan', 'serah-terima', 'pengembalian'] as $folder) {
                array_push($local, ...Storage::disk('local')->allFiles("{$folder}/{$id}"));
            }
        }

        return ['public' => Storage::disk('public')->allFiles("profil/{$idAkun}"), 'local' => $local];
    }
}
