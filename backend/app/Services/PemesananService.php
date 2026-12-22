<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Akun;
use App\Models\LogAktivitas;
use App\Models\Pelanggan;
use App\Models\Pembayaran;
use App\Models\Pemesanan;
use App\Models\Pengaturan;
use App\Models\Review;
use App\Models\TipeKendaraan;
use App\Services\Pembayaran\PembayaranGateway;
use App\Services\Pembayaran\TransaksiPembayaran;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class PemesananService
{
    public function __construct(
        private KetersediaanService $ketersediaan,
        private PembayaranGateway $gateway,
    ) {}

    /**
     * POST /pemesanan (Spek API bagian 6 dan 12).
     *
     * Transaksi database hanya memeriksa dan menyimpan (pesanan + baris pembayaran "menunggu") lalu commit, sehingga
     * kunci tipe tidak tertahan oleh jaringan. Tagihan Midtrans diminta SESUDAH commit; bila gagal, pesanan dibatalkan,
     * unit dilepas, dan balasannya 502 PEMBAYARAN_GAGAL.
     *
     * @return array<string,mixed> isi "data" respons 201
     */
    public function buat(Akun $akun, Pelanggan $pelanggan, array $d): array
    {
        $mulai = CarbonImmutable::parse($d['tgl_mulai'])->toDateString();
        $kembali = CarbonImmutable::parse($mulai)->addDays($d['durasi'] - 1)->toDateString();
        $sopir = $d['jenis_sewa'] === 'dengan_sopir';

        [$pemesanan, $bayar] = DB::transaction(function () use ($akun, $pelanggan, $d, $mulai, $kembali, $sopir) {
            // 1. Ambil SEMUA kunci lebih dulu, urutan tetap (pelanggan, sopir, tipe) agar tidak buntu.
            //    Pembacaan biasa baru boleh sesudah kunci tipe terpegang: pada REPEATABLE READ (MySQL) snapshot
            //    dibuat saat pembacaan biasa pertama, dan snapshot lama tidak melihat pesanan yang baru commit.
            Pelanggan::query()->whereKey($pelanggan->id_pelanggan)->lockForUpdate()->first();
            if ($sopir) {
                // Sopir dipakai bersama semua tipe, jadi kunci tipe saja tidak cukup
                Pengaturan::query()->whereKey('jumlah_sopir')->lockForUpdate()->first();
            }
            $tipe = TipeKendaraan::query()->lockForUpdate()->findOrFail($d['id_tipe']);

            $tarif = $this->tarifPerHari($tipe, $d);
            if ($d['durasi'] > config('rental.maks_durasi')) {
                throw new ApiException('Durasi sewa maksimal '.config('rental.maks_durasi').' hari', 'DURASI_MELEBIHI_BATAS', 422);
            }
            $this->periksaBatasBiaya($tarif * $d['durasi']);

            // 2. Urutan pemeriksaan menurut spek: tagihan lama, pesanan menunggu, unit, sopir
            $adaTagihan = Pembayaran::query()
                ->where('jenis', 'tambahan')->where('status', 'menunggu')
                ->whereHas('pemesanan', fn ($q) => $q->where('id_pelanggan', $pelanggan->id_pelanggan))
                ->exists();
            if ($adaTagihan) {
                throw new ApiException('Anda masih punya tagihan tambahan yang belum lunas', 'TAGIHAN_BELUM_LUNAS');
            }

            $adaMenunggu = Pemesanan::query()
                ->where('id_pelanggan', $pelanggan->id_pelanggan)
                ->where('status', 'menunggu_pembayaran')->where('batas_pembayaran', '>', now())
                ->exists();
            if ($adaMenunggu) {
                throw new ApiException('Selesaikan atau batalkan pesanan yang menunggu pembayaran lebih dulu', 'PESANAN_MENUNGGU_ADA');
            }

            $this->periksaUnit($mulai, $kembali, $tipe->id_tipe, $sopir ? null : $d['transmisi'], 'untuk tanggal ini');

            if ($sopir) {
                $sisaSopir = $this->ketersediaan->sisaSopir($mulai, $kembali);
                if ($sisaSopir !== null && $sisaSopir < 1) {
                    throw new ApiException('Sopir tidak tersedia pada tanggal tersebut', 'SOPIR_TIDAK_TERSEDIA');
                }
            }

            // 3. Simpan pesanan dan baris pembayaran (menunggu); tagihan Midtrans menyusul setelah commit
            $total = $tarif * $d['durasi'];
            $pemesanan = Pemesanan::create([
                'id_pelanggan' => $pelanggan->id_pelanggan,
                'id_tipe' => $tipe->id_tipe,
                'jenis_sewa' => $d['jenis_sewa'],
                'transmisi' => $sopir ? null : $d['transmisi'],
                'tgl_pesan' => now()->toDateString(),
                'tgl_mulai' => $mulai,
                'durasi' => $d['durasi'],
                'tgl_kembali' => $kembali,
                'metode_ambil' => $sopir ? null : $d['metode_ambil'],
                'jam_serah' => $d['jam_serah'],
                'lokasi_jemput' => $sopir || $d['metode_ambil'] === 'diantar' ? $d['lokasi_jemput'] : null,
                'tujuan' => $sopir ? $d['tujuan'] : null,
                'domisili' => $this->domisili($pelanggan),
                'catatan' => $d['catatan'] ?? null,
                'setuju_syarat' => true,
                'total_biaya' => $total,
                'status' => 'menunggu_pembayaran',
                'batas_pembayaran' => now()->addMinutes(config('rental.batas_bayar_menit')),
            ]);

            $bayar = Pembayaran::create([
                'id_pemesanan' => $pemesanan->id_pemesanan,
                'jenis' => 'sewa',
                'jumlah' => $total,
                'order_id_midtrans' => self::orderIdMidtrans($pemesanan->nomor, 1),
                'status' => 'menunggu',
            ]);

            LogAktivitas::catat('Pesanan dibuat', $akun, 'pemesanan', $pemesanan->id_pemesanan);

            return [$pemesanan, $bayar];
        });

        // Di luar transaksi: gagal berarti pesanan dibatalkan dan unit dilepas
        try {
            $transaksi = $this->minta($akun, $pelanggan, $pemesanan, $bayar);
        } catch (Throwable $e) {
            report($e);
            $this->batalkanOtomatis($pemesanan->id_pemesanan, 'pembayaran_gagal', 'Pesanan dibatalkan: tagihan pembayaran gagal dibuat');
            throw $e instanceof ApiException ? $e : new ApiException('Tagihan pembayaran gagal dibuat, coba lagi', 'PEMBAYARAN_GAGAL', 502);
        }

        return [
            'id' => $pemesanan->id_pemesanan,
            'nomor' => $pemesanan->nomor,
            'status' => $pemesanan->status,
            'tgl_mulai' => $mulai,
            'durasi' => $pemesanan->durasi,
            'tgl_kembali' => $kembali,
            'total_biaya' => $pemesanan->total_biaya,
            'batas_pembayaran' => $pemesanan->batas_pembayaran->toIso8601String(),
            'midtrans' => ['snap_token' => $transaksi->snapToken, 'kode_pembayaran' => Pembayaran::kodeDari($transaksi->orderId)],
        ];
    }

    /**
     * POST /pemesanan/{id}/pembayaran: snap token baru ("Bayar sekarang"). Tiap percobaan punya order_id sendiri
     * (PSN-0015-2, -3, ...) dan baris pembayaran sendiri; notifikasi dari token mana pun tetap dikenali.
     */
    public function bayarLagi(Akun $akun, Pelanggan $pelanggan, int $id): array
    {
        [$pemesanan, $bayar] = DB::transaction(function () use ($pelanggan, $id) {
            $pemesanan = $this->milikLocked($pelanggan, $id);

            $kedaluwarsa = $pemesanan->status === 'menunggu_pembayaran'
                ? $pemesanan->batas_pembayaran->lte(now())
                : ($pemesanan->status === 'dibatalkan' && $pemesanan->alasan_pembatalan === 'kedaluwarsa');
            if ($kedaluwarsa) {
                throw new ApiException('Batas pembayaran 1 jam sudah lewat', 'PEMBAYARAN_KEDALUWARSA');
            }
            if ($pemesanan->status !== 'menunggu_pembayaran') {
                throw new ApiException('Status pesanan tidak valid untuk pembayaran', 'STATUS_TIDAK_VALID');
            }
            // Unit transmisi itu bisa saja dinonaktifkan admin selama pesanan menunggu; pesanan ini sendiri tidak dihitung
            if ($pemesanan->transmisi) {
                TipeKendaraan::query()->lockForUpdate()->find($pemesanan->id_tipe);
                $this->periksaUnit($pemesanan->tgl_mulai->toDateString(), $pemesanan->tgl_kembali->toDateString(),
                    $pemesanan->id_tipe, $pemesanan->transmisi, 'untuk tanggal pesanan ini',
                    'silakan buat pesanan baru dengan transmisi atau tanggal lain', $pemesanan->id_pemesanan);
            }

            $urut = Pembayaran::where('id_pemesanan', $pemesanan->id_pemesanan)->where('jenis', 'sewa')->count() + 1;
            $bayar = Pembayaran::create([
                'id_pemesanan' => $pemesanan->id_pemesanan,
                'jenis' => 'sewa',
                'jumlah' => $pemesanan->total_biaya,
                'order_id_midtrans' => self::orderIdMidtrans($pemesanan->nomor, $urut),
                'status' => 'menunggu',
            ]);

            return [$pemesanan, $bayar];
        });

        try {
            $transaksi = $this->minta($akun, $pelanggan, $pemesanan, $bayar);
        } catch (Throwable $e) {
            report($e);
            $bayar->update(['status' => 'gagal']); // pesanan tetap menunggu; user boleh mencoba lagi
            throw $e instanceof ApiException ? $e : new ApiException('Tagihan pembayaran gagal dibuat, coba lagi', 'PEMBAYARAN_GAGAL', 502);
        }

        return [
            'snap_token' => $transaksi->snapToken,
            'batas_pembayaran' => $pemesanan->batas_pembayaran->toIso8601String(),
        ];
    }

    /**
     * POST /pemesanan/{id}/perpanjang: tambah hari pada pesanan berjalan milik sendiri. Hanya membuat tagihan; tgl_kembali
     * dan total_biaya baru berubah saat webhook settlement (MidtransWebhookService::perpanjanganLunas).
     * Tarif harian = tarif saat pesanan dibuat (total_biaya / durasi, keduanya ikut bertambah tiap perpanjangan).
     */
    public function perpanjang(Akun $akun, Pelanggan $pelanggan, int $id, int $tambahHari): array
    {
        [$pemesanan, $bayar] = DB::transaction(function () use ($akun, $pelanggan, $id, $tambahHari) {
            $pemesanan = $this->milikLocked($pelanggan, $id);
            if ($pemesanan->status !== 'berjalan') {
                throw new ApiException('Hanya pesanan yang sedang berjalan yang bisa diperpanjang', 'STATUS_TIDAK_VALID');
            }
            if (Pembayaran::where('id_pemesanan', $id)->perpanjanganMenunggu()->exists()) {
                throw new ApiException('Masih ada perpanjangan yang menunggu pembayaran', 'PERPANJANGAN_MENUNGGU');
            }

            // Kunci seperti pemesanan baru: sopir (bila perlu), lalu tipe; pembacaan biasa baru sesudahnya
            if ($pemesanan->jenis_sewa === 'dengan_sopir') {
                Pengaturan::query()->whereKey('jumlah_sopir')->lockForUpdate()->first();
            }
            TipeKendaraan::query()->lockForUpdate()->findOrFail($pemesanan->id_tipe);

            $this->periksaJatahPerpanjangan($pemesanan, $tambahHari);
            $this->periksaBatasBiaya($pemesanan->tarifPerHari() * $tambahHari);

            $bayar = Pembayaran::create([
                'id_pemesanan' => $id,
                'jenis' => 'perpanjangan',
                'jumlah' => $pemesanan->tarifPerHari() * $tambahHari,
                'tambah_hari' => $tambahHari,
                'order_id_midtrans' => self::orderIdMidtrans($pemesanan->nomor, $this->urutBayar($id)),
                'status' => 'menunggu',
            ]);
            LogAktivitas::catat("Pelanggan meminta perpanjangan {$tambahHari} hari", $akun, 'pemesanan', $id);

            return [$pemesanan, $bayar];
        });

        return $this->mintaPerpanjangan($akun, $pelanggan, $pemesanan, $bayar);
    }

    /** POST /pemesanan/{id}/perpanjang/pembayaran: snap token baru untuk perpanjangan yang masih menunggu (token kedaluwarsa atau popup ditutup). */
    public function bayarLagiPerpanjangan(Akun $akun, Pelanggan $pelanggan, int $id): array
    {
        [$pemesanan, $bayar] = DB::transaction(function () use ($pelanggan, $id) {
            $pemesanan = $this->milikLocked($pelanggan, $id);
            $lama = Pembayaran::where('id_pemesanan', $id)->perpanjanganMenunggu()->orderByDesc('id_pembayaran')->first();
            if ($pemesanan->status !== 'berjalan' || ! $lama) {
                throw new ApiException('Tidak ada perpanjangan yang menunggu pembayaran', 'STATUS_TIDAK_VALID');
            }

            // Percobaan baru memakai masa berlaku penuh sendiri; yang lama tetap dikenali bila dibayar
            $bayar = Pembayaran::create([
                'id_pemesanan' => $id, 'jenis' => 'perpanjangan', 'jumlah' => $lama->jumlah, 'tambah_hari' => $lama->tambah_hari,
                'order_id_midtrans' => self::orderIdMidtrans($pemesanan->nomor, $this->urutBayar($id)), 'status' => 'menunggu',
            ]);

            return [$pemesanan, $bayar];
        });

        return $this->mintaPerpanjangan($akun, $pelanggan, $pemesanan, $bayar);
    }

    /** Hari tambahan (setelah tgl_kembali) harus punya sisa unit, dan sopir bila dengan sopir. Dipakai juga oleh webhook. */
    public function periksaJatahPerpanjangan(Pemesanan $pemesanan, int $tambahHari): void
    {
        $dari = $pemesanan->tgl_kembali->copy()->addDay()->toDateString();
        $sampai = $pemesanan->tgl_kembali->copy()->addDays($tambahHari)->toDateString();

        // Pesanan ini tidak ikut terhitung di rentang baru (tgl_kembali-nya sebelum $dari): ia tetap memegang unitnya
        $this->periksaUnit($dari, $sampai, $pemesanan->id_tipe, $pemesanan->transmisi, 'untuk hari tambahan tersebut',
            'silakan kurangi jumlah hari atau hubungi admin');
        if ($pemesanan->jenis_sewa === 'dengan_sopir') {
            $sisa = $this->ketersediaan->sisaSopir($dari, $sampai);
            if ($sisa !== null && $sisa < 1) {
                throw new ApiException('Sopir tidak tersedia pada hari tambahan tersebut', 'SOPIR_TIDAK_TERSEDIA');
            }
        }
    }

    private function urutBayar(int $idPemesanan): int
    {
        return Pembayaran::where('id_pemesanan', $idPemesanan)->whereIn('jenis', ['sewa', 'perpanjangan'])->count() + 1;
    }

    /** Tagihan Midtrans untuk perpanjangan (di luar transaksi). Gagal: percobaan ditandai gagal, pesanan tidak berubah. */
    private function mintaPerpanjangan(Akun $akun, Pelanggan $pelanggan, Pemesanan $pemesanan, Pembayaran $bayar): array
    {
        $menit = config('rental.batas_bayar_menit');
        try {
            $transaksi = $this->tagihMidtrans($akun, $pelanggan, $bayar, $menit);
        } catch (Throwable $e) {
            report($e);
            $bayar->update(['status' => 'gagal']);
            throw $e instanceof ApiException ? $e : new ApiException('Tagihan pembayaran gagal dibuat, coba lagi', 'PEMBAYARAN_GAGAL', 502);
        }

        return [
            'tambah_hari' => $bayar->tambah_hari,
            'jumlah' => (int) $bayar->jumlah,
            'tgl_kembali_baru' => $pemesanan->tgl_kembali->copy()->addDays($bayar->tambah_hari)->toDateString(),
            'batas_pembayaran' => $bayar->created_at->copy()->addMinutes($menit)->toIso8601String(),
            'midtrans' => ['snap_token' => $transaksi->snapToken, 'kode_pembayaran' => Pembayaran::kodeDari($transaksi->orderId)],
        ];
    }

    /**
     * Pesanan menunggu pembayaran menjadi dibatalkan: pembayaran menunggu menjadi gagal, unit dilepas (status
     * dibatalkan tidak dihitung), log dari Sistem. Dipakai scheduler, webhook expire, dan jalur gateway gagal.
     * Mengembalikan false bila pesanan sudah bukan menunggu_pembayaran (idempoten).
     */
    public function batalkanOtomatis(int $idPemesanan, string $alasan, string $aksiLog): bool
    {
        return DB::transaction(function () use ($idPemesanan, $alasan, $aksiLog) {
            $pemesanan = Pemesanan::query()->lockForUpdate()->find($idPemesanan);

            return $pemesanan !== null && $this->batalkanTerkunci($pemesanan, $alasan, $aksiLog);
        });
    }

    /** Sama seperti batalkanOtomatis, untuk baris pesanan yang sudah dikunci pemanggil di dalam transaksinya. */
    public function batalkanTerkunci(Pemesanan $pemesanan, string $alasan, string $aksiLog, ?Akun $pelaku = null): bool
    {
        if ($pemesanan->status !== 'menunggu_pembayaran') {
            return false;
        }

        $pemesanan->update(['status' => 'dibatalkan', 'alasan_pembatalan' => $alasan]);
        Pembayaran::where('id_pemesanan', $pemesanan->id_pemesanan)->where('jenis', 'sewa')
            ->where('status', 'menunggu')->update(['status' => 'gagal']);
        LogAktivitas::catat($aksiLog, $pelaku, 'pemesanan', $pemesanan->id_pemesanan);

        return true;
    }

    /**
     * POST /pemesanan/{id}/batalkan: hanya menunggu_pembayaran milik sendiri (belum ada uang). Baris pesanan dikunci
     * seperti di webhook, sehingga pembatalan dan notifikasi settlement yang bersamaan tidak bisa sama-sama menang:
     * kalau webhook lebih dulu pesanan sudah dikonfirmasi (409), kalau pembatalan lebih dulu webhook me-refund.
     */
    public function batalkan(Akun $akun, Pelanggan $pelanggan, int $id): array
    {
        $orderIds = DB::transaction(function () use ($akun, $pelanggan, $id) {
            $pemesanan = $this->milikLocked($pelanggan, $id);
            if ($pemesanan->status !== 'menunggu_pembayaran') {
                throw new ApiException('Hanya pesanan yang menunggu pembayaran yang bisa dibatalkan', 'STATUS_TIDAK_VALID');
            }

            $orderIds = Pembayaran::where('id_pemesanan', $id)->where('jenis', 'sewa')
                ->where('status', 'menunggu')->pluck('order_id_midtrans')->all();
            $this->batalkanTerkunci($pemesanan, 'dibatalkan_pelanggan', 'Pelanggan membatalkan pesanan', $akun);

            return $orderIds;
        });

        // Sesudah commit, best effort: transaksi Midtrans yang belum dibayar dimatikan. Galat apa pun diabaikan,
        // pembatalan sudah sah (pembayaran yang masih lolos akan di-refund oleh webhook).
        foreach ($orderIds as $orderId) {
            try {
                $this->gateway->batalkanTransaksi($orderId);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return ['status' => 'dibatalkan'];
    }

    /**
     * POST /pemesanan/{id}/ajukan-pembatalan: hanya dikonfirmasi dan paling lambat H-1 (tanggal WIB). Status menjadi
     * pengajuan_pembatalan, status_sebelumnya disimpan, dan tanggal tetap terblokir (status ini ikut dihitung terpakai).
     * Rekening tujuan refund wajib hanya untuk virtual account dan gerai (Pembayaran::wajibRekening). Channel lain
     * di-refund lewat API Midtrans; bila gagal, jatuh ke transfer_admin dan admin menghubungi pelanggan di luar sistem.
     *
     * @param  array{alasan: string, bank?: ?string, no_rekening?: ?string, nama_rekening?: ?string}  $d
     */
    public function ajukanPembatalan(Akun $akun, Pelanggan $pelanggan, int $id, array $d): array
    {
        DB::transaction(function () use ($akun, $pelanggan, $id, $d) {
            $pemesanan = $this->milikLocked($pelanggan, $id);
            if ($pemesanan->status !== 'dikonfirmasi') {
                throw new ApiException('Status pesanan tidak valid untuk pengajuan pembatalan', 'STATUS_TIDAK_VALID');
            }
            if ($pemesanan->lewatBatasH1()) {
                throw new ApiException('Pesanan tidak bisa dibatalkan', 'LEWAT_BATAS_H1');
            }

            $bayar = Pembayaran::where('id_pemesanan', $id)->sewaLunas()
                ->orderByDesc('id_pembayaran')->first();
            $perluRekening = Pembayaran::wajibRekening($bayar?->metode);

            if ($perluRekening) {
                Validator::make($d, [
                    'bank' => ['required', 'string', 'max:50'],
                    'no_rekening' => ['required', 'string', 'max:50'],
                    'nama_rekening' => ['required', 'string', 'max:100'],
                ], ['required' => 'Wajib diisi untuk pembayaran virtual account'])->validate();
            }

            $pemesanan->update([
                'status' => 'pengajuan_pembatalan',
                'status_sebelumnya' => $pemesanan->status,
                'alasan_pengajuan' => $d['alasan'], // teks bebas pelanggan; alasan_pembatalan hanya kode sistem
            ]);
            // Hanya rekening tujuan yang disimpan. refund_cara baru diisi saat uang memang harus dikembalikan (persetujuan
            // admin, atau webhook): dengan begitu refund_cara terisi dan refund_selesai false selalu berarti ada utang refund.
            if ($perluRekening) {
                $bayar?->update(['bank' => $d['bank'], 'no_rekening' => $d['no_rekening'], 'nama_rekening' => $d['nama_rekening']]);
            }
            LogAktivitas::catat('Pelanggan mengajukan pembatalan', $akun, 'pemesanan', $id);
        });

        return ['status' => 'pengajuan_pembatalan'];
    }

    /**
     * Tugas terjadwal: dikonfirmasi yang lewat tgl_kembali tanpa serah terima ditutup (dibatalkan, alasan
     * tidak_diambil). Pembayaran tetap lunas dan tidak ada refund (Spek API bagian 13). Idempoten.
     */
    public function tutupTidakDiambil(int $idPemesanan): bool
    {
        return DB::transaction(function () use ($idPemesanan) {
            $pemesanan = Pemesanan::query()->lockForUpdate()->find($idPemesanan);
            if (! $pemesanan || $pemesanan->status !== 'dikonfirmasi'
                || $pemesanan->tgl_kembali->toDateString() >= now()->toDateString()
                || DB::table('serah_terima')->where('id_pemesanan', $idPemesanan)->exists()) {
                return false;
            }

            $pemesanan->update(['status' => 'dibatalkan', 'alasan_pembatalan' => 'tidak_diambil']);
            LogAktivitas::catat('Pesanan ditutup: unit tidak diambil sampai tanggal kembali (pembayaran tetap lunas, tanpa refund)', null, 'pemesanan', $idPemesanan);

            return true;
        });
    }

    /**
     * POST /pemesanan/{id}/review: hanya pesanan selesai, sekali per pesanan. Review baru tersembunyi di katalog sampai
     * admin menampilkannya.
     */
    public function beriReview(Akun $akun, Pelanggan $pelanggan, int $id, array $d): array
    {
        return DB::transaction(function () use ($akun, $pelanggan, $id, $d) {
            $pemesanan = $this->milikLocked($pelanggan, $id);
            if ($pemesanan->status !== 'selesai') {
                throw new ApiException('Review hanya untuk pesanan yang sudah selesai', 'STATUS_TIDAK_VALID');
            }
            if (Review::where('id_pemesanan', $id)->exists()) {
                throw new ApiException('Pesanan ini sudah pernah diberi review', 'SUDAH_ADA_REVIEW');
            }
            if (Pembayaran::where('id_pemesanan', $id)->where('jenis', 'tambahan')->where('status', 'menunggu')->exists()) {
                throw new ApiException(Pemesanan::PESAN_REVIEW_TAGIHAN, 'TAGIHAN_BELUM_LUNAS');
            }

            Review::create([
                'id_pemesanan' => $id, 'rating' => $d['rating'], 'komentar' => $d['komentar'] ?? null,
                'tgl_review' => now()->toDateString(), 'tampil_di_katalog' => false,
            ]);
            LogAktivitas::catat('Pelanggan memberi review', $akun, 'pemesanan', $id);

            return ['rating' => (int) $d['rating'], 'komentar' => $d['komentar'] ?? null];
        });
    }

    /** Baris pesanan milik pelanggan, dikunci. Bukan miliknya atau tidak ada: 404 yang sama. */
    private function milikLocked(Pelanggan $pelanggan, int $id): Pemesanan
    {
        $pemesanan = Pemesanan::query()->where('id_pelanggan', $pelanggan->id_pelanggan)->lockForUpdate()->find($id);
        if (! $pemesanan) {
            throw ApiException::tidakDitemukan('Pesanan');
        }

        return $pemesanan;
    }

    /** PSN-0015-1-k3x9aq: akhiran acak mencegah tabrakan dengan order_id lama di Midtrans bila nomor pesanan berulang (demo:reset). Maks ~25 karakter, batas Midtrans 50. */
    public static function orderIdMidtrans(string $nomor, int $urut): string
    {
        return $nomor.'-'.$urut.'-'.strtolower(Str::random(6));
    }

    private function minta(Akun $akun, Pelanggan $pelanggan, Pemesanan $pemesanan, Pembayaran $bayar)
    {
        // Token berakhir bersamaan dengan batas_pembayaran pesanan
        $sisaMenit = max(1, (int) ceil(now()->diffInSeconds($pemesanan->batas_pembayaran, false) / 60));

        return $this->tagihMidtrans($akun, $pelanggan, $bayar, $sisaMenit);
    }

    /**
     * Satu-satunya jalan ke Snap (pesan baru, bayar ulang, perpanjang, bayar ulang perpanjangan). Pengaman terakhir:
     * gross_amount di atas maks_total_biaya ditolak 422 sebelum Midtrans dipanggil, bukan dijawab Midtrans lalu jadi 502.
     */
    private function tagihMidtrans(Akun $akun, Pelanggan $pelanggan, Pembayaran $bayar, int $menit): TransaksiPembayaran
    {
        $this->periksaBatasBiaya((int) $bayar->jumlah);

        // Sewa kembali ke halaman bayar (meneruskan query Midtrans ke detail); perpanjangan dibayar dari halaman detail
        $url = config('rental.frontend_url').'/user/pesanan/'.$bayar->id_pemesanan.($bayar->jenis === 'sewa' ? '/bayar' : '');

        return $this->gateway->buatTransaksi($bayar->order_id_midtrans, (int) $bayar->jumlah, [
            'nama' => $pelanggan->nama, 'email' => $akun->email, 'no_hp' => $pelanggan->no_hp,
        ], $menit, $url);
    }

    /** Total di atas batas wajar ditolak 422 sebelum pesanan disimpan dan sebelum Midtrans dipanggil (bukan 502). Dipakai juga oleh pengembalian. */
    public static function periksaBatasBiaya(int $total): void
    {
        $maks = (int) config('rental.maks_total_biaya');
        if ($total > $maks) {
            throw new ApiException('Total biaya Rp '.number_format($total, 0, ',', '.').' melebihi batas Rp '
                .number_format($maks, 0, ',', '.').', hubungi admin', 'TOTAL_MELEBIHI_BATAS', 422);
        }
    }

    /**
     * Tipe penuh pada rentang: 409 UNIT_TIDAK_TERSEDIA. Lepas kunci ($transmisi terisi) dan tipe masih punya unit tetapi
     * bukan transmisi itu (tidak ada sama sekali, atau sudah dipesan semua): 422 TRANSMISI_TIDAK_TERSEDIA.
     * $saran null = pesan baru: saran dihitung (transmisi lain disebut bila masih ada unitnya dan tarifnya diisi).
     */
    private function periksaUnit(string $mulai, string $akhir, int $idTipe, ?string $transmisi, string $kapan, ?string $saran = null, ?int $kecuali = null): void
    {
        $sisa = fn (?string $t) => ($this->ketersediaan->sisaUnit($mulai, $akhir, $idTipe, $t, $kecuali)[$idTipe] ?? 0) >= 1;

        if (! $sisa(null)) {
            throw new ApiException("Mobil ini sudah habis dipesan {$kapan}, ".($saran ?? 'silakan ubah tanggal atau pilih mobil lain').'.',
                'UNIT_TIDAK_TERSEDIA');
        }
        if ($transmisi && ! $sisa($transmisi)) {
            if ($saran === null) {
                $lain = $transmisi === 'matic' ? 'manual' : 'matic';
                $saran = TipeKendaraan::find($idTipe)?->{"harga_lepas_kunci_{$lain}"} && $sisa($lain)
                    ? "silakan pilih {$lain} atau ubah tanggal" : 'silakan ubah tanggal';
            }

            throw new ApiException("Transmisi {$transmisi} sudah tidak tersedia {$kapan}, {$saran}.", 'TRANSMISI_TIDAK_TERSEDIA', 422);
        }
    }

    /** Tarif per hari menurut jenis sewa dan transmisi; kosong berarti tipe tidak melayani jenis itu. */
    private function tarifPerHari(TipeKendaraan $tipe, array $d): int
    {
        if ($d['jenis_sewa'] === 'dengan_sopir') {
            $tarif = $tipe->harga_sopir_per_hari;
            $kolom = 'jenis_sewa';
        } else {
            $tarif = $d['transmisi'] === 'matic' ? $tipe->harga_lepas_kunci_matic : $tipe->harga_lepas_kunci_manual;
            $kolom = 'transmisi';
        }

        if (! $tarif) {
            throw ValidationException::withMessages([$kolom => ['Tipe ini tidak melayani pilihan tersebut']]);
        }

        return (int) $tarif;
    }

    /** Malang Raya = Kota Malang, Kabupaten Malang, Kota Batu; dihitung dari kota di profil. */
    private function domisili(Pelanggan $pelanggan): string
    {
        return in_array(Str::lower(trim($pelanggan->kota)), config('rental.kota_malang_raya'), true)
            ? 'malang_raya'
            : 'luar_malang_raya';
    }
}
