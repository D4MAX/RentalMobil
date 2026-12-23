<?php

namespace Database\Seeders;

use App\Models\Kendaraan;
use App\Models\TipeFoto;
use App\Models\TipeKendaraan;
use Illuminate\Database\Seeder;
use Illuminate\Http\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Katalog demo: 17 tipe x 4 unit beserta foto, mengikuti prototipe github.com/D4MAX/HTML-RentalMobil (guest/katalog-hasil.html, img/mobil).
 * Tidak dipanggil DatabaseSeeder. Tipe yang sudah ada (merk, nama, tahun; termasuk di tempat sampah) dilewati tanpa diubah.
 * Di luar APP_ENV=local butuh RENTAL_IZINKAN_SEED_DEMO=true. Jalankan: php artisan db:seed --class=KatalogDemoSeeder
 */
class KatalogDemoSeeder extends Seeder
{
    /**
     * folder foto-demo, merk, nama, tahun, kursi, bahan bakar, tarif [sopir manual, sopir matic, lepas kunci manual, lepas kunci matic], seri plat.
     * Repo hanya punya satu tarif sopir; untuk tipe dua transmisi itu tarif manual, dan matic = manual + 100.000.
     * Tahun 2022 dipakai bila repo tidak menyebut tahun. (*) = spek tidak ada di repo, diisi perkiraan.
     */
    private const TIPE = [
        ['avanza-2022', 'Toyota', 'Avanza', 2022, 7, 'bensin', [650000, 750000, 300000, 300000], 'KA'],
        ['avanza-2024', 'Toyota', 'Avanza', 2024, 7, 'bensin', [700000, 800000, 325000, 350000], 'KB'],
        ['brio', 'Honda', 'Brio', 2022, 5, 'bensin', [600000, 700000, 275000, 275000], 'KC'],
        ['rush-trd', 'Toyota', 'Rush TRD', 2022, 7, 'bensin', [700000, 800000, 375000, 375000], 'KD'],
        ['xl7', 'Suzuki', 'XL7', 2022, 7, 'bensin', [700000, 800000, 375000, 375000], 'KE'],
        ['innova-reborn', 'Toyota', 'Innova Reborn', 2022, 7, 'diesel', [800000, 900000, 450000, 500000], 'KF'], // lepas kunci di repo: "Zenix Reborn"
        ['alphard-2022', 'Toyota', 'Alphard', 2022, 7, 'bensin', [null, 2700000, null, null], 'KG'],
        ['fortuner-vrz', 'Toyota', 'Fortuner VRZ', 2022, 7, 'diesel', [null, 1600000, null, null], 'KH'],
        ['grand-innova', 'Toyota', 'Grand Innova', 2022, 7, 'bensin', [750000, null, null, null], 'KJ'],
        ['hiace-commuter', 'Toyota', 'Hiace Commuter', 2022, 14, 'diesel', [1200000, null, null, null], 'KK'],
        ['hiace-premio', 'Toyota', 'Hiace Premio', 2022, 14, 'diesel', [1400000, null, null, null], 'KL'], // (*) kursi, bahan bakar, transmisi: disamakan Hiace Commuter
        ['hiace-premio-luxury', 'Toyota', 'Hiace Premio Luxury', 2022, 14, 'diesel', [1900000, null, null, null], 'KM'], // (*) sama seperti di atas
        ['innova-venturer', 'Toyota', 'Innova Venturer', 2022, 7, 'diesel', [null, 1300000, null, null], 'KN'],
        ['zenix-g', 'Toyota', 'Innova Zenix Type G', 2022, 7, 'bensin', [null, 1000000, null, null], 'KP'],
        ['zenix-q', 'Toyota', 'Innova Zenix Q Modelista', 2022, 7, 'bensin', [null, 1750000, null, null], 'KR'], // (*) bahan bakar: disamakan Type G
        ['zenix-v', 'Toyota', 'Innova Zenix Type V', 2022, 7, 'bensin', [null, 1250000, null, null], 'KS'], // (*) bahan bakar: disamakan Type G
        ['xenia-2018', 'Daihatsu', 'Xenia', 2018, 7, 'bensin', [null, null, 300000, null], 'KT'],
    ];

    private const WARNA = ['Putih', 'Hitam', 'Silver', 'Abu-abu'];

    public function run(): void
    {
        if (! app()->environment('local') && ! config('rental.izinkan_seed_demo')) {
            throw new RuntimeException('Ditolak: APP_ENV='.app()->environment().'. Set RENTAL_IZINKAN_SEED_DEMO=true di .env untuk memakai KatalogDemoSeeder. Tidak ada data yang diubah.');
        }

        foreach (self::TIPE as $baris) {
            [, $merk, $nama, $tahun] = $baris;
            $ada = TipeKendaraan::withTrashed()->where(['merk' => $merk, 'nama' => $nama, 'tahun' => $tahun])->first();
            if ($ada) {
                $this->command?->warn("Dilewati: {$merk} {$nama} {$tahun} sudah ada".($ada->trashed() ? ' (di tempat sampah)' : ''));

                continue;
            }
            $this->buat(...$baris);
            $this->command?->info("Dibuat: {$merk} {$nama} {$tahun}");
        }
    }

    /** Satu tipe satu transaksi: gagal di tengah tidak meninggalkan tipe setengah jadi yang nanti dilewati. */
    private function buat(string $folder, string $merk, string $nama, int $tahun, int $kursi, string $bbm, array $tarif, string $seri): void
    {
        $idTipe = null;

        try {
            DB::transaction(function () use ($folder, $merk, $nama, $tahun, $kursi, $bbm, $tarif, $seri, &$idTipe) {
                [$sopirManual, $sopirMatic, $kunciManual, $kunciMatic] = $tarif;
                $tipe = TipeKendaraan::create([
                    'nama' => $nama, 'merk' => $merk, 'tahun' => $tahun, 'kursi' => $kursi, 'bahan_bakar' => $bbm,
                    'harga_sopir_manual' => $sopirManual, 'harga_sopir_matic' => $sopirMatic,
                    'harga_lepas_kunci_manual' => $kunciManual, 'harga_lepas_kunci_matic' => $kunciMatic,
                ]);
                $idTipe = $tipe->id_tipe;

                // Disk dan folder sama dengan unggahan admin (KendaraanAdminService)
                $asal = __DIR__."/foto-demo/{$folder}";
                $tipe->update(['thumbnail_path' => $this->simpan("{$asal}/kartu.png", "tipe/{$idTipe}/thumbnail")]);
                foreach (glob("{$asal}/*.jpg") as $i => $foto) {
                    TipeFoto::create(['id_tipe' => $idTipe, 'path_foto' => $this->simpan($foto, "tipe/{$idTipe}"), 'urutan' => $i + 1]);
                }

                $manual = $sopirManual || $kunciManual;
                $matic = $sopirMatic || $kunciMatic;
                foreach ($manual && $matic ? ['manual', 'manual', 'matic', 'matic'] : array_fill(0, 4, $manual ? 'manual' : 'matic') as $i => $transmisi) {
                    $this->buatUnit($idTipe, $transmisi, $seri, $i);
                }
            });
        } catch (Throwable $e) {
            $idTipe && Storage::disk('public')->deleteDirectory("tipe/{$idTipe}");

            throw $e;
        }
    }

    private function buatUnit(int $idTipe, string $transmisi, string $seri, int $i): void
    {
        $acak = crc32($seri.$i); // tetap di setiap mesin, jadi plat dan km sama di lokal dan server
        for ($nomor = 1000 + $acak % 8000; Kendaraan::withTrashed()->where('plat_nomor', "N {$nomor} {$seri}")->exists(); $nomor++);

        $unit = Kendaraan::create([
            'id_tipe' => $idTipe, 'plat_nomor' => "N {$nomor} {$seri}", 'warna' => self::WARNA[$i], 'transmisi' => $transmisi,
            'km_terakhir' => 15000 + $acak % 60000, 'status' => 'tersedia',
        ]);
        $unit->detail()->create([
            'nama_pemilik' => 'PT Rental Contoh', 'status_kepemilikan' => 'milik_perusahaan',
            'no_rangka' => "MHDEMO{$nomor}{$seri}", 'no_mesin' => "ENDEMO{$nomor}{$seri}",
            'masa_berlaku_stnk' => now()->addYear()->toDateString(),
        ]);
    }

    private function simpan(string $berkas, string $folder): string
    {
        return Storage::disk('public')->putFile($folder, new File($berkas)) ?: throw new RuntimeException("Gagal menyimpan {$berkas} ke storage.");
    }
}
