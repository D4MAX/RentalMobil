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
use Tests\Concerns\TangkapLog;
use Tests\TestCase;

/** POST /pemesanan/{id}/sinkron-pembayaran: cadangan webhook, memakai MidtransGateway asli dengan HTTP di-fake. */
class SinkronPembayaranTest extends TestCase
{
    use BuatDataPemesanan, RefreshDatabase, TangkapLog;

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
        $this->tangkapLog();
        Http::fake(['*' => Http::response(['status_code' => '404', 'status_message' => "Transaction doesn't exist."], 404)]);
        $this->sinkron()->assertOk()->assertJsonPath('data.status', 'menunggu_pembayaran')->assertJsonPath('meta.midtrans_terjangkau', true);
        $this->assertSame([], $this->logLevel('error'), '404 adalah keadaan normal, bukan ERROR');
        $this->assertCount(1, $this->logLevel('info'));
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
        $this->tangkapLog();
        Http::fake(['*' => Http::response(['status_code' => '500', 'status_message' => 'Internal'], 500)]);
        $this->sinkron()->assertOk()->assertJsonPath('data.status', 'menunggu_pembayaran')->assertJsonPath('meta.midtrans_terjangkau', false);
        $this->assertSame('menunggu', $this->p->pembayaran->first()->fresh()->status);
        $this->assertCount(1, $this->logLevel('error'), '5xx tetap ERROR');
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

    // ---- DANA: Get Status Midtrans hanya menerima transaction_id (kasus PSN-0017) ----

    private const TRX = '9d6a3c51-7e0b-4c8e-9f1a-2b3c4d5e6f70';

    /** Seperti sandbox asli: order_id dijawab HTTP 200 + status_code 404; transaction_id dijawab settlement DANA. */
    private function midtransDana(?string $orderIdDiJawaban = null): void
    {
        Http::fake(function (Request $r) use ($orderIdDiJawaban) {
            if (str_contains($r->url(), '/v2/'.self::TRX.'/status')) {
                return Http::response(['status_code' => '200', 'transaction_id' => self::TRX, 'order_id' => $orderIdDiJawaban ?? $this->order,
                    'gross_amount' => '600000.00', 'transaction_status' => 'settlement', 'payment_type' => 'dana']);
            }

            return Http::response(['status_code' => '404', 'status_message' => "Transaction doesn't exist."], 200);
        });
    }

    private function sinkronDengan(array $isi)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->token)->postJson('/api/v1/pemesanan/'.$this->p->id_pemesanan.'/sinkron-pembayaran', $isi);
    }

    public function test_dana_tanpa_transaction_id_tidak_bisa_dikonfirmasi_lewat_order_id(): void
    {
        $this->midtransDana();

        // Reproduksi bug: settlement di Midtrans, tetapi order_id dijawab "tidak ada"
        $this->sinkron()->assertOk()->assertJsonPath('data.status', 'menunggu_pembayaran')->assertJsonPath('meta.midtrans_terjangkau', true);
    }

    public function test_dana_dengan_transaction_id_dikonfirmasi_dan_id_disimpan_untuk_sinkron_berikutnya(): void
    {
        $this->midtransDana();

        $this->sinkronDengan(['transaction_id' => self::TRX])->assertOk()
            ->assertJsonPath('data.status', 'dikonfirmasi')
            ->assertJsonPath('data.pembayaran.status', 'lunas')
            ->assertJsonPath('data.pembayaran.metode', 'dana');
        $this->assertSame(self::TRX, $this->p->pembayaran->first()->fresh()->transaction_id_midtrans);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.sandbox.midtrans.com/v2/'.self::TRX.'/status');
    }

    public function test_dana_pending_lalu_settlement_memakai_transaction_id_tersimpan(): void
    {
        $tahap = 'pending';
        Http::fake(function (Request $r) use (&$tahap) {
            if (str_contains($r->url(), self::TRX)) {
                return Http::response(['status_code' => '201', 'transaction_id' => self::TRX, 'order_id' => $this->order,
                    'gross_amount' => '600000.00', 'transaction_status' => $tahap, 'payment_type' => 'dana']);
            }

            return Http::response(['status_code' => '404', 'status_message' => "Transaction doesn't exist."], 200);
        });

        $this->sinkronDengan(['transaction_id' => self::TRX])->assertOk()->assertJsonPath('data.status', 'menunggu_pembayaran');
        $this->assertSame(self::TRX, $this->p->pembayaran->first()->fresh()->transaction_id_midtrans);

        // Sinkron berikutnya tanpa transaction_id (mis. buka ulang halaman detail) tetap bisa
        $tahap = 'settlement';
        $this->sinkron()->assertOk()->assertJsonPath('data.status', 'dikonfirmasi');
    }

    public function test_transaction_id_milik_pesanan_lain_tidak_berefek(): void
    {
        $this->midtransDana('PSN-9999-1-zzzzzz'); // Midtrans menjawab transaksi milik order lain

        $this->sinkronDengan(['transaction_id' => self::TRX])->assertOk()->assertJsonPath('data.status', 'menunggu_pembayaran');
        $this->assertNull($this->p->pembayaran->first()->fresh()->transaction_id_midtrans);
    }

    public function test_transaction_id_tidak_valid_422(): void
    {
        Http::fake();
        $this->sinkronDengan(['transaction_id' => '../../v2/lain'])->assertStatus(422)
            ->assertJsonPath('errors.transaction_id.0', 'transaction_id hanya boleh berisi huruf, angka, dan tanda hubung');
        $this->sinkronDengan(['transaction_id' => str_repeat('a', 65)])->assertStatus(422);
        Http::assertNothingSent();
    }
}
