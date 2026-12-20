<?php

namespace Tests\Feature;

use App\Models\Pembayaran;
use App\Models\Pemesanan;
use App\Services\Pembayaran\MidtransGateway;
use App\Services\Pembayaran\PembayaranGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuatDataPemesanan;
use Tests\TestCase;

/** POST /pemesanan/{id}/sinkron-pembayaran: cadangan webhook, memakai MidtransGateway asli dengan HTTP di-fake. */
class SinkronPembayaranTest extends TestCase
{
    use BuatDataPemesanan, RefreshDatabase;

    private Pemesanan $p;

    private string $order;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        config(['midtrans.server_key' => 'SB-Mid-server-contoh', 'midtrans.api_url' => 'https://api.sandbox.midtrans.com']);
        $this->app->instance(PembayaranGateway::class, new MidtransGateway);

        [$pelanggan, $this->token] = $this->buatPelanggan();
        $this->p = $this->buatPesanan($pelanggan, $this->buatTipe(1));
        $this->order = $this->p->pembayaran->first()->order_id_midtrans;
    }

    private function midtrans(string $status, array $ubah = []): void
    {
        Http::fake(['api.sandbox.midtrans.com/*' => Http::response($ubah + [
            'status_code' => '200', 'order_id' => $this->order, 'gross_amount' => '600000.00',
            'transaction_status' => $status, 'payment_type' => 'qris',
        ])]);
    }

    private function sinkron(?string $token = null, ?int $id = null)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token ?? $this->token)->postJson('/api/v1/pemesanan/'.($id ?? $this->p->id_pemesanan).'/sinkron-pembayaran');
    }

    public function test_settlement_mengonfirmasi_pesanan_dan_memanggil_endpoint_status(): void
    {
        $this->midtrans('settlement');

        $this->sinkron()->assertOk()
            ->assertJsonPath('data.status', 'dikonfirmasi')
            ->assertJsonPath('data.pembayaran.status', 'lunas')
            ->assertJsonPath('data.pembayaran.metode', 'qris')
            ->assertJsonPath('meta.midtrans_terjangkau', true);

        Http::assertSent(fn (Request $r) => $r->method() === 'GET'
            && $r->url() === "https://api.sandbox.midtrans.com/v2/{$this->order}/status"
            && $r->hasHeader('Authorization', 'Basic '.base64_encode('SB-Mid-server-contoh:')));
    }

    public function test_pending_tidak_mengubah(): void
    {
        $this->midtrans('pending', ['status_code' => '201']);
        $this->sinkron()->assertOk()->assertJsonPath('data.status', 'menunggu_pembayaran')->assertJsonPath('data.pembayaran.status', 'menunggu')
            ->assertJsonPath('meta.midtrans_terjangkau', true);
    }

    /** Pelanggan belum memilih metode bayar: Midtrans menjawab 404 (bukan galat) */
    public function test_belum_ada_transaksi_tidak_mengubah(): void
    {
        Http::fake(['*' => Http::response(['status_code' => '404', 'status_message' => "Transaction doesn't exist."], 404)]);
        $this->sinkron()->assertOk()->assertJsonPath('data.status', 'menunggu_pembayaran')->assertJsonPath('meta.midtrans_terjangkau', true);
    }

    public function test_expire_membatalkan_pesanan(): void
    {
        $this->midtrans('expire', ['status_code' => '407']);

        $this->sinkron()->assertOk()->assertJsonPath('data.status', 'dibatalkan')->assertJsonPath('data.pembayaran.status', 'gagal');
    }

    public function test_panggilan_ganda_dan_setelah_webhook_tidak_berefek_ganda(): void
    {
        $this->midtrans('settlement');
        $this->sinkron()->assertOk();
        $this->sinkron()->assertOk()->assertJsonPath('data.status', 'dikonfirmasi');

        // Pembayaran sudah lunas: tidak ada lagi yang ditanyakan ke Midtrans, log konfirmasi hanya sekali
        Http::assertSentCount(1);
        $this->assertSame(1, \App\Models\LogAktivitas::where('id_objek', $this->p->id_pemesanan)->where('aksi', 'like', 'Pembayaran berhasil%')->count());
        $this->assertSame(['lunas'], Pembayaran::where('id_pemesanan', $this->p->id_pemesanan)->pluck('status')->all());
    }

    public function test_akun_lain_dan_admin_ditolak(): void
    {
        $this->midtrans('settlement');
        [, $tokenLain] = $this->buatPelanggan('lain@mail.test');
        [, $tokenAdmin] = $this->buatAdmin();

        $this->sinkron($tokenLain)->assertNotFound()->assertJsonPath('code', 'TIDAK_DITEMUKAN');
        $this->sinkron($tokenAdmin)->assertForbidden()->assertJsonPath('code', 'AKSES_DITOLAK');
        $this->sinkron(null, 99999)->assertNotFound();
        Http::assertNothingSent();
        $this->assertSame('menunggu_pembayaran', $this->p->fresh()->status);
    }

    public function test_midtrans_galat_tidak_mengubah_data_dan_bukan_500(): void
    {
        Http::fake(['*' => Http::response(['status_code' => '500', 'status_message' => 'Internal'], 500)]);
        $this->sinkron()->assertOk()->assertJsonPath('data.status', 'menunggu_pembayaran')->assertJsonPath('meta.midtrans_terjangkau', false);
        $this->assertSame('menunggu', $this->p->pembayaran->first()->fresh()->status);
    }

    public function test_midtrans_timeout_tidak_mengubah_data_dan_bukan_500(): void
    {
        Http::fake(['*' => fn () => throw new ConnectionException('timeout')]);
        $this->sinkron()->assertOk()->assertJsonPath('data.pembayaran.status', 'menunggu')->assertJsonPath('meta.midtrans_terjangkau', false);
        $this->assertSame('menunggu_pembayaran', $this->p->fresh()->status);
    }

    public function test_server_key_kosong_tidak_500(): void
    {
        config(['midtrans.server_key' => null]);
        Http::fake();
        $this->sinkron()->assertOk()->assertJsonPath('meta.midtrans_terjangkau', false);
        Http::assertNothingSent();
    }

    public function test_nominal_tidak_cocok_diabaikan_seperti_webhook(): void
    {
        $this->midtrans('settlement', ['gross_amount' => '1.00']);

        $this->sinkron()->assertOk()->assertJsonPath('data.status', 'menunggu_pembayaran');
    }

    public function test_throttle_10_per_menit_per_akun(): void
    {
        $this->midtrans('pending', ['status_code' => '201']);
        for ($i = 0; $i < 10; $i++) {
            $this->sinkron()->assertOk();
        }
        $this->sinkron()->assertStatus(429)->assertJsonPath('code', 'TERLALU_BANYAK_PERCOBAAN');
    }
}
