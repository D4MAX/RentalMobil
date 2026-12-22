<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\Jaminan;
use App\Models\LogAktivitas;
use App\Models\Pembayaran;
use App\Models\Pemesanan;
use App\Models\PendaftaranTertunda;
use App\Models\Pengembalian;
use App\Models\PengembalianFoto;
use App\Models\Perawatan;
use App\Models\Review;
use App\Models\SerahTerima;
use App\Models\TokenAkun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Concerns\BuatDataPemesanan;
use Tests\TestCase;

/** php artisan pelanggan:hapus {email} {--force}: khusus pengujian, satu akun pelanggan beserta seluruh datanya. */
class HapusPelangganTest extends TestCase
{
    use BuatDataPemesanan, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        config(['rental.izinkan_hapus_pelanggan' => true]);
    }

    /** Pelanggan dengan satu pesanan selesai lengkap (bayar, serah terima, jaminan, pengembalian, review, servis) dan berkasnya. */
    private function pelangganLengkap(): array
    {
        [$p] = $this->buatPelanggan('budi@mail.test');
        $akun = $p->akun;
        $tipe = $this->buatTipe();
        $pesanan = $this->buatPesananBerjalan($p, $tipe);
        $pesanan->update(['status' => 'selesai']);
        $id = $pesanan->id_pemesanan;

        Storage::disk('public')->put("profil/{$akun->id_akun}/a.jpg", 'x');
        $akun->update(['foto' => "profil/{$akun->id_akun}/a.jpg"]);
        Storage::disk('local')->put("jaminan/{$id}/ktp.jpg", 'x');
        Storage::disk('local')->put("serah-terima/{$id}/depan.jpg", 'x');
        Storage::disk('local')->put("pengembalian/{$id}/depan.jpg", 'x');
        Jaminan::where('id_pemesanan', $id)->first()->update(['foto' => "jaminan/{$id}/ktp.jpg"]);
        SerahTerima::where('id_pemesanan', $id)->update(['foto_kondisi' => json_encode(["serah-terima/{$id}/depan.jpg"])]);
        $kembali = Pengembalian::create(['id_pemesanan' => $id, 'tgl_kembali' => now()->toDateString(), 'jam_kembali' => '10:00']);
        PengembalianFoto::create(['id_pengembalian' => $kembali->id_pengembalian, 'path_foto' => "pengembalian/{$id}/depan.jpg"]);
        Review::create(['id_pemesanan' => $id, 'rating' => 5, 'tgl_review' => now()->toDateString()]);
        $servis = Perawatan::create(['id_kendaraan' => $pesanan->id_kendaraan, 'id_pemesanan_asal' => $id, 'jenis_servis' => 'Ganti oli',
            'tingkat_servis' => 'ringan', 'tgl_perawatan' => now()->toDateString(), 'status' => 'selesai']);
        TokenAkun::create(['id_akun' => $akun->id_akun, 'jenis' => 'reset_password', 'token_hash' => str_repeat('a', 64), 'kedaluwarsa_at' => now()->addHour()]);
        LogAktivitas::catat('Pesanan diselesaikan', null, 'pemesanan', $id);

        // Pelanggan lain tidak boleh tersentuh
        [$lain] = $this->buatPelanggan('ani@mail.test');
        $pesananLain = $this->buatPesanan($lain, $tipe);
        Storage::disk('public')->put("profil/{$lain->id_akun}/b.jpg", 'x');

        return [$akun, $pesanan, $servis, $lain, $pesananLain];
    }

    public function test_tanpa_force_hanya_menampilkan_dan_tidak_mengubah_apa_pun(): void
    {
        [$akun, $pesanan] = $this->pelangganLengkap();
        $sebelum = [Akun::count(), Pemesanan::count(), Pembayaran::count(), PersonalAccessToken::count(), TokenAkun::count()];

        $this->artisan('pelanggan:hapus', ['email' => 'budi@mail.test'])
            ->expectsTable(['Data', 'Jumlah'], [
                ['Akun', "#{$akun->id_akun} budi@mail.test (Budi)"],
                ['Pesanan', 1], ['Pembayaran', 1], ['Serah terima', 1], ['Jaminan', 4], ['Pengembalian', 1], ['Review', 1],
                ['Token akun (verifikasi/reset)', 1], ['Token login', 1], ['Pendaftaran tertunda', 0],
                ['Berkas foto profil', 1], ['Berkas jaminan/serah terima/pengembalian', 3],
            ])
            ->expectsOutputToContain('Mode lihat saja')
            ->assertSuccessful();

        $this->assertSame($sebelum, [Akun::count(), Pemesanan::count(), Pembayaran::count(), PersonalAccessToken::count(), TokenAkun::count()]);
        Storage::disk('public')->assertExists("profil/{$akun->id_akun}/a.jpg");
        Storage::disk('local')->assertExists("jaminan/{$pesanan->id_pemesanan}/ktp.jpg");
    }

    public function test_force_menghapus_akun_seluruh_data_dan_berkas_tanpa_menyentuh_pelanggan_lain(): void
    {
        [$akun, $pesanan, $servis, $lain, $pesananLain] = $this->pelangganLengkap();
        $id = $pesanan->id_pemesanan;

        $this->artisan('pelanggan:hapus', ['email' => 'budi@mail.test', '--force' => true])
            ->expectsQuestion('Ketik ulang email untuk konfirmasi', 'budi@mail.test')
            ->expectsOutputToContain('dihapus')
            ->assertSuccessful();

        $this->assertNull(Akun::find($akun->id_akun));
        $this->assertSame(0, \App\Models\Pelanggan::where('id_akun', $akun->id_akun)->count());
        $this->assertNull(Pemesanan::find($id));
        foreach ([Pembayaran::class, SerahTerima::class, Jaminan::class, Pengembalian::class, Review::class] as $model) {
            $this->assertSame(0, $model::where('id_pemesanan', $id)->count(), $model);
        }
        $this->assertSame(0, PengembalianFoto::count());
        $this->assertSame(0, TokenAkun::where('id_akun', $akun->id_akun)->count());
        $this->assertSame(0, PersonalAccessToken::where('tokenable_id', $akun->id_akun)->count());
        $this->assertSame(0, LogAktivitas::where('objek', 'pemesanan')->where('id_objek', $id)->count());
        $this->assertNull($servis->fresh()->id_pemesanan_asal, 'Riwayat servis unit tetap ada, tautan pesanan dikosongkan');
        Storage::disk('public')->assertMissing("profil/{$akun->id_akun}/a.jpg");
        foreach (["jaminan/{$id}/ktp.jpg", "serah-terima/{$id}/depan.jpg", "pengembalian/{$id}/depan.jpg"] as $path) {
            Storage::disk('local')->assertMissing($path);
        }

        $this->assertNotNull(Akun::find($lain->id_akun));
        $this->assertNotNull(Pemesanan::find($pesananLain->id_pemesanan));
        $this->assertSame(1, PersonalAccessToken::where('tokenable_id', $lain->id_akun)->count());
        Storage::disk('public')->assertExists("profil/{$lain->id_akun}/b.jpg");
    }

    public function test_konfirmasi_salah_membatalkan(): void
    {
        [$akun] = $this->pelangganLengkap();

        $this->artisan('pelanggan:hapus', ['email' => 'budi@mail.test', '--force' => true])
            ->expectsQuestion('Ketik ulang email untuk konfirmasi', 'ani@mail.test')
            ->expectsOutputToContain('tidak cocok')
            ->assertFailed();

        $this->assertNotNull(Akun::find($akun->id_akun));
    }

    public function test_menolak_admin_pesanan_berjalan_refund_menunggu_dan_email_tidak_ada(): void
    {
        $this->buatAdmin('admin@mail.test');
        $this->artisan('pelanggan:hapus', ['email' => 'admin@mail.test', '--force' => true])->expectsOutputToContain('admin')->assertFailed();

        Akun::create(['email' => 'tanpa@mail.test', 'password' => 'abc12345', 'role' => 'user']);
        $this->artisan('pelanggan:hapus', ['email' => 'tanpa@mail.test', '--force' => true])->expectsOutputToContain('bukan pelanggan')->assertFailed();

        $this->artisan('pelanggan:hapus', ['email' => 'hilang@mail.test', '--force' => true])->expectsOutputToContain('tidak ditemukan')->assertFailed();
        $this->artisan('pelanggan:hapus', ['email' => '*@mail.test', '--force' => true])->expectsOutputToContain('tepat satu')->assertFailed();

        [$p] = $this->buatPelanggan('jalan@mail.test');
        $this->buatPesananBerjalan($p, $tipe = $this->buatTipe());
        $this->artisan('pelanggan:hapus', ['email' => 'jalan@mail.test', '--force' => true])->expectsOutputToContain('berjalan')->assertFailed();

        [$q] = $this->buatPelanggan('refund@mail.test');
        $batal = $this->lunasi($this->buatPesanan($q, $tipe, ['status' => 'dibatalkan']));
        $batal->pembayaran->first()->update(['refund_cara' => 'transfer_admin', 'refund_selesai' => false]);
        $this->artisan('pelanggan:hapus', ['email' => 'refund@mail.test', '--force' => true])->expectsOutputToContain('refund')->assertFailed();

        $this->assertSame(4, Akun::count(), 'Tidak ada yang terhapus');
    }

    public function test_ditolak_tanpa_flag_env(): void
    {
        $this->buatPelanggan('budi@mail.test');
        config(['rental.izinkan_hapus_pelanggan' => false]);

        $this->artisan('pelanggan:hapus', ['email' => 'budi@mail.test', '--force' => true])
            ->expectsOutputToContain('RENTAL_IZINKAN_HAPUS_PELANGGAN')->assertFailed();
        $this->assertSame(1, Akun::count());
    }

    public function test_pendaftaran_tertunda_email_yang_sama_ikut_dihapus_juga_bila_belum_jadi_akun(): void
    {
        $data = ['nama' => 'X', 'no_hp' => '0812345678', 'provinsi' => 'Jawa Timur', 'kota' => 'Kota Malang', 'password' => 'abc12345',
            'kedaluwarsa_at' => now()->addMinutes(10)];
        PendaftaranTertunda::create($data + ['email' => 'budi@mail.test', 'token_hash' => str_repeat('a', 64)]);
        PendaftaranTertunda::create($data + ['email' => 'ani@mail.test', 'token_hash' => str_repeat('b', 64)]);
        $this->buatPelanggan('budi@mail.test'); // sisa data lama: akun dan tertunda sekaligus

        $this->artisan('pelanggan:hapus', ['email' => 'budi@mail.test', '--force' => true])
            ->expectsQuestion('Ketik ulang email untuk konfirmasi', 'budi@mail.test')->assertSuccessful();
        $this->assertSame(['ani@mail.test'], PendaftaranTertunda::pluck('email')->all());

        // Hanya tertunda (belum jadi akun): lihat saja tidak mengubah, --force menghapus
        $this->artisan('pelanggan:hapus', ['email' => 'ani@mail.test'])->expectsOutputToContain('Mode lihat saja')->assertSuccessful();
        $this->assertSame(1, PendaftaranTertunda::count());
        $this->artisan('pelanggan:hapus', ['email' => 'ani@mail.test', '--force' => true])
            ->expectsQuestion('Ketik ulang email untuk konfirmasi', 'ani@mail.test')->assertSuccessful();
        $this->assertSame(0, PendaftaranTertunda::count());
    }

    public function test_email_yang_sama_bisa_mendaftar_lagi(): void
    {
        $this->pelangganLengkap();
        $this->artisan('pelanggan:hapus', ['email' => 'budi@mail.test', '--force' => true])
            ->expectsQuestion('Ketik ulang email untuk konfirmasi', 'budi@mail.test')->assertSuccessful();

        $this->postJson('/api/v1/auth/register', ['nama' => 'Budi', 'email' => 'budi@mail.test', 'no_hp' => '081234567890',
            'provinsi' => 'Jawa Timur', 'kota' => 'Kota Malang', 'password' => 'rahasia123', 'password_confirmation' => 'rahasia123'])
            ->assertCreated();
    }
}
