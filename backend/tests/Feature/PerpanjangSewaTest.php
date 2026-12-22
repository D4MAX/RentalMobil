<?php

namespace Tests\Feature;

use App\Exceptions\ApiException;
use App\Models\LogAktivitas;
use App\Models\Pembayaran;
use App\Services\AdminPemesananService;
use App\Services\DokumenPdfService;
use App\Services\LaporanService;
use App\Services\Pembayaran\PembayaranGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuatDataPemesanan;
use Tests\TestCase;

/** POST /pemesanan/{id}/perpanjang dan pembayarannya lewat webhook. Pesanan berjalan: 3 hari, tarif 300000, kembali hari ini. */
class PerpanjangSewaTest extends TestCase
{
    use BuatDataPemesanan, RefreshDatabase;

    private function api(string $token, string $url, array $isi = [], string $metode = 'POST')
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->json($metode, '/api/v1/pemesanan/'.$url, $isi);
    }

    private function notif(string $orderId, string $status, int $jumlah, array $ubah = [])
    {
        $d = $ubah + ['order_id' => $orderId, 'status_code' => '200', 'gross_amount' => number_format($jumlah, 2, '.', ''),
            'transaction_status' => $status, 'payment_type' => 'qris'];
        $d += ['signature_key' => hash('sha512', $d['order_id'].$d['status_code'].$d['gross_amount'].config('midtrans.server_key'))];
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders()->postJson('/api/v1/webhook/midtrans', $d);
    }

    /** @return array{0: \App\Models\Pemesanan, 1: string, 2: \App\Models\Pelanggan, 3: \App\Models\TipeKendaraan} */
    private function berjalan(int $unit = 2): array
    {
        [$budi, $token] = $this->buatPelanggan();
        $t = $this->buatTipe($unit);

        return [$this->buatPesananBerjalan($budi, $t), $token, $budi, $t];
    }

    private function ajukan(int $id, string $token, int|float|string|null $hari = 2)
    {
        return $this->api($token, "{$id}/perpanjang", ['tambah_hari' => $hari]);
    }

    public function test_membuat_tagihan_perpanjangan_tanpa_mengubah_pesanan(): void
    {
        [$p, $token] = $this->berjalan();
        $kembali = $p->tgl_kembali->toDateString();

        $r = $this->ajukan($p->id_pemesanan, $token, 2)->assertCreated()
            ->assertJsonPath('data.tambah_hari', 2)->assertJsonPath('data.jumlah', 600000)
            ->assertJsonPath('data.tgl_kembali_baru', $p->tgl_kembali->copy()->addDays(2)->toDateString());
        $bayar = Pembayaran::where('jenis', 'perpanjangan')->sole();
        $this->assertMatchesRegularExpression('/^'.$p->nomor.'-2-[a-z0-9]{6}$/', $bayar->order_id_midtrans);
        $this->assertSame('snap-palsu-'.$bayar->order_id_midtrans, $r->json('data.midtrans.snap_token'));
        $this->assertSame($p->nomor.'-2', $r->json('data.midtrans.kode_pembayaran'));
        $this->assertSame(config('rental.frontend_url')."/user/pesanan/{$p->id_pemesanan}", app(PembayaranGateway::class)->transaksiDibuat[0]['urlSelesai']);
        $this->assertSame('menunggu', $bayar->status);

        $p->refresh();
        $this->assertSame($kembali, $p->tgl_kembali->toDateString());
        $this->assertSame(900000, (int) $p->total_biaya);

        $detail = $this->api($token, (string) $p->id_pemesanan, [], 'GET')->assertOk();
        $detail->assertJsonPath('data.aksi.bisa_perpanjang', false)
            ->assertJsonPath('data.perpanjangan.status', 'menunggu')->assertJsonPath('data.perpanjangan.jumlah_hari', 0)
            ->assertJsonPath('data.perpanjangan.menunggu.tambah_hari', 2)->assertJsonPath('data.perpanjangan.menunggu.jumlah', 600000);
    }

    public function test_aksi_memuat_tarif_harian_dan_batas_hari_hanya_saat_berjalan(): void
    {
        [$p, $token, $budi, $t] = $this->berjalan();
        config(['rental.maks_perpanjang_hari' => 5]);

        $this->api($token, (string) $p->id_pemesanan, [], 'GET')->assertOk()
            ->assertJsonPath('data.aksi.tarif_per_hari', 300000)->assertJsonPath('data.aksi.maks_perpanjang_hari', 5)
            ->assertJsonPath('data.perpanjangan', null);

        // Angka yang sama dipakai backend untuk menagih; saat menunggu pun tetap terisi (status masih berjalan)
        $this->ajukan($p->id_pemesanan, $token, 2)->assertJsonPath('data.jumlah', 2 * $p->tarifPerHari());
        $this->api($token, (string) $p->id_pemesanan, [], 'GET')->assertJsonPath('data.aksi.tarif_per_hari', 300000);

        $konfirmasi = $this->buatPesanan($budi, $t, ['status' => 'dikonfirmasi']);
        $this->api($token, (string) $konfirmasi->id_pemesanan, [], 'GET')
            ->assertJsonPath('data.aksi.tarif_per_hari', null)->assertJsonPath('data.aksi.maks_perpanjang_hari', null);
    }

    public function test_validasi_status_kepemilikan_dan_perpanjangan_ganda(): void
    {
        [$p, $token, $budi, $t] = $this->berjalan();
        [, $tokenLain] = $this->buatPelanggan('lain@mail.test');

        foreach ([0, 8, 'a', 1.5, null] as $salah) {
            $this->ajukan($p->id_pemesanan, $token, $salah)->assertStatus(422);
        }
        $this->ajukan($p->id_pemesanan, $tokenLain)->assertNotFound();
        $dikonfirmasi = $this->buatPesanan($budi, $t, ['status' => 'dikonfirmasi']);
        $this->ajukan($dikonfirmasi->id_pemesanan, $token)->assertStatus(409)->assertJsonPath('code', 'STATUS_TIDAK_VALID');
        $this->assertSame(0, Pembayaran::where('jenis', 'perpanjangan')->count());

        $this->ajukan($p->id_pemesanan, $token)->assertCreated();
        $this->ajukan($p->id_pemesanan, $token)->assertStatus(409)->assertJsonPath('code', 'PERPANJANGAN_MENUNGGU');

        // Permintaan yang lewat batas bayar tidak lagi menghalangi
        Pembayaran::where('jenis', 'perpanjangan')->update(['created_at' => now()->subMinutes(61)]);
        $this->ajukan($p->id_pemesanan, $token)->assertCreated();
    }

    public function test_maksimal_hari_diatur_lewat_config(): void
    {
        [$p, $token] = $this->berjalan();
        config(['rental.maks_perpanjang_hari' => 3]);
        $this->ajukan($p->id_pemesanan, $token, 4)->assertStatus(422);
        $this->ajukan($p->id_pemesanan, $token, 3)->assertCreated();
    }

    public function test_ditolak_bila_hari_tambahan_bentrok_dengan_pesanan_lain(): void
    {
        [$p, $token, , $t] = $this->berjalan(1); // satu unit, dipegang pesanan ini
        [$sari] = $this->buatPelanggan('sari@mail.test');
        // Pesanan lain mulai 3 hari lagi: perpanjangan 2 hari (besok, lusa) masih muat, 4 hari tidak
        $this->buatPesanan($sari, $t, ['status' => 'dikonfirmasi', 'tgl_mulai' => now()->addDays(3)->toDateString(), 'durasi' => 2]);

        $this->ajukan($p->id_pemesanan, $token, 4)->assertStatus(409)->assertJsonPath('code', 'UNIT_TIDAK_TERSEDIA');
        $this->assertSame(0, Pembayaran::where('jenis', 'perpanjangan')->count());
        $this->ajukan($p->id_pemesanan, $token, 2)->assertCreated();
    }

    public function test_perpanjangan_melebihi_batas_total_ditolak_422_tanpa_tagihan(): void
    {
        [$p, $token] = $this->berjalan();
        config(['rental.maks_total_biaya' => 500000]); // 2 hari x 300000 = 600000

        $this->ajukan($p->id_pemesanan, $token, 2)->assertStatus(422)->assertJsonPath('code', 'TOTAL_MELEBIHI_BATAS');
        $this->assertSame(0, Pembayaran::where('jenis', 'perpanjangan')->count());
        $this->assertSame([], app(PembayaranGateway::class)->transaksiDibuat);
    }

    public function test_bayar_ulang_perpanjangan_di_atas_batas_ditolak_422_lewat_pengaman_pusat(): void
    {
        [$p, $token] = $this->berjalan();
        $this->ajukan($p->id_pemesanan, $token, 2)->assertCreated(); // 600000, masih di bawah batas
        config(['rental.maks_total_biaya' => 500000]);

        $this->api($token, "{$p->id_pemesanan}/perpanjang/pembayaran")->assertStatus(422)->assertJsonPath('code', 'TOTAL_MELEBIHI_BATAS');
        $this->assertCount(1, app(PembayaranGateway::class)->transaksiDibuat, 'Percobaan kedua tidak sampai ke Midtrans');
        $this->assertSame(['menunggu', 'gagal'], Pembayaran::where('jenis', 'perpanjangan')->orderBy('id_pembayaran')->pluck('status')->all());
    }

    public function test_gateway_gagal_menandai_percobaan_gagal(): void
    {
        [$p, $token] = $this->berjalan();
        app(PembayaranGateway::class)->gagalBuat = true;

        $this->ajukan($p->id_pemesanan, $token)->assertStatus(502)->assertJsonPath('code', 'PEMBAYARAN_GAGAL');
        $this->assertSame('gagal', Pembayaran::where('jenis', 'perpanjangan')->sole()->status);

        app(PembayaranGateway::class)->gagalBuat = false;
        $this->ajukan($p->id_pemesanan, $token)->assertCreated(); // tidak terhalang
    }

    public function test_bayar_ulang_menerbitkan_token_baru_untuk_permintaan_yang_sama(): void
    {
        [$p, $token] = $this->berjalan();
        $this->api($token, "{$p->id_pemesanan}/perpanjang/pembayaran")->assertStatus(409); // belum ada permintaan

        $this->ajukan($p->id_pemesanan, $token, 3)->assertCreated();
        $r = $this->api($token, "{$p->id_pemesanan}/perpanjang/pembayaran")->assertOk()
            ->assertJsonPath('data.tambah_hari', 3)->assertJsonPath('data.jumlah', 900000);

        $baris = Pembayaran::where('jenis', 'perpanjangan')->orderBy('id_pembayaran')->get();
        $this->assertCount(2, $baris);
        $this->assertStringStartsWith($p->nomor.'-3-', $baris[1]->order_id_midtrans);
        $this->assertSame('snap-palsu-'.$baris[1]->order_id_midtrans, $r->json('data.midtrans.snap_token'));
        $this->assertSame(config('rental.frontend_url')."/user/pesanan/{$p->id_pemesanan}", app(PembayaranGateway::class)->transaksiDibuat[1]['urlSelesai']);

        // Yang dibayar boleh token mana pun; sisanya gagal
        $this->notif($baris[0]->order_id_midtrans, 'settlement', 900000)->assertOk();
        $this->assertSame(['lunas', 'gagal'], Pembayaran::where('jenis', 'perpanjangan')->orderBy('id_pembayaran')->pluck('status')->all());
    }

    public function test_settlement_memajukan_tanggal_menambah_total_dan_idempoten(): void
    {
        [$p, $token] = $this->berjalan();
        $unit = $p->id_kendaraan;
        $kembali = $p->tgl_kembali->copy();
        $this->ajukan($p->id_pemesanan, $token, 2)->assertCreated();
        $order = Pembayaran::where('jenis', 'perpanjangan')->value('order_id_midtrans');

        $this->notif($order, 'settlement', 600000)->assertOk();
        $this->notif($order, 'settlement', 600000)->assertOk(); // notifikasi ulang

        $p->refresh();
        $this->assertSame($kembali->addDays(2)->toDateString(), $p->tgl_kembali->toDateString());
        $this->assertSame(5, $p->durasi);
        $this->assertSame(1500000, (int) $p->total_biaya);
        $this->assertSame($unit, $p->id_kendaraan);
        $this->assertSame('berjalan', $p->status);
        $this->assertSame(1, LogAktivitas::where('objek', 'pemesanan')->where('id_objek', $p->id_pemesanan)->where('aksi', 'like', 'Perpanjangan 2 hari dibayar%')->count());

        $d = $this->api($token, (string) $p->id_pemesanan, [], 'GET')->assertOk();
        $d->assertJsonPath('data.perpanjangan.status', 'lunas')->assertJsonPath('data.perpanjangan.jumlah_hari', 2)
            ->assertJsonPath('data.perpanjangan.biaya', 600000)->assertJsonPath('data.perpanjangan.menunggu', null)
            ->assertJsonPath('data.aksi.bisa_perpanjang', true)->assertJsonPath('data.tgl_kembali', $p->tgl_kembali->toDateString());

        // Perpanjangan kedua memakai tarif harian yang sama (300000), bukan total / durasi baru yang berbeda
        $this->ajukan($p->id_pemesanan, $token, 1)->assertCreated()->assertJsonPath('data.jumlah', 300000);
    }

    public function test_expire_deny_cancel_dan_nominal_salah_tidak_mengubah_pesanan(): void
    {
        [$p, $token] = $this->berjalan();
        $kembali = $p->tgl_kembali->toDateString();

        foreach (['expire', 'deny', 'cancel'] as $status) {
            $this->ajukan($p->id_pemesanan, $token, 2)->assertCreated();
            $bayar = Pembayaran::where('jenis', 'perpanjangan')->orderByDesc('id_pembayaran')->first();
            $this->notif($bayar->order_id_midtrans, $status, 600000)->assertOk();
            $this->assertSame('gagal', $bayar->fresh()->status, $status);
        }

        $this->ajukan($p->id_pemesanan, $token, 2)->assertCreated();
        $this->notif(Pembayaran::orderByDesc('id_pembayaran')->value('order_id_midtrans'), 'settlement', 1000)->assertOk();
        $this->assertSame('menunggu', Pembayaran::orderByDesc('id_pembayaran')->value('status'));

        $p->refresh();
        $this->assertSame($kembali, $p->tgl_kembali->toDateString());
        $this->assertSame(900000, (int) $p->total_biaya);
        $this->assertSame('berjalan', $p->status);
    }

    public function test_settlement_saat_hari_tambahan_sudah_diambil_orang_lain_direfund_tanpa_ubah_pesanan(): void
    {
        [$p, $token, , $t] = $this->berjalan(1);
        $this->ajukan($p->id_pemesanan, $token, 2)->assertCreated();
        [$sari] = $this->buatPelanggan('sari@mail.test');
        $this->buatPesanan($sari, $t, ['status' => 'dikonfirmasi', 'tgl_mulai' => now()->addDay()->toDateString(), 'durasi' => 2]);
        $bayar = Pembayaran::where('jenis', 'perpanjangan')->sole();

        $this->notif($bayar->order_id_midtrans, 'settlement', 600000)->assertOk();

        $this->assertSame(900000, (int) $p->fresh()->total_biaya);
        $this->assertSame($p->tgl_kembali->toDateString(), $p->fresh()->tgl_kembali->toDateString());
        $this->assertSame('dikembalikan', $bayar->fresh()->status);
        $this->assertSame(600000, app(PembayaranGateway::class)->refundDicatat[0]['jumlah']);
    }

    public function test_pengembalian_ditolak_selama_perpanjangan_menunggu(): void
    {
        [$p, $token] = $this->berjalan();
        [$admin] = $this->buatAdmin();
        $this->ajukan($p->id_pemesanan, $token)->assertCreated();

        try {
            app(AdminPemesananService::class)->selesaikan($admin, $p->id_pemesanan, ['tgl_kembali' => now()->toDateString(), 'jam_kembali' => '10:00']);
            $this->fail('Seharusnya ditolak');
        } catch (ApiException $e) {
            $this->assertSame('PERPANJANGAN_MENUNGGU', $e->kode);
        }
        $this->assertSame('berjalan', $p->fresh()->status);
    }

    public function test_laporan_hanya_menghitung_perpanjangan_lunas_dan_nota_memuat_rinciannya(): void
    {
        [$p, $token] = $this->berjalan();
        $this->ajukan($p->id_pemesanan, $token, 2)->assertCreated();
        $laporan = fn () => app(LaporanService::class)->susun('7')['ringkasan']['total_pendapatan'];
        $this->assertSame(900000, $laporan()); // menunggu: belum dihitung

        $this->notif(Pembayaran::where('jenis', 'perpanjangan')->value('order_id_midtrans'), 'settlement', 600000)->assertOk();
        $this->assertSame(1500000, $laporan());

        $html = app(DokumenPdfService::class)->notaHtml($p->fresh());
        $this->assertStringContainsString('Perpanjangan sewa', $html);
        $this->assertStringContainsString(DokumenPdfService::rupiah(600000), $html);
        $this->assertStringContainsString($p->fresh()->tgl_kembali->toDateString(), $html);
    }

    public function test_admin_melihat_perpanjangan_di_detail(): void
    {
        [$p, $token] = $this->berjalan();
        [, $tokenAdmin] = $this->buatAdmin();
        $this->ajukan($p->id_pemesanan, $token, 2)->assertCreated();

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenAdmin)->getJson("/api/v1/admin/pemesanan/{$p->id_pemesanan}")->assertOk()
            ->assertJsonPath('data.perpanjangan.status', 'menunggu')
            ->assertJsonPath('data.riwayat_pembayaran.1.jenis', 'perpanjangan')
            ->assertJsonPath('data.riwayat_pembayaran.1.tambah_hari', 2);
    }
}
