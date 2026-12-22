<?php

namespace Tests\Feature;

use App\Mail\TautanAksi;
use App\Models\Akun;
use App\Models\Pelanggan;
use App\Models\PendaftaranTertunda;
use App\Models\TokenAkun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/** Email verifikasi: kegagalan kirim tidak boleh jadi 500 dan harus terlihat oleh pemanggil. Email tak terdaftar dijawab 404 (keputusan produk: pesan jelas untuk pengguna). */
class KirimEmailVerifikasiTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1';

    private function register(array $isi)
    {
        $server = $this->transformHeadersToServerVars(['Accept' => 'application/json', 'Content-Type' => 'multipart/form-data']);

        return $this->call('POST', self::API.'/auth/register', $isi, [], [], $server);
    }

    private function dataDaftar(): array
    {
        return [
            'nama' => 'Budi', 'email' => 'budi@mail.test', 'no_hp' => '081234567890', 'provinsi' => 'Jawa Timur', 'kota' => 'Kota Malang',
            'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
        ];
    }

    private function akunBelumVerifikasi(string $email = 'budi@mail.test'): Akun
    {
        $akun = Akun::create(['email' => $email, 'password' => 'abc12345', 'role' => 'user']);
        Pelanggan::create(['id_akun' => $akun->id_akun, 'nama' => 'Budi', 'no_hp' => '0812345678', 'provinsi' => 'Jawa Timur', 'kota' => 'Kota Malang']);

        return $akun;
    }

    public function test_register_tetap_201_walau_email_gagal_dikirim_dan_datanya_tersimpan(): void
    {
        Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP mati'));

        $this->register($this->dataDaftar())->assertCreated()->assertJsonPath('data.email', 'budi@mail.test')
            ->assertJsonPath('data.email_terkirim', false)
            ->assertJsonPath('message', 'Pendaftaran tersimpan, tetapi email verifikasi belum terkirim. Coba kirim ulang');

        $this->assertSame(0, Akun::count(), 'Akun baru dibuat setelah verifikasi');
        $this->assertSame(1, PendaftaranTertunda::where('email', 'budi@mail.test')->count(), 'Data dan tautan tersimpan: pelanggan bisa meminta kirim ulang');
    }

    public function test_kirim_ulang_untuk_pendaftaran_tertunda_membuat_token_baru_dan_data_tetap(): void
    {
        Mail::fake();
        $this->register($this->dataDaftar())->assertCreated();
        $sebelum = PendaftaranTertunda::sole();
        $this->travel(9)->minutes();

        $this->postJson(self::API.'/auth/kirim-ulang-verifikasi', ['email' => 'budi@mail.test'])
            ->assertOk()->assertJsonPath('message', 'Tautan verifikasi dikirim');

        $sesudah = PendaftaranTertunda::sole();
        $this->assertNotSame($sebelum->token_hash, $sesudah->token_hash);
        $this->assertTrue($sesudah->kedaluwarsa_at->gt($sebelum->kedaluwarsa_at), 'Masa berlaku dihitung ulang');
        $this->assertSame([$sebelum->nama, $sebelum->password, $sebelum->created_at->toIso8601String()],
            [$sesudah->nama, $sesudah->password, $sesudah->created_at->toIso8601String()], 'Data dan waktu daftar (jendela) tetap');

        [$lama, $baru] = Mail::sent(TautanAksi::class)->map(fn ($m) => Str::after($m->url, 'token='))->values()->all();
        $this->postJson(self::API.'/auth/verifikasi-email', ['token' => $lama])->assertStatus(422)->assertJsonPath('code', 'TOKEN_TIDAK_VALID');
        $this->travel(5)->minutes(); // tautan pertama sudah lewat 10 menit, tautan baru masih berlaku
        $this->postJson(self::API.'/auth/verifikasi-email', ['token' => $baru])->assertOk();
        $this->assertSame(1, Akun::where('email', 'budi@mail.test')->whereNotNull('email_terverifikasi_at')->count());

        // Sesudah jadi akun terverifikasi: 409
        $this->postJson(self::API.'/auth/kirim-ulang-verifikasi', ['email' => 'budi@mail.test'])
            ->assertStatus(409)->assertJsonPath('code', 'EMAIL_SUDAH_TERVERIFIKASI');
    }

    public function test_tautan_tertunda_kedaluwarsa_ditolak_dan_tidak_membuat_akun(): void
    {
        Mail::fake();
        $this->register($this->dataDaftar())->assertCreated();
        $token = Str::after(Mail::sent(TautanAksi::class)->sole()->url, 'token=');

        $this->travel(11)->minutes();
        $this->postJson(self::API.'/auth/verifikasi-email', ['token' => $token])->assertStatus(422)->assertJsonPath('code', 'TOKEN_KEDALUWARSA');
        $this->assertSame(0, Akun::count());
        $this->assertSame(1, PendaftaranTertunda::count(), 'Data tetap ada untuk kirim ulang');
    }

    public function test_kirim_ulang_tertunda_yang_gagal_dijawab_503_tautan_lama_tetap_berlaku_dan_jatah_utuh(): void
    {
        Mail::fake();
        $this->register($this->dataDaftar())->assertCreated();
        $token = Str::after(Mail::sent(TautanAksi::class)->sole()->url, 'token=');
        $normal = Mail::getFacadeRoot();
        Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP mati'));

        // Lebih banyak dari jatah per email (3) dan per IP (20): kegagalan server tidak dihitung
        for ($i = 1; $i <= 21; $i++) {
            $this->postJson(self::API.'/auth/kirim-ulang-verifikasi', ['email' => 'budi@mail.test'])
                ->assertStatus(503)->assertJsonPath('code', 'EMAIL_GAGAL_DIKIRIM');
        }

        // Sesudah server email pulih, jatah 3 per jam masih penuh dan yang keempat ditolak
        Mail::swap($normal);
        $this->assertSame(hash('sha256', $token), PendaftaranTertunda::sole()->token_hash, 'Tautan lama tetap berlaku');
        for ($i = 1; $i <= 3; $i++) {
            $this->postJson(self::API.'/auth/kirim-ulang-verifikasi', ['email' => 'budi@mail.test'])->assertOk();
        }
        $this->postJson(self::API.'/auth/kirim-ulang-verifikasi', ['email' => 'budi@mail.test'])->assertStatus(429);
    }

    public function test_log_gagal_kirim_memuat_jenis_dan_id_tanpa_token(): void
    {
        Log::spy();
        Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP mati'));
        $akun = $this->akunBelumVerifikasi('lama@mail.test');

        $this->register($this->dataDaftar())->assertCreated();
        $this->postJson(self::API.'/auth/lupa-password', ['email' => 'lama@mail.test'])->assertOk();

        $id = PendaftaranTertunda::sole()->id_pendaftaran;
        foreach ([['verifikasi_email', 'id_pendaftaran', $id], ['reset_password', 'id_akun', $akun->id_akun]] as [$jenis, $kunci, $nilai]) {
            Log::shouldHaveReceived('error')->withArgs(fn ($pesan, $k) => $pesan === 'Email gagal dikirim'
                && $k['jenis'] === $jenis && $k[$kunci] === $nilai && str_contains($k['galat'], 'SMTP mati')
                && ! preg_match('/token=|[A-Za-z0-9]{64}/', json_encode($k)))->once();
        }
    }

    public function test_kirim_ulang_untuk_email_tak_terdaftar_dijawab_404_dan_tidak_mengirim_apa_pun(): void
    {
        Mail::fake();

        $this->postJson(self::API.'/auth/kirim-ulang-verifikasi', ['email' => 'hantu@mail.test'])
            ->assertNotFound()->assertJsonPath('code', 'EMAIL_TIDAK_TERDAFTAR');
        Mail::assertNothingSent();

        $this->assertSame(0, TokenAkun::count());
    }

    public function test_kirim_ulang_untuk_akun_belum_terverifikasi_membuat_tautan_baru(): void
    {
        Mail::fake();
        $akun = $this->akunBelumVerifikasi();

        $this->postJson(self::API.'/auth/kirim-ulang-verifikasi', ['email' => 'budi@mail.test'])->assertOk();
        Mail::assertSent(TautanAksi::class, 1);

        $this->assertSame(1, TokenAkun::where('id_akun', $akun->id_akun)->whereNull('dipakai_at')->count());
    }

    public function test_kirim_ulang_akun_lama_yang_gagal_dijawab_503_dan_tautan_lama_tetap_berlaku(): void
    {
        $akun = $this->akunBelumVerifikasi();
        TokenAkun::create(['id_akun' => $akun->id_akun, 'jenis' => 'verifikasi_email', 'token_hash' => hash('sha256', 'tokenlama'), 'kedaluwarsa_at' => now()->addMinutes(5)]);
        Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP mati'));

        $this->postJson(self::API.'/auth/kirim-ulang-verifikasi', ['email' => 'budi@mail.test'])
            ->assertStatus(503)->assertJsonPath('code', 'EMAIL_GAGAL_DIKIRIM');
        $this->postJson(self::API.'/auth/verifikasi-email', ['token' => 'tokenlama'])->assertOk();
    }

    public function test_tautan_akun_lama_yang_diganti_kirim_ulang_tidak_disebut_sudah_diverifikasi(): void
    {
        Mail::fake();
        $akun = $this->akunBelumVerifikasi();
        TokenAkun::create(['id_akun' => $akun->id_akun, 'jenis' => 'verifikasi_email', 'token_hash' => hash('sha256', 'tokenlama'), 'kedaluwarsa_at' => now()->addMinutes(5)]);
        $this->postJson(self::API.'/auth/kirim-ulang-verifikasi', ['email' => 'budi@mail.test'])->assertOk();

        $this->postJson(self::API.'/auth/verifikasi-email', ['token' => 'tokenlama'])->assertStatus(422)->assertJsonPath('code', 'TOKEN_TIDAK_VALID');
    }

    public function test_perintah_email_uji(): void
    {
        config(['mail.default' => 'array', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        $this->artisan('email:uji', ['email' => 'a@mail.test, b@mail.test'])->assertFailed();
        $this->artisan('email:uji', ['email' => 'a@mail.test'])->expectsOutputToContain('tidak mengirim email')->assertSuccessful();
        $this->assertSame('a@mail.test', app('mailer')->getSymfonyTransport()->messages()->sole()->getEnvelope()->getRecipients()[0]->getAddress());

        config(['mail.default' => 'smtp']);
        $this->artisan('email:uji', ['email' => 'a@mail.test'])->expectsOutputToContain('Gagal mengirim')->assertFailed();
        $this->assertSame(10, config('mail.mailers.smtp.timeout'));
    }

    public function test_kirim_ulang_untuk_akun_sudah_terverifikasi_dijawab_409_dan_tidak_mengirim_apa_pun(): void
    {
        Mail::fake();
        $this->akunBelumVerifikasi()->update(['email_terverifikasi_at' => now()]);

        $this->postJson(self::API.'/auth/kirim-ulang-verifikasi', ['email' => 'budi@mail.test'])
            ->assertStatus(409)->assertJsonPath('code', 'EMAIL_SUDAH_TERVERIFIKASI');
        Mail::assertNothingSent();
        $this->assertSame(0, TokenAkun::count());
    }
}
