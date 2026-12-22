<?php

namespace App\Providers;

use App\Services\Pembayaran\MidtransGateway;
use App\Services\Pembayaran\PembayaranGateway;
use App\Services\Pembayaran\PembayaranGatewayPalsu;
use App\Support\PemeriksaanGateway;
use App\Support\PesanValidasi;
use Illuminate\Support\Facades\Validator;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // PEMBAYARAN_GATEWAY=midtrans memakai Midtrans asli; selain itu (bawaan) dan saat testing: gateway palsu.
        // Singleton agar tes bisa mengambil instance yang sama dan memeriksa catatannya.
        $this->app->singleton(PembayaranGateway::class, fn ($app) => ! $app->environment('testing') && config('midtrans.gateway') === 'midtrans'
            ? new MidtransGateway
            : new PembayaranGatewayPalsu);
    }

    public function boot(): void
    {
        // Hanya HTTP, schedule:run, dan queue:work; perintah artisan lain (package:discover, migrate, ...) dilewati
        PemeriksaanGateway::periksaUntukKonteks(
            $this->app->environment(), config('midtrans.gateway'), $this->app->runningInConsole(), $_SERVER['argv'] ?? [],
            (bool) config('app.debug'), config('mail'), config('rental.frontend_url')
        );

        // Pesan validasi Indonesia untuk semua aturan; pesan khusus dari messages() atau validate() tetap menang
        Validator::resolver(fn ($translator, $data, $rules, $messages, $attributes) => new \Illuminate\Validation\Validator(
            $translator, $data, $rules, $messages + PesanValidasi::UMUM, $attributes
        ));

        // Email dari body untuk kunci batas: huruf kecil, tanpa spasi tepi; bukan teks (mis. email[]=x) atau kosong = tidak ada batas email
        $email = fn (Request $r): string => is_string($r->input('email')) ? mb_strtolower(trim($r->input('email'))) : '';

        // Login: 20 percobaan per menit per IP (satu IP bisa dipakai banyak orang), 5 GAGAL (401) per menit per email dan IP, dan
        // 10 GAGAL per jam per email (menahan penebakan satu akun dari banyak IP); login yang berhasil hanya memakan jatah per IP
        $gagal = fn ($respons): bool => $respons->getStatusCode() === 401;
        RateLimiter::for('login', fn (Request $r) => array_values(array_filter([
            Limit::perMinute(20)->by($r->ip()),
            $email($r) !== '' ? Limit::perMinute(5)->by('email-ip:'.$email($r).'|'.$r->ip())->after($gagal) : null,
            $email($r) !== '' ? Limit::perHour(10)->by('email:'.$email($r))->after($gagal) : null,
        ])));
        // Lupa kata sandi: 5 per menit per IP, dan 3 per jam per email (menahan banjir email ke satu korban dari banyak IP)
        RateLimiter::for('lupa-password', fn (Request $r) => array_values(array_filter([
            Limit::perMinute(5)->by($r->ip()),
            $email($r) !== '' ? Limit::perHour(3)->by('email:'.$email($r)) : null,
        ])));
        // Daftar: 30 per jam per IP, dan 5 per jam per email
        RateLimiter::for('register', fn (Request $r) => array_values(array_filter([
            Limit::perHour(30)->by($r->ip()),
            $email($r) !== '' ? Limit::perHour(5)->by('email:'.$email($r)) : null,
        ])));
        // Reset kata sandi: hitungan sendiri agar salah ketik token tidak menghabiskan jatah lupa-password
        RateLimiter::for('reset-password', fn (Request $r) => Limit::perMinute(5)->by($r->ip()));
        // Kirim ulang verifikasi: 3 per jam per email (dari IP mana pun) dan 20 per jam per IP. Jatah dihitung di depan supaya
        // permintaan serentak tidak lolos; bila server gagal mengirim (503), AuthController mengembalikannya.
        RateLimiter::for('kirim-ulang', fn (Request $r) => array_values(array_filter([
            Limit::perHour(20)->by($r->ip()),
            $email($r) !== '' ? Limit::perHour(3)->by('email:'.$email($r)) : null,
        ])));
        // Sinkron status pembayaran ke Midtrans: 10 per menit per akun
        RateLimiter::for('sinkron-pembayaran', fn (Request $r) => Limit::perMinute(10)->by('akun:'.$r->user()?->id_akun));
    }
}
