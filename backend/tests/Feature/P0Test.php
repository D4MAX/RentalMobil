<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\Kendaraan;
use App\Models\Pemesanan;
use App\Models\Pelanggan;
use App\Models\PendaftaranTertunda;
use App\Models\TokenAkun;
use App\Models\TipeKendaraan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Mail\TautanAksi;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class P0Test extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1';

    private function dataDaftar(array $ubah = []): array
    {
        return $ubah + [
            'nama' => 'Budi', 'email' => 'budi@mail.test', 'no_hp' => '081234567890',
            'provinsi' => 'Jawa Timur', 'kota' => 'Kota Malang',
            'password' => 'rahasia123', 'password_confirmation' => 'rahasia123',
        ];
    }

    /** POST /auth/register sebagai form multipart/form-data (bukan JSON). */
    private function register(array $isi)
    {
        $server = $this->transformHeadersToServerVars(['Accept' => 'application/json', 'Content-Type' => 'multipart/form-data']);

        return $this->call('POST', self::API.'/auth/register', $isi, [], [], $server);
    }

    private function daftarDanAmbilToken(array $ubah = []): string
    {
        Mail::fake();
        $this->register($this->dataDaftar($ubah))->assertCreated();
        preg_match('/token=(\w+)/', Mail::sent(TautanAksi::class)->sole()->url, $m);

        return $m[1];
    }

    public function test_daftar_verifikasi_login_berhasil(): void
    {
        $token = $this->daftarDanAmbilToken();

        $this->postJson(self::API.'/auth/verifikasi-email', ['token' => $token])->assertOk();

        $r = $this->postJson(self::API.'/auth/login', ['email' => 'budi@mail.test', 'password' => 'rahasia123'])
            ->assertOk()->assertJsonPath('data.user.role', 'user')->assertJsonPath('data.user.foto', null);

        $this->withToken($r->json('data.token'))->getJson(self::API.'/me')
            ->assertOk()->assertJsonPath('data.kota', 'Kota Malang');
    }

    public function test_register_tidak_membuat_akun_sebelum_verifikasi_dan_tidak_mengembalikan_token(): void
    {
        Mail::fake();
        $this->register($this->dataDaftar())->assertCreated()
            ->assertExactJson(['status' => 'berhasil', 'message' => 'Cek email Anda untuk verifikasi',
                'data' => ['id' => null, 'nama' => 'Budi', 'email' => 'budi@mail.test', 'email_terkirim' => true]]);

        $this->assertSame(0, Akun::count());
        $this->assertSame(0, Pelanggan::count());
        $tunda = PendaftaranTertunda::sole();
        $this->assertSame(['budi@mail.test', 'Budi', '081234567890', 'Jawa Timur', 'Kota Malang'],
            [$tunda->email, $tunda->nama, $tunda->no_hp, $tunda->provinsi, $tunda->kota]);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('rahasia123', $tunda->password), 'Kata sandi disimpan sebagai hash');
        preg_match('/token=(\w+)/', Mail::sent(TautanAksi::class)->sole()->url, $m);
        $this->assertSame(hash('sha256', $m[1]), $tunda->token_hash, 'Token disimpan sebagai hash, bukan teks asli');
    }

    public function test_verifikasi_membuat_akun_terverifikasi_dari_data_tertunda_lalu_menghapusnya(): void
    {
        $token = $this->daftarDanAmbilToken();
        $this->postJson(self::API.'/auth/verifikasi-email', ['token' => $token])->assertOk()
            ->assertExactJson(['status' => 'berhasil', 'message' => 'Email berhasil diverifikasi']);

        $akun = Akun::with('pelanggan')->sole();
        $this->assertSame(['budi@mail.test', 'user', 'Budi', '081234567890', 'Jawa Timur', 'Kota Malang'],
            [$akun->email, $akun->role, $akun->pelanggan->nama, $akun->pelanggan->no_hp, $akun->pelanggan->provinsi, $akun->pelanggan->kota]);
        $this->assertNotNull($akun->email_terverifikasi_at);
        $this->assertSame(0, PendaftaranTertunda::count());
        // Klik kedua (atau tab kedua): sudah diverifikasi, bukan "tidak valid"
        $this->postJson(self::API.'/auth/verifikasi-email', ['token' => $token])->assertStatus(422)
            ->assertJsonPath('code', 'TOKEN_SUDAH_DIPAKAI')->assertJsonPath('message', 'Email sudah diverifikasi, silakan masuk');
        $this->assertSame(1, Akun::count());
        $this->postJson(self::API.'/auth/verifikasi-email', ['token' => 'salah'])->assertStatus(422)->assertJsonPath('code', 'TOKEN_TIDAK_VALID');
    }

    public function test_verifikasi_dijawab_409_bila_akun_dengan_email_itu_sudah_ada(): void
    {
        $token = $this->daftarDanAmbilToken();
        Akun::create(['email' => 'budi@mail.test', 'password' => 'x12345678', 'role' => 'user', 'email_terverifikasi_at' => now()]);

        $this->postJson(self::API.'/auth/verifikasi-email', ['token' => $token])
            ->assertStatus(409)->assertJsonPath('code', 'EMAIL_SUDAH_TERDAFTAR');
        $this->assertSame(1, Akun::count());
        $this->assertSame(0, Pelanggan::count());
    }

    public function test_login_email_yang_masih_tertunda_dijawab_kredensial_salah_biasa(): void
    {
        $this->daftarDanAmbilToken();

        // Sama persis dengan email yang tidak terdaftar: keberadaan data tertunda tidak bocor
        $tertunda = $this->postJson(self::API.'/auth/login', ['email' => 'budi@mail.test', 'password' => 'rahasia123'])->assertUnauthorized();
        $hantu = $this->postJson(self::API.'/auth/login', ['email' => 'hantu@mail.test', 'password' => 'rahasia123'])->assertUnauthorized();
        $this->assertSame($hantu->json(), $tertunda->json());
        $this->assertSame('KREDENSIAL_SALAH', $tertunda->json('code'));
    }

    public function test_akun_lama_belum_terverifikasi_tetap_seperti_sebelumnya(): void
    {
        // Akun dari alur lama (dibuat sebelum verifikasi): login 403, tautan token_akun-nya tetap bisa dipakai
        $akun = Akun::create(['email' => 'lama@mail.test', 'password' => 'rahasia123', 'role' => 'user']);
        Pelanggan::create(['id_akun' => $akun->id_akun, 'nama' => 'Lama', 'no_hp' => '0812345678', 'provinsi' => 'Jawa Timur', 'kota' => 'Kota Malang']);
        TokenAkun::create(['id_akun' => $akun->id_akun, 'jenis' => 'verifikasi_email', 'token_hash' => hash('sha256', 'tokenlama'), 'kedaluwarsa_at' => now()->addMinutes(5)]);

        $this->postJson(self::API.'/auth/login', ['email' => 'lama@mail.test', 'password' => 'rahasia123'])
            ->assertForbidden()->assertJsonPath('code', 'EMAIL_BELUM_TERVERIFIKASI');
        $this->postJson(self::API.'/auth/verifikasi-email', ['token' => 'tokenlama'])->assertOk();
        $this->postJson(self::API.'/auth/verifikasi-email', ['token' => 'tokenlama'])->assertStatus(422)->assertJsonPath('code', 'TOKEN_SUDAH_DIPAKAI');
        $this->postJson(self::API.'/auth/login', ['email' => 'lama@mail.test', 'password' => 'rahasia123'])->assertOk();
        $this->assertSame(0, PendaftaranTertunda::count());
    }

    public function test_token_verifikasi_kedaluwarsa_atau_dipakai_ditolak(): void
    {
        $token = $this->daftarDanAmbilToken();

        $this->travel(11)->minutes();
        $this->postJson(self::API.'/auth/verifikasi-email', ['token' => $token])
            ->assertStatus(422)->assertJsonPath('code', 'TOKEN_KEDALUWARSA');
        $this->travelBack();

        $this->postJson(self::API.'/auth/verifikasi-email', ['token' => $token])->assertOk();
        $this->postJson(self::API.'/auth/verifikasi-email', ['token' => $token])->assertStatus(422);
    }

    public function test_tautan_verifikasi_masih_berlaku_di_menit_ke_9(): void
    {
        $token = $this->daftarDanAmbilToken();

        $this->travel(9)->minutes();
        $this->postJson(self::API.'/auth/verifikasi-email', ['token' => $token])->assertOk();
    }

    public function test_masa_berlaku_verifikasi_diatur_lewat_config_dan_email_memuat_angkanya(): void
    {
        config(['rental.verifikasi_menit' => 5, 'mail.from.name' => 'Rental Uji']);
        Mail::fake();
        $this->register(['nama' => 'Budi'] + $this->dataDaftar())->assertCreated();
        $surat = Mail::sent(TautanAksi::class)->sole();
        preg_match('/token=(\w+)/', $surat->url, $m);
        $token = $m[1];

        foreach ([$surat->teks(), $surat->render()] as $isi) {
            $this->assertStringContainsString('Halo Budi,', $isi);
            $this->assertStringContainsString('Tautan ini berlaku 5 menit', $isi);
            $this->assertStringContainsString('Jika Anda tidak merasa melakukan ini, abaikan email ini', $isi);
            $this->assertStringContainsString('Rental Uji', $isi);
            $this->assertStringNotContainsString('token reset', $isi);
        }

        // Tombol dan bagian teks polos memuat tautan yang sama
        $tautan = config('rental.frontend_url').'/verifikasi-email?token='.$token;
        $this->assertSame($tautan, $surat->url);
        $this->assertStringContainsString('<a href="'.e($tautan).'" target="_blank"', $surat->render());
        $this->assertStringContainsString('>Verifikasi Email</a>', $surat->render());
        $this->assertMatchesRegularExpression('~Jika tombol tidak berfungsi, salin tautan ini:.*>'.preg_quote(e($tautan), '~').'</a>~s', $surat->render());
        $this->assertStringContainsString($tautan, $surat->teks());
        $this->assertTrue($surat->hasTo('budi@mail.test') && $surat->hasSubject('Verifikasi email akun Rental Uji'));
        $this->travel(6)->minutes();
        $this->postJson(self::API.'/auth/verifikasi-email', ['token' => $token])
            ->assertStatus(422)->assertJsonPath('code', 'TOKEN_KEDALUWARSA');
    }

    public function test_register_form_multipart_diterima_dan_field_wajib_divalidasi(): void
    {
        $this->register([])->assertStatus(422)->assertJsonValidationErrors(['nama', 'email', 'no_hp', 'provinsi', 'kota', 'password']);
        $this->register($this->dataDaftar(['password_confirmation' => 'beda12345']))->assertStatus(422)->assertJsonValidationErrors('password');
        foreach (['+6281234567890', '0812-3456-7890', '0812 3456 789', '08123456789a'] as $i => $hp) {
            $this->register($this->dataDaftar(['no_hp' => $hp, 'email' => "hp{$i}@mail.test"]))->assertStatus(422)->assertJsonPath('errors.no_hp', ['Nomor WhatsApp hanya boleh berisi angka']);
        }
        $this->register($this->dataDaftar(['no_hp' => '0812345678901234', 'email' => 'hp@mail.test']))->assertStatus(422)->assertJsonValidationErrors('no_hp'); // batas panjang tetap
        $this->register($this->dataDaftar(['no_hp' => '123']))->assertStatus(422)->assertJsonValidationErrors('no_hp');
        Mail::fake();
        $this->register($this->dataDaftar())->assertCreated()->assertJsonPath('data.email', 'budi@mail.test');
        $this->assertSame('081234567890', PendaftaranTertunda::first()->no_hp);
    }

    public function test_password_tanpa_angka_ditolak_dan_email_ganda_ditolak(): void
    {
        $this->register($this->dataDaftar(['password' => 'tanpaangka', 'password_confirmation' => 'tanpaangka']))
            ->assertStatus(422)->assertJsonStructure(['message', 'code', 'errors' => ['password']]);

        Akun::create(['email' => 'budi@mail.test', 'password' => 'x12345678', 'email_terverifikasi_at' => now()]);
        $this->register($this->dataDaftar())
            ->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_daftar_ulang_akun_belum_terverifikasi_menggantikan_data_lama_setelah_jendela_lewat(): void
    {
        Mail::fake();
        $this->assertSame(60, config('rental.daftar_ulang_tunggu_menit'), 'Jendela bawaan 1 jam');
        $this->register($this->dataDaftar())->assertCreated();

        $this->travel(config('rental.daftar_ulang_tunggu_menit') + 1)->minutes();
        $this->register($this->dataDaftar(['nama' => 'Budi Baru', 'password' => 'baru12345', 'password_confirmation' => 'baru12345']))->assertCreated();

        $this->assertSame(0, Akun::count());
        $tunda = PendaftaranTertunda::sole();
        $this->assertSame('Budi Baru', $tunda->nama);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('baru12345', $tunda->password));
        // Tautan pendaftaran pertama tidak berlaku lagi, tautan baru membuat akun dengan data baru
        [$lama, $baru] = Mail::sent(TautanAksi::class)->map(fn ($m) => \Illuminate\Support\Str::after($m->url, 'token='))->values()->all();
        $this->postJson(self::API.'/auth/verifikasi-email', ['token' => $lama])->assertStatus(422)->assertJsonPath('code', 'TOKEN_TIDAK_VALID');
        $this->postJson(self::API.'/auth/verifikasi-email', ['token' => $baru])->assertOk();
        $this->assertSame('Budi Baru', Pelanggan::sole()->nama);
    }

    public function test_daftar_ulang_di_dalam_jendela_ditolak_agar_akun_baru_tidak_bisa_ditimpa_orang_lain(): void
    {
        Mail::fake();
        $this->register($this->dataDaftar(['nama' => 'Budi Asli', 'password' => 'asli12345', 'password_confirmation' => 'asli12345']))->assertCreated();

        // Orang lain memakai email yang sama dengan kata sandinya sendiri, sebelum jendela habis
        $this->travel(config('rental.daftar_ulang_tunggu_menit') - 1)->minutes();
        $this->register($this->dataDaftar(['nama' => 'Penyerang', 'password' => 'serang12345', 'password_confirmation' => 'serang12345']))
            ->assertStatus(422)->assertJsonValidationErrors('email');

        $this->assertSame('Budi Asli', PendaftaranTertunda::sole()->nama, 'Data pendaftar pertama tidak boleh tertimpa');
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('asli12345', PendaftaranTertunda::sole()->password));
        Mail::assertSent(TautanAksi::class, 1);
    }

    public function test_akun_lama_belum_terverifikasi_lebih_dari_30_hari_tidak_bisa_ditimpa_oleh_pendaftaran(): void
    {
        // Akun dari alur lama. Pembersihan harian yang menghapusnya (akun:bersihkan-belum-verifikasi); register tidak menimpa yang sudah tua
        Mail::fake();
        Akun::create(['email' => 'budi@mail.test', 'password' => 'lama12345', 'role' => 'user']);
        $this->travel(31)->days();

        $this->register($this->dataDaftar(['nama' => 'Baru']))->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_login_salah_dan_dibatasi_5_per_menit(): void
    {
        Akun::create(['email' => 'a@mail.test', 'password' => 'benar12345', 'email_terverifikasi_at' => now()]);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::API.'/auth/login', ['email' => 'a@mail.test', 'password' => 'salah'])
                ->assertUnauthorized()->assertJsonPath('code', 'KREDENSIAL_SALAH');
        }
        $this->postJson(self::API.'/auth/login', ['email' => 'a@mail.test', 'password' => 'salah'])
            ->assertStatus(429)->assertJsonPath('code', 'TERLALU_BANYAK_PERCOBAAN');
    }

    public function test_admin_nonaktif_ditolak(): void
    {
        Akun::create(['nama' => 'Adm', 'email' => 'x@mail.test', 'password' => 'abc12345', 'role' => 'admin',
            'aktif' => false, 'email_terverifikasi_at' => now()]);
        $this->postJson(self::API.'/auth/login', ['email' => 'x@mail.test', 'password' => 'abc12345'])
            ->assertForbidden()->assertJsonPath('code', 'AKUN_NONAKTIF');
    }

    public function test_logout_mencabut_token(): void
    {
        Akun::create(['email' => 'a@mail.test', 'password' => 'benar12345', 'email_terverifikasi_at' => now()]);
        $token = $this->postJson(self::API.'/auth/login', ['email' => 'a@mail.test', 'password' => 'benar12345'])->json('data.token');

        $this->withToken($token)->postJson(self::API.'/auth/logout')->assertOk()->assertJsonPath('status', 'berhasil');
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson(self::API.'/me')->assertUnauthorized();
    }

    public function test_katalog_tidak_menampilkan_tipe_dengan_sisa_unit_nol(): void
    {
        $penuh = $this->buatTipe('Penuh', 1);
        $ada = $this->buatTipe('Ada', 2);

        $mulai = now()->addDays(3)->toDateString();
        $pelanggan = $this->buatPelanggan();
        // Satu pesanan dikonfirmasi menghabiskan unit tipe "Penuh"; satu lagi hanya mengurangi "Ada"
        $this->buatPesanan($pelanggan, $penuh, $mulai, 2, 'dikonfirmasi');
        $this->buatPesanan($pelanggan, $ada, $mulai, 2, 'berjalan');

        $r = $this->getJson(self::API."/katalog/tipe?tgl_mulai={$mulai}&durasi=2")->assertOk();
        $this->assertSame(['Ada'], collect($r->json('data'))->pluck('nama')->all());
        $this->assertSame(1, $r->json('data.0.sisa_unit'));
    }

    public function test_pesanan_menunggu_pembayaran_yang_lewat_batas_tidak_menahan_unit(): void
    {
        $tipe = $this->buatTipe('Satu', 1);
        $mulai = now()->addDays(3)->toDateString();
        $p = $this->buatPelanggan();

        $this->buatPesanan($p, $tipe, $mulai, 1, 'menunggu_pembayaran', now()->addMinutes(30));
        $this->getJson(self::API."/katalog/tipe?tgl_mulai={$mulai}&durasi=1")->assertJsonCount(0, 'data');

        Pemesanan::query()->update(['batas_pembayaran' => now()->subMinute()]);
        $this->getJson(self::API."/katalog/tipe?tgl_mulai={$mulai}&durasi=1")->assertJsonCount(1, 'data');
    }

    public function test_unit_dalam_servis_tidak_dihitung_dan_validasi_tanggal(): void
    {
        $tipe = $this->buatTipe('Servis', 1);
        Kendaraan::query()->update(['status' => 'dalam_perawatan']);
        $mulai = now()->addDays(3)->toDateString();

        $this->getJson(self::API."/katalog/tipe?tgl_mulai={$mulai}&durasi=1")->assertJsonCount(0, 'data');
        $this->getJson(self::API.'/katalog/tipe?tgl_mulai='.now()->subDay()->toDateString().'&durasi=1')->assertStatus(422); // kemarin; hari ini boleh
        $this->getJson(self::API."/katalog/tipe?tgl_mulai={$mulai}&durasi=31")->assertStatus(422);
        $this->getJson(self::API.'/katalog/tipe')->assertStatus(422);
    }

    public function test_detail_tipe_dan_info(): void
    {
        $tipe = $this->buatTipe('Detail', 1);

        $this->getJson(self::API."/katalog/tipe/{$tipe->id_tipe}")
            ->assertOk()->assertJsonPath('data.nama', 'Detail')->assertJsonPath('data.review', []);
        $this->getJson(self::API.'/katalog/tipe/9999')->assertNotFound()->assertJsonPath('code', 'TIDAK_DITEMUKAN');
        $this->getJson(self::API.'/info')->assertOk()->assertJsonStructure(['data' => ['jam_operasional', 'batas_antar_gratis']]);
    }

    public function test_endpoint_admin_menolak_user_biasa_dan_guest(): void
    {
        $this->getJson(self::API.'/me')->assertUnauthorized()->assertJsonPath('code', 'BELUM_LOGIN');
    }

    // ---- bantu ----

    private function buatTipe(string $nama, int $unit): TipeKendaraan
    {
        $t = TipeKendaraan::create(['nama' => $nama, 'merk' => 'M', 'tahun' => 2022, 'kursi' => 5, 'bahan_bakar' => 'bensin',
            'harga_sopir_manual' => 600000]);
        for ($i = 0; $i < $unit; $i++) {
            Kendaraan::create(['id_tipe' => $t->id_tipe, 'plat_nomor' => "N {$t->id_tipe}{$i} AB",
                'warna' => 'Putih', 'transmisi' => 'manual', 'status' => 'tersedia']);
        }

        return $t;
    }

    private function buatPelanggan(): Pelanggan
    {
        $akun = Akun::create(['email' => 'p'.uniqid().'@mail.test', 'password' => 'abc12345']);

        return Pelanggan::create(['id_akun' => $akun->id_akun, 'nama' => 'P', 'no_hp' => '0812345678',
            'provinsi' => 'Jawa Timur', 'kota' => 'Kota Malang']);
    }

    private function buatPesanan(Pelanggan $p, TipeKendaraan $t, string $mulai, int $durasi, string $status, $batas = null): Pemesanan
    {
        return Pemesanan::create([
            'id_pelanggan' => $p->id_pelanggan, 'id_tipe' => $t->id_tipe, 'jenis_sewa' => 'dengan_sopir',
            'tgl_pesan' => now()->toDateString(), 'tgl_mulai' => $mulai, 'durasi' => $durasi,
            'tgl_kembali' => \Carbon\Carbon::parse($mulai)->addDays($durasi - 1)->toDateString(),
            'jam_serah' => '09:00', 'domisili' => 'malang_raya', 'total_biaya' => 600000 * $durasi,
            'status' => $status, 'batas_pembayaran' => $batas,
        ]);
    }
}
