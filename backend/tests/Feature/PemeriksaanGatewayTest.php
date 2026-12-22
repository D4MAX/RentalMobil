<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use App\Support\PemeriksaanGateway;
use RuntimeException;
use Tests\TestCase;

/** Pengaman boot produksi: tidak boleh memakai gateway palsu, APP_DEBUG=true, pengaturan email yang tidak mengirim, atau FRONTEND_URL salah. */
class PemeriksaanGatewayTest extends TestCase
{
    private const FE = 'https://rental.contoh.id';

    /** config('mail') yang aman untuk produksi, dengan bagian tertentu diubah. */
    private function mail(array $ubah = []): array
    {
        return array_replace_recursive(config('mail'), ['default' => 'smtp',
            'mailers' => ['smtp' => ['url' => null, 'host' => 'smtp.gmail.com']], 'from' => ['address' => 'rental@contoh.id']], $ubah);
    }

    /** Pesan penolakan produksi; string kosong bila lolos. */
    private function penolakan(array $mail, ?string $frontendUrl = self::FE): string
    {
        try {
            PemeriksaanGateway::pastikanAman('production', 'midtrans', false, $mail, $frontendUrl);
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }

        return '';
    }

    public function test_produksi_menolak_frontend_url_kosong_bukan_https_atau_localhost(): void
    {
        foreach ([null, '', 'rental.contoh.id', 'http://rental.contoh.id', 'https://', 'https:///x', 'https://localhost:3000', 'https://127.0.0.1', 'https://[::1]'] as $url) {
            $this->assertStringContainsString('FRONTEND_URL', $this->penolakan($this->mail(), $url), var_export($url, true));
        }
        $this->assertSame('', $this->penolakan($this->mail(), 'https://rental.contoh.id'));
    }

    public function test_produksi_menolak_pengaturan_mail_yang_tidak_mengirim(): void
    {
        $smtp = fn (array $isi) => $this->mail(['mailers' => ['smtp' => $isi]]);

        foreach (['log', 'array', 'tidak-ada', null] as $mailer) {
            $this->assertStringContainsString('MAIL_MAILER', $this->penolakan($this->mail(['default' => $mailer])), var_export($mailer, true));
        }
        // failover bawaan berisi smtp dan log
        $this->assertStringContainsString('MAIL_MAILER=failover memuat mailer log', $this->penolakan($this->mail(['default' => 'failover'])));
        $this->assertSame('', $this->penolakan(['mailers' => ['failover' => ['transport' => 'failover', 'mailers' => ['smtp']]] + $this->mail()['mailers'], 'default' => 'failover'] + $this->mail()));

        foreach (['', null, '127.0.0.1', 'localhost', 'LOCALHOST', 'mailpit'] as $host) {
            $this->assertStringContainsString('MAIL_HOST', $this->penolakan($smtp(['host' => $host])), var_export($host, true));
        }
        $this->assertStringContainsString('MAIL_HOST', $this->penolakan($smtp(['url' => 'smtp://u:rahasia@localhost:25'])), 'MAIL_URL mengalahkan MAIL_HOST');
        $this->assertStringNotContainsString('rahasia', $this->penolakan($smtp(['url' => 'smtp://u:rahasia@localhost:25'])));

        foreach (['', 'bukan-email', 'hello@example.com', 'a@mail.example.com'] as $dari) {
            $this->assertStringContainsString('MAIL_FROM_ADDRESS', $this->penolakan($this->mail(['from' => ['address' => $dari]])), $dari);
        }
    }

    public function test_produksi_dengan_gateway_palsu_atau_kosong_ditolak(): void
    {
        foreach (['palsu', null, ''] as $gateway) {
            try {
                PemeriksaanGateway::pastikanAman('production', $gateway);
                $this->fail('Seharusnya menolak untuk gateway: '.var_export($gateway, true));
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('PEMBAYARAN_GATEWAY', $e->getMessage());
            }
        }
    }

    public function test_lingkungan_lain_atau_produksi_dengan_midtrans_lolos(): void
    {
        PemeriksaanGateway::pastikanAman('production', 'midtrans', false, $this->mail(), self::FE);
        PemeriksaanGateway::pastikanAman('local', 'palsu');
        PemeriksaanGateway::pastikanAman('staging', 'palsu');
        PemeriksaanGateway::pastikanAman('testing', 'palsu');
        $this->addToAssertionCount(1);
    }

    public function test_service_provider_memakai_pemeriksaan_saat_boot(): void
    {
        $this->app['env'] = 'production';
        config(['midtrans.gateway' => 'palsu']);
        $asli = $_SERVER['argv'] ?? [];
        $_SERVER['argv'] = ['artisan', 'queue:work'];

        try {
            $this->expectException(RuntimeException::class);
            (new AppServiceProvider($this->app))->boot();
        } finally {
            $_SERVER['argv'] = $asli;
        }
    }

    public function test_service_provider_lolos_di_produksi_dengan_midtrans(): void
    {
        $this->app['env'] = 'production';
        config(['midtrans.gateway' => 'midtrans', 'app.debug' => false, 'mail' => $this->mail(), 'rental.frontend_url' => self::FE]);
        $asli = $_SERVER['argv'] ?? [];
        $_SERVER['argv'] = ['artisan', 'schedule:run'];

        try {
            (new AppServiceProvider($this->app))->boot();
            $this->addToAssertionCount(1);
        } finally {
            $_SERVER['argv'] = $asli;
        }
    }

    public function test_hanya_http_schedule_run_dan_queue_work_yang_diperiksa(): void
    {
        $this->assertTrue(PemeriksaanGateway::perluDiperiksa(false, []), 'permintaan HTTP');
        $this->assertTrue(PemeriksaanGateway::perluDiperiksa(true, ['artisan', 'schedule:run']));
        $this->assertTrue(PemeriksaanGateway::perluDiperiksa(true, ['artisan', 'queue:work', '--tries=3']));

        foreach (['package:discover', 'migrate', 'config:cache', 'route:cache', 'optimize', 'key:generate', 'schedule:list', 'tinker', 'pemesanan:batalkan-kedaluwarsa'] as $perintah) {
            $this->assertFalse(PemeriksaanGateway::perluDiperiksa(true, ['artisan', $perintah]), $perintah);
        }
        $this->assertFalse(PemeriksaanGateway::perluDiperiksa(true, ['artisan']), 'tanpa perintah');
    }

    public function test_produksi_gateway_palsu_ditolak_untuk_http_dan_schedule_run_tetapi_bukan_package_discover(): void
    {
        // HTTP dan schedule:run: ditolak
        foreach ([[false, []], [true, ['artisan', 'schedule:run']], [true, ['artisan', 'queue:work']]] as [$console, $argv]) {
            try {
                PemeriksaanGateway::periksaUntukKonteks('production', 'palsu', $console, $argv);
                $this->fail('Seharusnya menolak: '.json_encode($argv));
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }

        // Perintah artisan lain tidak boleh terhalang
        PemeriksaanGateway::periksaUntukKonteks('production', 'palsu', true, ['artisan', 'package:discover']);
        PemeriksaanGateway::periksaUntukKonteks('production', null, true, ['artisan', 'migrate', '--force']);
        $this->addToAssertionCount(1);
    }

    public function test_service_provider_membaca_perintah_dari_argv_proses(): void
    {
        $this->app['env'] = 'production';
        config(['midtrans.gateway' => 'palsu']);
        $asli = $_SERVER['argv'] ?? [];

        try {
            // package:discover: lolos walau gateway palsu di produksi
            $_SERVER['argv'] = ['artisan', 'package:discover', '--ansi'];
            (new AppServiceProvider($this->app))->boot();

            // schedule:run: ditolak
            $_SERVER['argv'] = ['artisan', 'schedule:run'];
            $this->expectException(RuntimeException::class);
            (new AppServiceProvider($this->app))->boot();
        } finally {
            $_SERVER['argv'] = $asli;
        }
    }

    public function test_produksi_dengan_debug_menyala_atau_mailer_log_ditolak_dengan_pesan_jelas(): void
    {
        try {
            PemeriksaanGateway::pastikanAman('production', 'midtrans', true, $this->mail(), self::FE);
            $this->fail('APP_DEBUG=true di produksi harus ditolak');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('APP_DEBUG=true', $e->getMessage());
            $this->assertStringContainsString('APP_DEBUG=false', $e->getMessage(), 'pesan memberi tahu cara memperbaiki');
            $this->assertStringNotContainsString('PEMBAYARAN_GATEWAY', $e->getMessage(), 'hanya yang melanggar yang disebut');
        }

        try {
            PemeriksaanGateway::pastikanAman('production', 'midtrans', false, $this->mail(['default' => 'log']), self::FE);
            $this->fail('MAIL_MAILER=log di produksi harus ditolak');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('MAIL_MAILER=log', $e->getMessage());
            $this->assertStringContainsString('MAIL_MAILER=smtp', $e->getMessage());
            $this->assertStringNotContainsString('APP_DEBUG', $e->getMessage());
        }
    }

    public function test_semua_pelanggaran_produksi_dilaporkan_sekaligus(): void
    {
        try {
            PemeriksaanGateway::pastikanAman('production', 'palsu', true, $this->mail(['default' => 'log', 'from' => ['address' => 'hello@example.com']]), 'http://localhost:3000');
            $this->fail('Seharusnya menolak');
        } catch (RuntimeException $e) {
            foreach (['PEMBAYARAN_GATEWAY', 'APP_DEBUG=true', 'MAIL_MAILER=log', 'MAIL_FROM_ADDRESS', 'FRONTEND_URL'] as $kata) {
                $this->assertStringContainsString($kata, $e->getMessage());
            }
        }
    }

    public function test_produksi_aman_dan_lingkungan_lain_bebas_debug_dan_mailer_log(): void
    {
        PemeriksaanGateway::pastikanAman('production', 'midtrans', false, $this->mail(), self::FE);
        foreach (['local', 'staging', 'testing'] as $lingkungan) {
            PemeriksaanGateway::pastikanAman($lingkungan, 'palsu', true, $this->mail(['default' => 'log']), '');
        }
        // Perintah artisan yang tidak diperiksa tidak terhalang walau pelanggaran ada
        PemeriksaanGateway::periksaUntukKonteks('production', 'midtrans', true, ['artisan', 'migrate', '--force'], true, $this->mail(['default' => 'log']), '');
        $this->addToAssertionCount(1);
    }

    public function test_service_provider_menolak_boot_produksi_dengan_debug_menyala_atau_mailer_log(): void
    {
        $this->app['env'] = 'production';
        config(['midtrans.gateway' => 'midtrans', 'mail' => $this->mail(), 'rental.frontend_url' => self::FE]);
        $asli = $_SERVER['argv'] ?? [];
        $_SERVER['argv'] = ['artisan', 'schedule:run'];

        try {
            config(['app.debug' => true, 'mail.default' => 'smtp']);
            try {
                (new AppServiceProvider($this->app))->boot();
                $this->fail('APP_DEBUG=true harus menghentikan boot');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('APP_DEBUG=true', $e->getMessage());
            }

            config(['app.debug' => false, 'mail.default' => 'log']);
            try {
                (new AppServiceProvider($this->app))->boot();
                $this->fail('MAIL_MAILER=log harus menghentikan boot');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('MAIL_MAILER=log', $e->getMessage());
            }

            config(['mail.default' => 'smtp']);
            (new AppServiceProvider($this->app))->boot();
            $this->addToAssertionCount(1);
        } finally {
            $_SERVER['argv'] = $asli;
        }
    }
}
