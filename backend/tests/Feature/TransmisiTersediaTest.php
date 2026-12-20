<?php

namespace Tests\Feature;

use App\Models\Kendaraan;
use App\Models\Pembayaran;
use App\Models\Pemesanan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuatDataPemesanan;
use Tests\TestCase;

/** Transmisi tanpa unit aktif tidak ditawarkan di katalog dan tidak bisa dipesan lepas kunci (buatTipe: unit manual saja). */
class TransmisiTersediaTest extends TestCase
{
    use BuatDataPemesanan, RefreshDatabase;

    private function api(string $token, string $url, array $isi = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->postJson('/api/v1/pemesanan'.$url, $isi);
    }

    private function kunci(int $idTipe, string $transmisi): array
    {
        return ['id_tipe' => $idTipe, 'jenis_sewa' => 'lepas_kunci', 'transmisi' => $transmisi,
            'tgl_mulai' => now()->addDays(5)->toDateString(), 'durasi' => 2, 'jam_serah' => '09:00',
            'metode_ambil' => 'ambil_di_kantor', 'setuju_syarat' => true, 'setuju_syarat_jaminan' => true];
    }

    public function test_tipe_hanya_manual_menolak_matic_dan_menerima_manual(): void
    {
        [, $token] = $this->buatPelanggan();
        $t = $this->buatTipe();

        $this->api($token, '', $this->kunci($t->id_tipe, 'matic'))->assertStatus(422)
            ->assertJsonPath('code', 'TRANSMISI_TIDAK_TERSEDIA')
            ->assertJsonPath('message', 'Mobil transmisi matic tidak tersedia pada tanggal tersebut. Pilih transmisi lain atau ubah tanggal.');
        $this->assertSame(0, Pemesanan::count());

        $this->api($token, '', $this->kunci($t->id_tipe, 'manual'))->assertCreated();
    }

    public function test_unit_transmisi_itu_habis_dipesan_ditolak_walau_unit_lain_kosong(): void
    {
        [$budi, $token] = $this->buatPelanggan();
        $t = $this->buatTipe(2); // 2 manual
        Kendaraan::where('id_tipe', $t->id_tipe)->first()->update(['transmisi' => 'matic']);
        [$ani] = $this->buatPelanggan('ani@mail.test');
        $this->lunasi($this->buatPesanan($ani, $t, ['transmisi' => 'matic', 'status' => 'dikonfirmasi']));

        $this->api($token, '', $this->kunci($t->id_tipe, 'matic'))->assertStatus(422)->assertJsonPath('code', 'TRANSMISI_TIDAK_TERSEDIA');
        $this->api($token, '', $this->kunci($t->id_tipe, 'manual'))->assertCreated();
    }

    public function test_dengan_sopir_tidak_terpengaruh_transmisi(): void
    {
        [, $token] = $this->buatPelanggan();
        $t = $this->buatTipe();

        $this->api($token, '', ['id_tipe' => $t->id_tipe, 'jenis_sewa' => 'dengan_sopir',
            'tgl_mulai' => now()->addDays(5)->toDateString(), 'durasi' => 2, 'jam_serah' => '05:30',
            'lokasi_jemput' => 'Stasiun Malang', 'tujuan' => 'Malang, Batu', 'setuju_syarat' => true,
        ])->assertCreated()->assertJsonPath('data.transmisi', null);
    }

    public function test_bayar_ulang_ditolak_bila_unit_transmisi_itu_dinonaktifkan(): void
    {
        [$budi, $token] = $this->buatPelanggan();
        $t = $this->buatTipe();
        Kendaraan::create(['id_tipe' => $t->id_tipe, 'plat_nomor' => 'N 9 MT', 'warna' => 'Hitam', 'transmisi' => 'matic', 'status' => 'tersedia']);
        $p = $this->buatPesanan($budi, $t); // manual

        $this->api($token, "/{$p->id_pemesanan}/pembayaran")->assertOk(); // pesanan ini sendiri tidak dihitung

        Kendaraan::where('id_tipe', $t->id_tipe)->where('transmisi', 'manual')->update(['status' => 'tidak_tersedia']);
        $n = Pembayaran::count();
        $this->api($token, "/{$p->id_pemesanan}/pembayaran")->assertStatus(422)->assertJsonPath('code', 'TRANSMISI_TIDAK_TERSEDIA');
        $this->assertSame($n, Pembayaran::count());
    }

    public function test_perpanjang_ditolak_bila_tidak_ada_unit_transmisi_itu_di_hari_tambahan(): void
    {
        [$budi, $token] = $this->buatPelanggan();
        $t = $this->buatTipe(1);
        $p = $this->buatPesananBerjalan($budi, $t);
        // Satu-satunya unit manual sudah dipesan orang lain mulai besok; unit lain yang kosong matic
        Kendaraan::create(['id_tipe' => $t->id_tipe, 'plat_nomor' => 'N 9 MT', 'warna' => 'Hitam', 'transmisi' => 'matic', 'status' => 'tersedia']);
        [$ani] = $this->buatPelanggan('ani@mail.test');
        $this->lunasi($this->buatPesanan($ani, $t, ['status' => 'dikonfirmasi', 'tgl_mulai' => now()->addDay()->toDateString()]));

        $this->api($token, "/{$p->id_pemesanan}/perpanjang", ['tambah_hari' => 1])->assertStatus(422)
            ->assertJsonPath('code', 'TRANSMISI_TIDAK_TERSEDIA');
    }

    public function test_katalog_hanya_menawarkan_transmisi_yang_punya_unit(): void
    {
        $t = $this->buatTipe();
        $q = '?tgl_mulai='.now()->addDays(5)->toDateString().'&durasi=2';

        $this->getJson('/api/v1/katalog/tipe'.$q)->assertOk()
            ->assertJsonPath('data.0.transmisi_tersedia', ['manual'])
            ->assertJsonPath('data.0.tarif.lepas_kunci_manual', 300000)
            ->assertJsonPath('data.0.tarif.lepas_kunci_matic', null)
            ->assertJsonPath('data.0.tarif.dengan_sopir', 650000);
        $this->getJson("/api/v1/katalog/tipe/{$t->id_tipe}{$q}")->assertOk()
            ->assertJsonPath('data.transmisi_tersedia', ['manual'])
            ->assertJsonPath('data.tarif.lepas_kunci_matic', null);
        $this->getJson('/api/v1/katalog/tipe'.$q.'&transmisi=matic')->assertOk()->assertJsonCount(0, 'data');

        // Tarif matic kosong: unit matic ada tetapi tidak ditawarkan
        Kendaraan::create(['id_tipe' => $t->id_tipe, 'plat_nomor' => 'N 9 MT', 'warna' => 'Hitam', 'transmisi' => 'matic', 'status' => 'tersedia']);
        $this->getJson('/api/v1/katalog/tipe'.$q)->assertJsonPath('data.0.transmisi_tersedia', ['manual', 'matic']);
        $t->update(['harga_lepas_kunci_matic' => null]);
        $this->getJson('/api/v1/katalog/tipe'.$q)->assertJsonPath('data.0.transmisi_tersedia', ['manual']);
    }
}
