<?php

namespace App\Services;

use App\Models\Kendaraan;
use App\Models\Pemesanan;
use App\Models\Pengaturan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Aturan ketersediaan tipe (Spek API bagian 12 no. 1). */
class KetersediaanService
{
    /** Pesanan yang menahan unit. Menunggu pembayaran hanya selama belum lewat batas. */
    public static function pesananAktif(string $mulai, string $akhir, ?int $idTipe = null, ?string $jenisSewa = null)
    {
        return Pemesanan::query()
            ->when($idTipe, fn ($q) => $q->where('id_tipe', $idTipe))
            ->when($jenisSewa, fn ($q) => $q->where('jenis_sewa', $jenisSewa))
            ->where('tgl_mulai', '<=', $akhir)
            ->where('tgl_kembali', '>=', $mulai)
            ->where(function ($q) {
                $q->whereIn('status', ['dikonfirmasi', 'berjalan', 'pengajuan_pembatalan'])
                  ->orWhere(fn ($w) => $w->where('status', 'menunggu_pembayaran')->where('batas_pembayaran', '>', now()));
            });
    }

    /**
     * Sisa unit per tipe pada rentang [mulai, akhir]: nilai minimum di antara semua hari.
     * Dengan $transmisi (lepas kunci): per hari min(unit transmisi itu - pesanan transmisi itu, semua unit - semua pesanan);
     * pesanan dengan sopir (transmisi null) boleh memakai unit mana saja, jadi hanya ikut di suku kedua.
     * $kecuali: id pesanan yang tidak dihitung (pesanan itu sendiri saat bayar ulang).
     * @return array<int,int> id_tipe => sisa_unit (tipe tanpa unit tersedia bernilai 0)
     */
    public function sisaUnit(string $mulai, string $akhir, ?int $idTipe = null, ?string $transmisi = null, ?int $kecuali = null): array
    {
        $unit = Kendaraan::query()
            ->when($idTipe, fn ($q) => $q->where('id_tipe', $idTipe))
            ->where('status', 'tersedia')
            ->get(['id_tipe', 'transmisi'])
            ->groupBy('id_tipe');

        $pesanan = self::pesananAktif($mulai, $akhir, $idTipe)
            ->when($kecuali, fn ($q) => $q->whereKeyNot($kecuali))
            ->get(['id_tipe', 'transmisi', 'tgl_mulai', 'tgl_kembali'])
            ->groupBy('id_tipe');

        $hari = [];
        for ($d = CarbonImmutable::parse($mulai); $d->lte($akhir); $d = $d->addDay()) {
            $hari[] = $d;
        }

        $hasil = [];
        foreach ($unit as $tipe => $daftar) {
            $kap = $daftar->count();
            $kapT = $transmisi ? $daftar->where('transmisi', $transmisi)->count() : $kap;
            $terendah = min($kap, $kapT);
            foreach ($hari as $d) {
                $hariItu = ($pesanan[$tipe] ?? collect())->filter(fn ($p) => $p->tgl_mulai->lte($d) && $p->tgl_kembali->gte($d));
                $terendah = min($terendah, $kap - $hariItu->count());
                if ($transmisi) {
                    $terendah = min($terendah, $kapT - $hariItu->where('transmisi', $transmisi)->count());
                }
            }
            $hasil[$tipe] = max(0, $terendah);
        }

        return $hasil;
    }

    /**
     * Transmisi yang punya unit aktif (status tersedia, tidak terhapus) per tipe. Dengan rentang [mulai, akhir]: hanya
     * transmisi yang masih punya sisa unit pada rentang itu (aturan sama dengan pemeriksaan saat memesan, sisaUnit).
     * @return array<int, list<string>> id_tipe => ["manual", "matic"]
     */
    public function transmisiTersedia(array $idTipe, ?string $mulai = null, ?string $akhir = null): array
    {
        $ada = Kendaraan::query()->whereIn('id_tipe', $idTipe)->where('status', 'tersedia')
            ->distinct()->orderBy('transmisi')->get(['id_tipe', 'transmisi'])
            ->groupBy('id_tipe')->map(fn ($u) => $u->pluck('transmisi')->all())->all();
        if ($mulai === null || $akhir === null) {
            return $ada;
        }

        $sisa = ['manual' => $this->sisaUnit($mulai, $akhir, null, 'manual'), 'matic' => $this->sisaUnit($mulai, $akhir, null, 'matic')];

        foreach ($ada as $tipe => $daftar) {
            $ada[$tipe] = array_values(array_filter($daftar, fn ($t) => ($sisa[$t][$tipe] ?? 0) >= 1));
        }

        return $ada;
    }

    /**
     * Sisa sopir pada rentang (nilai minimum di antara semua hari), semua tipe dihitung bersama.
     * Pengaturan jumlah_sopir kosong berarti tidak dibatasi: kembalikan null.
     */
    public function sisaSopir(string $mulai, string $akhir): ?int
    {
        $jumlah = trim((string) Pengaturan::ambil('jumlah_sopir'));
        if ($jumlah === '') {
            return null;
        }

        $pesanan = self::pesananAktif($mulai, $akhir, null, 'dengan_sopir')->get(['tgl_mulai', 'tgl_kembali']);

        $terendah = (int) $jumlah;
        for ($d = CarbonImmutable::parse($mulai); $d->lte($akhir); $d = $d->addDay()) {
            $terpakai = $pesanan->filter(fn ($p) => $p->tgl_mulai->lte($d) && $p->tgl_kembali->gte($d))->count();
            $terendah = min($terendah, (int) $jumlah - $terpakai);
        }

        return max(0, $terendah);
    }

    /**
     * Peringatan pesanan terdampak (Spek API bagian 12 no. 8): bila kapasitas tipe turun menjadi $kapasitasBaru (unit
     * dinonaktifkan, diservis, atau dihapus), pesanan mana yang kehilangan unit? Per hari dihitung pesanan aktif tipe
     * itu (dikonfirmasi, berjalan, pengajuan pembatalan, menunggu pembayaran yang belum lewat batas) terhadap kapasitas
     * baru; yang dikembalikan adalah pesanan BELUM berjalan (belum punya plat) yang beririsan dengan hari kekurangan.
     *
     * @return Collection<int, Pemesanan> dengan relasi pelanggan
     */
    public function pesananTerdampak(int $idTipe, int $kapasitasBaru): Collection
    {
        $hariIni = now()->toDateString();

        $aktif = Pemesanan::query()->with('pelanggan:id_pelanggan,nama')
            ->where('id_tipe', $idTipe)
            ->where(fn ($q) => $q->where('tgl_kembali', '>=', $hariIni)->orWhere('status', 'berjalan'))
            ->where(function ($q) {
                $q->whereIn('status', ['dikonfirmasi', 'berjalan', 'pengajuan_pembatalan'])
                    ->orWhere(fn ($w) => $w->where('status', 'menunggu_pembayaran')->where('batas_pembayaran', '>', now()));
            })
            ->get();

        if ($aktif->isEmpty()) {
            return collect();
        }

        $awal = CarbonImmutable::parse(max($hariIni, $aktif->min(fn ($p) => $p->tgl_mulai->toDateString())));
        $akhir = CarbonImmutable::parse($aktif->max(fn ($p) => $p->tgl_kembali->toDateString()));

        $hariKurang = [];
        for ($d = $awal; $d->lte($akhir); $d = $d->addDay()) {
            if ($aktif->filter(fn ($p) => $p->tgl_mulai->lte($d) && $p->tgl_kembali->gte($d))->count() > $kapasitasBaru) {
                $hariKurang[] = $d;
            }
        }

        return $aktif->filter(fn ($p) => $p->status !== 'berjalan'
            && collect($hariKurang)->contains(fn ($d) => $p->tgl_mulai->lte($d) && $p->tgl_kembali->gte($d)))->values();
    }

    /** Daftar untuk respons 409 PESANAN_TERDAMPAK: id, nama (pelanggan), nomor, tgl_mulai, tgl_kembali. */
    public static function ringkasTerdampak(Collection $pesanan): array
    {
        return $pesanan->map(fn ($p) => [
            'id' => $p->id_pemesanan, 'nomor' => $p->nomor, 'nama' => $p->pelanggan->nama,
            'tgl_mulai' => $p->tgl_mulai->toDateString(), 'tgl_kembali' => $p->tgl_kembali->toDateString(),
        ])->all();
    }
}
