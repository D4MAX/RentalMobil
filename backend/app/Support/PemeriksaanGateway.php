<?php

namespace App\Support;

use RuntimeException;

/**
 * Pengaman boot untuk produksi. Gateway palsu menyetujui "pembayaran" tanpa uang; APP_DEBUG=true menampilkan jejak kode di
 * halaman galat; MAIL_MAILER=log menulis token reset dan verifikasi ke laravel.log; FRONTEND_URL yang salah membuat tautan
 * di email mati tanpa galat apa pun. Tidak satu pun boleh hidup di produksi.
 */
final class PemeriksaanGateway
{
    /** Perintah artisan yang menjalankan aplikasi sungguhan (menerima uang atau memproses tugas); lainnya dibiarkan. */
    public const PERINTAH_DIPERIKSA = ['schedule:run', 'queue:work'];

    /**
     * Dipakai AppServiceProvider. Diperiksa untuk permintaan HTTP, schedule:run, dan queue:work saja; perintah artisan
     * lain (package:discover, migrate, config:cache, dan seterusnya) tidak boleh terhalang, supaya deploy tidak macet.
     *
     * @param  list<string>  $argv  argumen proses (argv[1] = nama perintah artisan)
     * @param  array<string,mixed>  $mail  isi config('mail')
     */
    public static function periksaUntukKonteks(string $lingkungan, ?string $gateway, bool $console, array $argv, bool $debug = false, array $mail = [], ?string $frontendUrl = null): void
    {
        if (self::perluDiperiksa($console, $argv)) {
            self::pastikanAman($lingkungan, $gateway, $debug, $mail, $frontendUrl);
        }
    }

    /** @param  list<string>  $argv */
    public static function perluDiperiksa(bool $console, array $argv): bool
    {
        return ! $console || in_array($argv[1] ?? null, self::PERINTAH_DIPERIKSA, true);
    }

    /**
     * Semua pelanggaran dilaporkan sekaligus dalam satu pesan, supaya tidak perlu memperbaiki satu per satu.
     *
     * @param  array<string,mixed>  $mail  isi config('mail')
     */
    public static function pastikanAman(string $lingkungan, ?string $gateway, bool $debug = false, array $mail = [], ?string $frontendUrl = null): void
    {
        if ($lingkungan !== 'production') {
            return;
        }

        $masalah = [];
        if (($gateway ?? 'palsu') !== 'midtrans') {
            $masalah[] = 'PEMBAYARAN_GATEWAY bukan "midtrans" (nilai sekarang: "'.($gateway ?? 'palsu').'"; kosong dianggap palsu). '
                .'Isi PEMBAYARAN_GATEWAY=midtrans dan MIDTRANS_SERVER_KEY di .env produksi.';
        }
        if ($debug) {
            $masalah[] = 'APP_DEBUG=true menampilkan jejak kode di halaman galat. Isi APP_DEBUG=false di .env produksi.';
        }
        array_push($masalah, ...self::masalahMail($mail));
        if (! preg_match('~^https://[^/]~i', (string) $frontendUrl) || self::hostLokal(parse_url($frontendUrl, PHP_URL_HOST))) {
            $masalah[] = 'FRONTEND_URL kosong, bukan https://, atau mengarah ke localhost (nilai sekarang: "'.$frontendUrl.'"), sehingga '
                .'tautan di email tidak bisa dibuka. Isi FRONTEND_URL dengan alamat frontend, mis. https://rental-anda.com, di .env produksi.';
        }

        if ($masalah) {
            throw new RuntimeException('Aplikasi menolak berjalan: APP_ENV=production tetapi '.implode(' | ', $masalah));
        }
    }

    /**
     * Pengaturan email yang membuat email tidak sampai ke penerima. Dipakai juga oleh perintah email:uji.
     *
     * @param  array<string,mixed>  $mail  isi config('mail')
     * @return list<string>
     */
    public static function masalahMail(array $mail): array
    {
        $masalah = [];
        $bawaan = (string) ($mail['default'] ?? '');
        $mailers = $mail['mailers'] ?? [];

        // failover dan roundrobin memakai beberapa mailer: semuanya diperiksa
        foreach ($mailers[$bawaan]['mailers'] ?? [$bawaan] as $nama) {
            $transport = $mailers[$nama]['transport'] ?? null;
            if ($transport === null || in_array($transport, ['log', 'array'], true)) {
                $masalah[] = "MAIL_MAILER={$bawaan}".($nama === $bawaan ? '' : " memuat mailer {$nama}, yang").' tidak mengirim email '
                    .'(log menulis token reset dan verifikasi ke laravel.log, array membuangnya). '
                    .'Isi MAIL_MAILER=smtp beserta MAIL_HOST, MAIL_PORT, MAIL_USERNAME, dan MAIL_PASSWORD di .env.';
            } elseif ($transport === 'smtp') {
                $url = $mailers[$nama]['url'] ?? null; // MAIL_URL mengalahkan MAIL_HOST
                $host = $url ? parse_url($url, PHP_URL_HOST) : ($mailers[$nama]['host'] ?? null);
                if (self::hostLokal($host)) {
                    $masalah[] = "MAIL_HOST kosong atau server lokal/uji (nilai sekarang: \"{$host}\"). Isi MAIL_HOST dengan server SMTP sungguhan di .env.";
                }
            }
        }

        $dari = (string) ($mail['from']['address'] ?? '');
        if (! filter_var($dari, FILTER_VALIDATE_EMAIL) || preg_match('/[@.]example\.(com|net|org)$/i', $dari)) {
            $masalah[] = "MAIL_FROM_ADDRESS kosong, tidak valid, atau alamat contoh (nilai sekarang: \"{$dari}\"). Isi MAIL_FROM_ADDRESS dengan alamat pengirim sungguhan di .env.";
        }

        return $masalah;
    }

    private static function hostLokal(mixed $host): bool
    {
        $host = strtolower(trim((string) $host, " []"));

        return in_array($host, ['', 'localhost', 'mailpit', '::1', '0.0.0.0'], true) || str_starts_with($host, '127.') || str_ends_with($host, '.localhost');
    }
}
