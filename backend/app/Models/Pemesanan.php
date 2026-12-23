<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pemesanan extends Model
{
    protected $table = 'pemesanan';
    protected $primaryKey = 'id_pemesanan';
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'tgl_pesan' => 'date:Y-m-d',
            'tgl_mulai' => 'date:Y-m-d',
            'tgl_kembali' => 'date:Y-m-d',
            'batas_pembayaran' => 'datetime',
            'setuju_syarat' => 'boolean',
        ];
    }

    public function getNomorAttribute(): string
    {
        return 'PSN-'.str_pad((string) $this->id_pemesanan, 4, '0', STR_PAD_LEFT);
    }

    /** Transmisi yang dipakai pesanan: milik unit yang sudah diserahkan, selain itu yang dipesan (null: pesanan lama dengan sopir). */
    public function transmisiTerpakai(): ?string
    {
        return $this->kendaraan?->transmisi ?? $this->transmisi;
    }

    /** Tarif harian dari total dan durasi (dasar denda keterlambatan dan nota). */
    public function tarifPerHari(): int
    {
        return intdiv((int) $this->total_biaya, max(1, $this->durasi));
    }

    /** Pengajuan pembatalan: hanya dikonfirmasi dan paling lambat H-1 (tanggal kalender zona aplikasi, Asia/Jakarta). */
    public function bisaAjukanPembatalan(): bool
    {
        return $this->status === 'dikonfirmasi' && ! $this->lewatBatasH1();
    }

    /** Hari ini (WIB) sudah lewat tgl_mulai - 1 hari. */
    public function lewatBatasH1(): bool
    {
        return now()->toDateString() > $this->tgl_mulai->copy()->subDay()->toDateString();
    }

    public function bisaBayar(): bool
    {
        return $this->status === 'menunggu_pembayaran' && $this->batas_pembayaran?->gt(now());
    }

    public const PESAN_REVIEW_TAGIHAN = 'Selesaikan dulu tagihan tambahan sebelum memberi penilaian.';

    /** Tombol di tampilan user (Spek API bagian 6): dihitung dari status dan tanggal. */
    public function aksiUser(): array
    {
        return [
            'bisa_bayar' => (bool) $this->bisaBayar(),
            'bisa_batalkan' => $this->status === 'menunggu_pembayaran',
            'bisa_ajukan_pembatalan' => $this->bisaAjukanPembatalan(),
            'bisa_review' => $this->status === 'selesai' && ! $this->review && ! $this->tagihanTambahanBelumLunas(),
            // Pesanan selesai yang belum direview tetapi masih punya tagihan tambahan: alasan untuk tombol yang dinonaktifkan
            'alasan_review' => $this->status === 'selesai' && ! $this->review && $this->tagihanTambahanBelumLunas() ? self::PESAN_REVIEW_TAGIHAN : null,
            'bisa_unduh_nota' => in_array($this->status, ['dikonfirmasi', 'berjalan', 'selesai', 'pengajuan_pembatalan'], true),
            'bisa_perpanjang' => $this->status === 'berjalan' && ! $this->perpanjanganMenunggu(),
            'bisa_pesan_lagi' => in_array($this->status, ['selesai', 'dibatalkan'], true),
            // Dasar perkiraan biaya perpanjangan di tampilan: tarif yang sama persis dengan yang ditagih backend
            'tarif_per_hari' => $this->status === 'berjalan' ? $this->tarifPerHari() : null,
            'maks_perpanjang_hari' => $this->status === 'berjalan' ? (int) config('rental.maks_perpanjang_hari') : null,
        ];
    }

    /** Tagihan tambahan terbaru (pembayaran berjenis tambahan), atau null. Butuh relasi pembayaran. */
    public function tagihanTambahan(): ?array
    {
        $t = $this->pembayaran->where('jenis', 'tambahan')->sortByDesc('id_pembayaran')->first();

        return $t ? ['jumlah' => $t->jumlah, 'catatan' => $t->catatan, 'status' => $t->status, 'lunas' => $t->status === 'lunas'] : null;
    }

    /** Hanya turunan tampilan: status di database tetap "selesai". */
    public function tagihanTambahanBelumLunas(): bool
    {
        return $this->pembayaran->where('jenis', 'tambahan')->where('status', 'menunggu')->isNotEmpty();
    }

    /** Perpanjangan yang menunggu pembayaran (belum lewat batas bayar), atau null. Butuh relasi pembayaran. */
    public function perpanjanganMenunggu(): ?Pembayaran
    {
        $batas = now()->subMinutes(config('rental.batas_bayar_menit'));

        return $this->pembayaran->where('jenis', 'perpanjangan')->where('status', 'menunggu')
            ->filter(fn ($b) => $b->created_at->gt($batas))->sortByDesc('id_pembayaran')->first();
    }

    /** Ringkasan perpanjangan untuk tampilan (null bila belum pernah): total yang sudah lunas, status terakhir, dan permintaan yang sedang menunggu. */
    public function ringkasPerpanjangan(): ?array
    {
        $semua = $this->pembayaran->where('jenis', 'perpanjangan');
        if ($semua->isEmpty()) {
            return null;
        }
        $lunas = $semua->where('status', 'lunas');
        $menunggu = $this->perpanjanganMenunggu();

        return [
            'jumlah_hari' => (int) $lunas->sum('tambah_hari'),
            'biaya' => (int) $lunas->sum('jumlah'),
            'status' => $menunggu ? 'menunggu' : ($lunas->isNotEmpty() ? 'lunas' : 'gagal'),
            'menunggu' => $menunggu ? [
                'tambah_hari' => $menunggu->tambah_hari, 'jumlah' => (int) $menunggu->jumlah,
                'batas_pembayaran' => $menunggu->created_at->copy()->addMinutes(config('rental.batas_bayar_menit'))->toIso8601String(),
            ] : null,
        ];
    }

    public function labelStatusTampilan(): string
    {
        if ($this->status === 'selesai' && $this->tagihanTambahanBelumLunas()) {
            return 'Selesai, menunggu pelunasan tagihan';
        }

        return [
            'menunggu_pembayaran' => 'Menunggu pembayaran', 'dikonfirmasi' => 'Dikonfirmasi', 'berjalan' => 'Berjalan', 'selesai' => 'Selesai',
            'pengajuan_pembatalan' => 'Pengajuan pembatalan', 'dibatalkan' => 'Dibatalkan',
        ][$this->status] ?? $this->status;
    }

    /** Tiga field tagihan yang sama di daftar dan detail (user dan admin). */
    public function ringkasTagihan(): array
    {
        return [
            'tagihan_tambahan' => $this->tagihanTambahan(),
            'tagihan_tambahan_belum_lunas' => $this->tagihanTambahanBelumLunas(),
            'perpanjangan' => $this->ringkasPerpanjangan(),
            'label_status_tampilan' => $this->labelStatusTampilan(),
        ];
    }

    public function aksiUtama(): ?string
    {
        $aksi = $this->aksiUser();

        return match (true) {
            $aksi['bisa_bayar'] => 'bayar',
            $aksi['bisa_ajukan_pembatalan'] => 'ajukan_pembatalan',
            $aksi['bisa_review'] => 'beri_review',
            $aksi['bisa_pesan_lagi'] => 'pesan_lagi',
            default => null,
        };
    }

    public function serahTerima()
    {
        return $this->hasOne(SerahTerima::class, 'id_pemesanan', 'id_pemesanan');
    }

    public function jaminan()
    {
        return $this->hasMany(Jaminan::class, 'id_pemesanan', 'id_pemesanan');
    }

    public function pengembalian()
    {
        return $this->hasOne(Pengembalian::class, 'id_pemesanan', 'id_pemesanan');
    }

    public function pembayaran()
    {
        return $this->hasMany(Pembayaran::class, 'id_pemesanan', 'id_pemesanan');
    }

    public function pelanggan()
    {
        return $this->belongsTo(Pelanggan::class, 'id_pelanggan', 'id_pelanggan');
    }

    public function tipe()
    {
        return $this->belongsTo(TipeKendaraan::class, 'id_tipe', 'id_tipe');
    }

    public function kendaraan()
    {
        return $this->belongsTo(Kendaraan::class, 'id_kendaraan', 'id_kendaraan')->withTrashed(); // riwayat tetap menampilkan unit yang di-soft delete
    }

    public function review()
    {
        return $this->hasOne(Review::class, 'id_pemesanan', 'id_pemesanan');
    }
}
