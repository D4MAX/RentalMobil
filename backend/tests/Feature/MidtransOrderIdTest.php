<?php

namespace Tests\Feature;

use App\Models\Pembayaran;
use App\Services\RefundService;
use App\Services\Pembayaran\MidtransGateway;
use App\Services\Pembayaran\PembayaranGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuatDataPemesanan;
use Tests\TestCase;

/** order_id Midtrans unik (akhiran acak) walau nomor pesanan berulang; format lama tetap dikenali. Gateway asli, Http di-fake. */
class MidtransOrderIdTest extends TestCase
{
    use BuatDataPemesanan, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['midtrans.server_key' => 'SB-Mid-server-contoh']);
        $this->app->singleton(PembayaranGateway::class, MidtransGateway::class);
        Http::fake(['*' => Http::response(['token' => 'tok', 'redirect_url' => 'x'], 201)]);
    }

    private function bayar(int $id, string $token)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->postJson("/api/v1/pemesanan/{$id}/pembayaran");
    }

    private function notif(string $orderId, string $status)
    {
        $d = ['order_id' => $orderId, 'status_code' => '200', 'gross_amount' => '600000.00', 'transaction_status' => $status, 'payment_type' => 'qris'];
        $d['signature_key'] = hash('sha512', $orderId.'200600000.00'.config('midtrans.server_key'));

        return $this->postJson('/api/v1/webhook/midtrans', $d);
    }

    public function test_dua_tagihan_untuk_pesanan_sama_punya_order_id_berbeda_dan_tersimpan_utuh(): void
    {
        [$budi, $token] = $this->buatPelanggan();
        $p = $this->buatPesanan($budi, $this->buatTipe());

        $this->bayar($p->id_pemesanan, $token)->assertOk();
        $this->bayar($p->id_pemesanan, $token)->assertOk();

        $terkirim = [];
        Http::assertSent(function ($r) use (&$terkirim) {
            $terkirim[] = $r['transaction_details']['order_id'];

            return true;
        });
        $this->assertCount(2, array_unique($terkirim));
        foreach ($terkirim as $id) {
            $this->assertMatchesRegularExpression('/^'.$p->nomor.'-\d-[a-z0-9]{6}$/', $id);
            $this->assertLessThanOrEqual(50, strlen($id));
        }
        // yang dikirim = yang tersimpan (baris 1 dari factory lama tanpa akhiran)
        $tersimpan = Pembayaran::where('id_pemesanan', $p->id_pemesanan)->orderBy('id_pembayaran')->pluck('order_id_midtrans')->all();
        $this->assertSame($terkirim, array_slice($tersimpan, 1));
        $this->assertSame($p->nomor, $p->fresh()->nomor); // nomor tampilan tidak berubah
    }

    public function test_webhook_order_id_baru_dan_lama_cocok_ke_pembayaran_yang_benar(): void
    {
        [$budi, $token] = $this->buatPelanggan();
        $p = $this->buatPesanan($budi, $this->buatTipe()); // order_id lama: PSN-000X-1
        $this->bayar($p->id_pemesanan, $token)->assertOk(); // order_id baru
        [$lama, $baru] = Pembayaran::where('id_pemesanan', $p->id_pemesanan)->orderBy('id_pembayaran')->get()->all();
        $this->assertSame($p->nomor.'-1', $lama->order_id_midtrans);

        $this->notif($baru->order_id_midtrans, 'settlement')->assertOk();
        $this->assertSame('lunas', $baru->fresh()->status);
        $this->assertSame('dikonfirmasi', $p->fresh()->status);
        $this->assertNotSame('lunas', $lama->fresh()->status);

        // order_id lama tetap dikenali (jawaban 200, tidak error)
        $this->notif($lama->order_id_midtrans, 'expire')->assertOk();
    }

    public function test_kode_pembayaran_memotong_akhiran_acak_tapi_tidak_order_id_lama(): void
    {
        $this->assertSame('PSN-0014-1', Pembayaran::kodeDari('PSN-0014-1-t7vjyb'));
        $this->assertSame('PSN-0014-12', Pembayaran::kodeDari('PSN-0014-12-0a9z8x'));
        $this->assertSame('PSN-0014-1', Pembayaran::kodeDari('PSN-0014-1'));
        $this->assertSame('PSN-0014', Pembayaran::kodeDari('PSN-0014'));
        $this->assertNull(Pembayaran::kodeDari(null));
        $this->assertSame('PSN-0014-2', (new Pembayaran(['order_id_midtrans' => 'PSN-0014-2-abc123']))->kode_pembayaran);
    }

    public function test_nota_pelanggan_tanpa_akhiran_acak_dan_respons_admin_memuat_order_id_lengkap(): void
    {
        [$budi, $token] = $this->buatPelanggan();
        [, $tokenAdmin] = $this->buatAdmin();
        $p = $this->buatPesanan($budi, $this->buatTipe());
        $b = Pembayaran::where('id_pemesanan', $p->id_pemesanan)->first();
        $b->update(['order_id_midtrans' => $p->nomor.'-1-t7vjyb', 'status' => 'lunas', 'tgl_bayar' => now()]);

        $html = app(\App\Services\DokumenPdfService::class)->notaHtml($p->fresh());
        $this->assertStringContainsString($p->nomor.'-1', $html);
        $this->assertStringNotContainsString('t7vjyb', $html);
        $this->assertStringContainsString('Brio 2022', $html); // nota menulis "Nama Tahun"

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson("/api/v1/pemesanan/{$p->id_pemesanan}")
            ->assertJsonPath('data.pembayaran.kode_pembayaran', $p->nomor.'-1')->assertJsonMissingPath('data.pembayaran.order_id');

        $this->app['auth']->forgetGuards();
        $r = $this->withToken($tokenAdmin)->getJson("/api/v1/admin/pemesanan/{$p->id_pemesanan}")->assertOk()->assertJsonPath('data.tipe.tahun', 2022);
        $this->assertSame($p->nomor.'-1-t7vjyb', $r->json('data.riwayat_pembayaran.0.order_id'));
        $this->assertSame($p->nomor.'-1', $r->json('data.riwayat_pembayaran.0.kode_pembayaran'));
    }

    public function test_refund_memakai_order_id_tersimpan(): void
    {
        [$budi, $token] = $this->buatPelanggan();
        $p = $this->buatPesanan($budi, $this->buatTipe());
        $this->bayar($p->id_pemesanan, $token)->assertOk();
        $baru = Pembayaran::where('id_pemesanan', $p->id_pemesanan)->orderByDesc('id_pembayaran')->first();
        $baru->update(['status' => 'lunas', 'metode' => 'qris', 'tgl_bayar' => now()]);

        app(RefundService::class)->lewatMidtrans($baru->id_pembayaran, $baru->order_id_midtrans, 600000, 'uji');

        Http::assertSent(fn ($r) => $r->url() === 'https://api.sandbox.midtrans.com/v2/'.$baru->order_id_midtrans.'/refund');
    }
}
