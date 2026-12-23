<?php

namespace Tests\Feature;

use App\Models\DetailKendaraan;
use App\Models\Kendaraan;
use App\Models\TipeFoto;
use App\Models\TipeKendaraan;
use App\Support\TeksNama;
use Database\Seeders\KatalogDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** Katalog demo dari repo prototipe: isi, melewati tipe yang sudah ada, dan pengaman di luar local. */
class KatalogDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['rental.izinkan_seed_demo' => true]);
    }

    public function test_isi_katalog_sesuai_repo_dan_aman_dijalankan_dua_kali(): void
    {
        $this->seed(KatalogDemoSeeder::class);
        $berkas = Storage::disk('public')->allFiles();
        $this->seed(KatalogDemoSeeder::class);

        $this->assertSame([17, 68, 68], [TipeKendaraan::count(), Kendaraan::count(), DetailKendaraan::count()]);
        $this->assertSame($berkas, Storage::disk('public')->allFiles());

        $sebaran = [];
        foreach (TipeKendaraan::with('kendaraan', 'foto')->get() as $t) {
            $jumlah = $t->kendaraan->countBy('transmisi');
            $sebaran[] = $jumlah->sortKeys()->map(fn ($n, $k) => "{$n} {$k}")->implode(', ');
            // Transmisi ditawarkan persis bila punya unit, dan tarif kosong persis bila tidak
            foreach (['manual', 'matic'] as $tr) {
                $this->assertSame($jumlah->has($tr), (bool) ($t->{"harga_sopir_{$tr}"} || $t->{"harga_lepas_kunci_{$tr}"}), "{$t->nama} {$tr}");
            }
            if ($jumlah->count() === 2) {
                $this->assertSame($t->harga_sopir_manual + 100000, $t->harga_sopir_matic, $t->nama);
            }
            $this->assertSame(TeksNama::judul($t->nama), $t->nama, 'Nama tidak berubah saat disimpan lewat form admin');
            $this->assertContains($t->foto->count(), [3, 4, 5]);
            Storage::disk('public')->assertExists([$t->thumbnail_path, ...$t->foto->pluck('path_foto')]);
        }
        $this->assertEquals(['2 manual, 2 matic' => 6, '4 manual' => 5, '4 matic' => 6], array_count_values($sebaran));
        $this->assertCount(17 + TipeFoto::count(), $berkas);

        $this->assertSame(68, Kendaraan::where('plat_nomor', 'like', 'N %')->where('status', 'tersedia')->count());
        $this->assertGreaterThan(60, Kendaraan::distinct()->count('km_terakhir'));

        // [sopir manual, sopir matic, lepas kunci manual, lepas kunci matic]
        foreach ([
            ['Toyota', 'Avanza', 2024, [700000, 800000, 325000, 350000]],
            ['Toyota', 'Innova Reborn', 2022, [800000, 900000, 450000, 500000]],
            ['Honda', 'Brio', 2022, [600000, 700000, 275000, 275000]],
            ['Toyota', 'Alphard', 2022, [null, 2700000, null, null]],
            ['Toyota', 'Hiace Commuter', 2022, [1200000, null, null, null]],
            ['Daihatsu', 'Xenia', 2018, [null, null, 300000, null]],
        ] as [$merk, $nama, $tahun, $tarif]) {
            $t = TipeKendaraan::where(compact('merk', 'nama', 'tahun'))->sole();
            $this->assertSame($tarif, [$t->harga_sopir_manual, $t->harga_sopir_matic, $t->harga_lepas_kunci_manual, $t->harga_lepas_kunci_matic], $nama);
        }
    }

    public function test_tipe_yang_sudah_ada_dilewati_termasuk_di_tempat_sampah(): void
    {
        $avanza = TipeKendaraan::create(['nama' => 'Avanza', 'merk' => 'Toyota', 'tahun' => 2022, 'kursi' => 6, 'bahan_bakar' => 'diesel', 'harga_sopir_manual' => 123456]);
        $brio = TipeKendaraan::create(['nama' => 'Brio', 'merk' => 'Honda', 'tahun' => 2022, 'kursi' => 5, 'bahan_bakar' => 'bensin', 'harga_sopir_manual' => 1]);
        $brio->delete();
        $sebelum = [$avanza->fresh()->getAttributes(), $brio->fresh()->getAttributes()];

        $this->seed(KatalogDemoSeeder::class);

        $this->assertSame($sebelum, [$avanza->fresh()->getAttributes(), $brio->fresh()->getAttributes()]);
        $this->assertSame(0, Kendaraan::whereIn('id_tipe', [$avanza->id_tipe, $brio->id_tipe])->count() + TipeFoto::whereIn('id_tipe', [$avanza->id_tipe, $brio->id_tipe])->count());
        $this->assertSame([17, 60], [TipeKendaraan::withTrashed()->count(), Kendaraan::count()]);
    }

    public function test_di_production_tanpa_izin_ditolak_tanpa_mengubah_data(): void
    {
        config(['rental.izinkan_seed_demo' => false]);
        $this->app['env'] = 'production';

        try {
            (new KatalogDemoSeeder)->run();
            $this->fail('Seharusnya ditolak');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('RENTAL_IZINKAN_SEED_DEMO=true', $e->getMessage());
        }
        $this->assertSame(0, TipeKendaraan::count());
        $this->assertSame([], Storage::disk('public')->allFiles());

        config(['rental.izinkan_seed_demo' => true]);
        (new KatalogDemoSeeder)->run();
        $this->assertSame(17, TipeKendaraan::count());
    }
}
