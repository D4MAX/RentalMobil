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
     * Sisa unit per tipe pada rentang [mulai, akhir], khusus $transmisi bila diisi. Aturan hitung: lihat hitungSisa.
     * $kecuali: id pesanan yang tidak dihitung (pesanan itu sendiri saat bayar ulang).
     * @return array<int,int> id_tipe => sisa_unit (tipe tanpa unit tersedia tidak ada di daftar)
     */
    public function sisaUnit(string $mulai, string $akhir, ?int $idTipe = null, ?string $transmisi = null, ?int $kecuali = null): array
    {
        return array_map(fn ($s) => $s[$transmisi ?? 'semua'], $this->hitungSisa($mulai, $akhir, $idTipe, $kecuali));
    }

    /** @return array<int, array{manual: int, matic: int}> id_tipe => sisa tiap transmisi pada rentang (field sisa_per_transmisi katalog) */
    public function sisaPerTransmisi(string $mulai, string $akhir, ?int $idTipe = null): array
    {
        return array_map(fn ($s) => ['manual' => $s['manual'], 'matic' => $s['matic']], $this->hitungSisa($mulai, $akhir, $idTipe));
    }

    /**
     * Per transmisi: minimum di antara semua hari dari (unit transmisi itu - pesanan transmisi itu), lepas kunci maupun dengan
     * sopir. Pesanan lama tanpa transmisi yang belum memegang unit boleh memakai unit mana saja, jadi hanya mengurangi jumlah
     * seluruh unit, yang juga membatasi tiap transmisi. "semua" tidak melebihi manual + matic: satu pesanan butuh transmisi yang
     * sama selama seluruh rentang.
     * @return array<int, array{semua: int, manual: int, matic: int}>
     */
    private function hitungSisa(string $mulai, string $akhir, ?int $idTipe = null, ?int $kecuali = null): array
    {
        $unit = Kendaraan::query()
            ->when($idTipe, fn ($q) => $q->where('id_tipe', $idTipe))
            ->where('status', 'tersedia')
            ->get(['id_tipe', 'transmisi'])
            ->groupBy('id_tipe');

        $pesanan = self::pesananAktif($mulai, $akhir, $idTipe)
            ->when($kecuali, fn ($q) => $q->whereKeyNot($kecuali))
            ->with('kendaraan:id_kendaraan,transmisi')
            ->get(['id_tipe', 'id_kendaraan', 'transmisi', 'tgl_mulai', 'tgl_kembali'])
            ->groupBy('id_tipe');

        $hasil = [];
        foreach ($unit as $tipe => $daftar) {
            $kapasitas = ['semua' => $daftar->count()] + array_map(fn ($t) => $daftar->where('transmisi', $t)->count(), ['manual' => 'manual', 'matic' => 'matic']);
            $sisa = $kapasitas;
            for ($d = CarbonImmutable::parse($mulai); $d->lte($akhir); $d = $d->addDay()) {
                $hariItu = ($pesanan[$tipe] ?? collect())->filter(fn ($p) => $p->tgl_mulai->lte($d) && $p->tgl_kembali->gte($d));
                $sisa['semua'] = min($sisa['semua'], $kapasitas['semua'] - $hariItu->count());
                foreach (['manual', 'matic'] as $t) {
                    $sisa[$t] = min($sisa[$t], $kapasitas[$t] - $hariItu->filter(fn ($p) => $p->transmisiTerpakai() === $t)->count());
                }
            }
            $semua = max(0, $sisa['semua']);
            $manual = max(0, min($semua, $sisa['manual']));
            $matic = max(0, min($semua, $sisa['matic']));
            $hasil[$tipe] = ['semua' => min($semua, $manual + $matic), 'manual' => $manual, 'matic' => $matic];
        }

        return $hasil;
    }

    /**
     * Transmisi yang punya unit aktif (status tersedia, tidak terhapus) per tipe. Dengan $sisa (hasil sisaPerTransmisi): hanya
     * transmisi yang masih punya sisa unit pada rentang itu.
     * @return array<int, list<string>> id_tipe => ["manual", "matic"]
     */
    public function transmisiTersedia(array $idTipe, ?array $sisa = null): array
    {
        if ($sisa !== null) {
            return array_map(fn ($s) => array_keys(array_filter($s)), array_intersect_key($sisa, array_flip($idTipe)));
        }

        return Kendaraan::query()->whereIn('id_tipe', $idTipe)->where('status', 'tersedia')
            ->distinct()->orderBy('transmisi')->get(['id_tipe', 'transmisi'])
            ->groupBy('id_tipe')->map(fn ($u) => $u->pluck('transmisi')->all())->all();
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
     * Peringatan pesanan terdampak (Spek API bagian 12 no. 8): bila kapasitas tipe turun menjadi $kapasitasBaru dan unit
     * bertransmisi $transmisi menjadi $kapasitasTransmisi (unit dinonaktifkan, diservis, atau dihapus), pesanan mana yang kehilangan unit? Per hari dihitung pesanan aktif tipe
     * itu (dikonfirmasi, berjalan, pengajuan pembatalan, menunggu pembayaran yang belum lewat batas) terhadap kapasitas
     * baru; yang dikembalikan adalah pesanan BELUM berjalan (belum punya plat) yang beririsan dengan hari kekurangan.
     *
     * @return Collection<int, Pemesanan> dengan relasi pelanggan
     */
    public function pesananTerdampak(int $idTipe, int $kapasitasBaru, string $transmisi, int $kapasitasTransmisi): Collection
    {
        $hariIni = now()->toDateString();

        $aktif = Pemesanan::query()->with(['pelanggan:id_pelanggan,nama', 'kendaraan:id_kendaraan,transmisi'])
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

        $kena = [];
        for ($d = $awal; $d->lte($akhir); $d = $d->addDay()) {
            $hariItu = $aktif->filter(fn ($p) => $p->tgl_mulai->lte($d) && $p->tgl_kembali->gte($d));
            $setransmisi = $hariItu->filter(fn ($p) => $p->transmisiTerpakai() === $transmisi);
            if ($hariItu->count() > $kapasitasBaru) {
                $kena = array_merge($kena, $hariItu->modelKeys());
            } elseif ($setransmisi->count() > $kapasitasTransmisi) { // jumlah unit cukup, tetapi bukan transmisi yang dipesan
                $kena = array_merge($kena, $setransmisi->modelKeys());
            }
        }

        return $aktif->filter(fn ($p) => $p->status !== 'berjalan' && in_array($p->id_pemesanan, $kena, true))->values();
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
