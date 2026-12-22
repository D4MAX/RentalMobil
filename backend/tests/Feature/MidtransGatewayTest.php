<?php

namespace Tests\Feature;

use App\Services\Pembayaran\MidtransGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\TangkapLog;
use Tests\TestCase;

/** Implementasi Midtrans asli, tanpa jaringan: hanya bentuk permintaan ke Snap sandbox yang diperiksa. */
class MidtransGatewayTest extends TestCase
{
    use TangkapLog;

    private const PEMBELI = ['nama' => 'Budi', 'email' => 'budi@mail.test', 'no_hp' => '0812345678'];

    public function test_mengirim_permintaan_snap_sandbox_dengan_basic_auth_dan_kedaluwarsa_sesuai_sisa_waktu(): void
    {
        config(['midtrans.server_key' => 'SB-Mid-server-contoh', 'midtrans.is_production' => false]);
        Http::fake(['app.sandbox.midtrans.com/*' => Http::response(['token' => 'tok-123', 'redirect_url' => 'x'], 201)]);

        $t = (new MidtransGateway)->buatTransaksi('PSN-0015-1', 900000, self::PEMBELI, 45, 'http://fe.test/user/pesanan/15/bayar');

        $this->assertSame(['PSN-0015-1', 'tok-123'], [$t->orderId, $t->snapToken]);
        Http::assertSent(function (Request $r) {
            return $r->url() === 'https://app.sandbox.midtrans.com/snap/v1/transactions'
                && $r->hasHeader('Authorization', 'Basic '.base64_encode('SB-Mid-server-contoh:'))
                && $r['transaction_details'] === ['order_id' => 'PSN-0015-1', 'gross_amount' => 900000]
                && $r['expiry'] === ['unit' => 'minutes', 'duration' => 45]
                && $r['callbacks'] === ['finish' => 'http://fe.test/user/pesanan/15/bayar']
                && $r['customer_details']['email'] === 'budi@mail.test';
        });
    }

    public function test_galat_midtrans_atau_kunci_kosong_melempar_exception(): void
    {
        config(['midtrans.server_key' => 'SB-Mid-server-contoh']);
        Http::fake(['*' => Http::response(['error_messages' => ['x']], 401)]);
        try {
            (new MidtransGateway)->buatTransaksi('PSN-1-1', 1000, self::PEMBELI, 60, 'http://fe.test/x');
            $this->fail('Seharusnya melempar exception');
        } catch (\Illuminate\Http\Client\RequestException) {
            $this->addToAssertionCount(1);
        }

        config(['midtrans.server_key' => null]);
        $this->expectException(\RuntimeException::class);
        (new MidtransGateway)->buatTransaksi('PSN-1-1', 1000, self::PEMBELI, 60, 'http://fe.test/x');
    }

    /** 404 "Transaction doesn't exist": pesanan belum pernah dibayar. Bukan galat: INFO satu baris, tanpa exception. */
    public function test_transaksi_belum_ada_404_dicatat_info_bukan_error(): void
    {
        $this->tangkapLog();
        config(['midtrans.server_key' => 'SB-Mid-server-contoh', 'midtrans.api_url' => 'https://api.sandbox.midtrans.com']);
        Http::fake(['*' => Http::response(['status_code' => '404', 'status_message' => "Transaction doesn't exist."], 404)]);

        (new MidtransGateway)->batalkanTransaksi('PSN-0015-1-k3x9aq');
        $this->assertNull((new MidtransGateway)->statusTransaksi('PSN-0015-1-k3x9aq'));

        $this->assertSame([], $this->logLevel('error'));
        $info = $this->logLevel('info');
        $this->assertCount(2, $info);
        $this->assertSame(['order_id' => 'PSN-0015-1'], $info[0]->context, 'Akhiran acak tidak ikut ke log, tanpa exception/stacktrace');
        $this->assertStringNotContainsString("\n", $info[0]->message);

        // Kode 404 di body walau HTTP 200 sama saja
        Http::fake(['*' => Http::response(['status_code' => '404', 'status_message' => "Transaction doesn't exist."], 200)]);
        (new MidtransGateway)->batalkanTransaksi('PSN-0016-1');
        $this->assertSame([], $this->logLevel('error'));
    }

    public function test_galat_lain_pada_batal_dan_status_tetap_dilempar(): void
    {
        config(['midtrans.server_key' => 'SB-Mid-server-contoh', 'midtrans.api_url' => 'https://api.sandbox.midtrans.com']);
        Http::fake(['*' => Http::response(['status_code' => '401', 'status_message' => 'Unauthorized'], 401)]);

        foreach ([fn () => (new MidtransGateway)->batalkanTransaksi('PSN-1-1'), fn () => (new MidtransGateway)->statusTransaksi('PSN-1-1')] as $panggil) {
            try {
                $panggil();
                $this->fail('Seharusnya melempar exception');
            } catch (\Illuminate\Http\Client\RequestException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_batalkan_transaksi_memakai_endpoint_cancel_tanpa_body(): void
    {
        config(['midtrans.server_key' => 'SB-Mid-server-contoh', 'midtrans.api_url' => 'https://api.sandbox.midtrans.com']);
        Http::fake(['api.sandbox.midtrans.com/*' => Http::response(['status_code' => '200', 'transaction_status' => 'cancel'], 200)]);

        (new MidtransGateway)->batalkanTransaksi('PSN-0015-1');

        Http::assertSent(fn (Request $r) => $r->method() === 'POST'
            && $r->url() === 'https://api.sandbox.midtrans.com/v2/PSN-0015-1/cancel'
            && $r->hasHeader('Authorization', 'Basic '.base64_encode('SB-Mid-server-contoh:')));
    }

    public function test_penolakan_di_body_walau_http_200_dianggap_gagal(): void
    {
        config(['midtrans.server_key' => 'SB-Mid-server-contoh', 'midtrans.api_url' => 'https://api.sandbox.midtrans.com']);
        // Core API memakai status_code di body: 412 = status transaksi tak bisa diubah, 406 = refund ganda
        Http::fake(['*' => Http::response(['status_code' => '412', 'status_message' => 'Merchant cannot modify the status of the transaction'], 200)]);

        foreach ([
            fn () => (new MidtransGateway)->batalkanTransaksi('PSN-1-1'),
            fn () => (new MidtransGateway)->refund('PSN-1-1', 1000, 'x'),
        ] as $panggil) {
            try {
                $panggil();
                $this->fail('Seharusnya melempar exception');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('412', $e->getMessage());
            }
        }
    }

    public function test_refund_http_error_melempar_exception(): void
    {
        config(['midtrans.server_key' => 'SB-Mid-server-contoh']);
        Http::fake(['*' => Http::response(['status_code' => '406'], 406)]);

        $this->expectException(\Illuminate\Http\Client\RequestException::class);
        (new MidtransGateway)->refund('PSN-1-1', 1000, 'x');
    }

    public function test_refund_memakai_endpoint_core_api_dengan_kunci_tetap(): void
    {
        config(['midtrans.server_key' => 'SB-Mid-server-contoh', 'midtrans.is_production' => false]);
        config(['midtrans.api_url' => 'https://api.sandbox.midtrans.com']);
        Http::fake(['api.sandbox.midtrans.com/*' => Http::response(['status_code' => '200'], 200)]);

        (new MidtransGateway)->refund('PSN-0015-1', 900000, 'Unit tidak tersedia');

        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.sandbox.midtrans.com/v2/PSN-0015-1/refund'
            && $r['amount'] === 900000 && $r['refund_key'] === 'refund-PSN-0015-1');
    }
}
