<?php

namespace Tests\Feature;

use App\Models\Kendaraan;
use App\Models\TipeFoto;
use App\Models\TipeKendaraan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuatDataPemesanan;
use Tests\TestCase;

/** Thumbnail katalog terpisah dari galeri: POST/DELETE /admin/tipe/{id}/thumbnail, kolom tipe_kendaraan.thumbnail_path. */
class ThumbnailTipeTest extends TestCase
{
    use BuatDataPemesanan, RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        [, $this->token] = $this->buatAdmin();
    }

    private function api(string $metode, string $url, array $data = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->token)->json($metode, '/api/v1/admin/tipe'.$url, $data);
    }

    private function unggah(int $id, UploadedFile $berkas)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->token)->post("/api/v1/admin/tipe/{$id}/thumbnail", ['thumbnail' => $berkas], ['Accept' => 'application/json']);
    }

    /** Tipe dengan 2 foto galeri dan satu unit tersedia (agar tampil di katalog). */
    private function tipeDuaFoto(): int
    {
        $this->app['auth']->forgetGuards();
        $id = $this->withToken($this->token)->post('/api/v1/admin/tipe', [
            'nama' => 'Brio', 'merk' => 'Honda', 'tahun' => 2022, 'kursi' => 5, 'bahan_bakar' => 'bensin', 'harga_sopir_manual' => '', 'harga_sopir_matic' => '', 'harga_lepas_kunci_manual' => 300000,
            'foto' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.thumbnail', null)->json('data.id');
        Kendaraan::create(['id_tipe' => $id, 'plat_nomor' => 'N 1 AB', 'warna' => 'Putih', 'transmisi' => 'manual', 'status' => 'tersedia']);

        return $id;
    }

    private function galeri(int $id): array
    {
        return TipeFoto::where('id_tipe', $id)->orderBy('urutan')->get()->map(fn ($f) => Storage::disk('public')->url($f->path_foto))->all();
    }

    public function test_unggah_ganti_dan_hapus_thumbnail_tanpa_mengubah_galeri(): void
    {
        $id = $this->tipeDuaFoto();
        $galeri = $this->galeri($id);

        $this->unggah($id, UploadedFile::fake()->image('t1.webp'))->assertOk();
        $lama = TipeKendaraan::find($id)->thumbnail_path;
        Storage::disk('public')->assertExists($lama);
        $this->api('GET', "/{$id}")->assertJsonPath('data.thumbnail', Storage::disk('public')->url($lama))
            ->assertJsonPath('data.foto.0.url', $galeri[0])->assertJsonCount(2, 'data.foto');

        $this->unggah($id, UploadedFile::fake()->image('t2.png'))->assertOk();
        $baru = TipeKendaraan::find($id)->thumbnail_path;
        $this->assertNotSame($lama, $baru);
        Storage::disk('public')->assertMissing($lama);
        Storage::disk('public')->assertExists($baru);
        $this->assertSame($galeri, $this->galeri($id));

        $this->api('DELETE', "/{$id}/thumbnail")->assertOk()->assertJsonPath('data.thumbnail', null)->assertJsonCount(2, 'data.foto');
        Storage::disk('public')->assertMissing($baru);
        $this->assertNull(TipeKendaraan::find($id)->thumbnail_path);
        $this->assertSame($galeri, $this->galeri($id));
    }

    public function test_hapus_foto_galeri_tidak_mengubah_thumbnail(): void
    {
        $id = $this->tipeDuaFoto();
        $this->unggah($id, UploadedFile::fake()->image('t.jpg'))->assertOk();
        $thumb = TipeKendaraan::find($id)->thumbnail_path;

        $idFoto = TipeFoto::where('id_tipe', $id)->orderBy('urutan')->value('id_foto');
        $this->api('DELETE', "/{$id}/foto/{$idFoto}")->assertOk()->assertJsonPath('data.thumbnail', Storage::disk('public')->url($thumb));
        Storage::disk('public')->assertExists($thumb);
    }

    public function test_katalog_memakai_thumbnail_khusus_lalu_cadangan_galeri(): void
    {
        $id = $this->tipeDuaFoto();
        $galeri = $this->galeri($id);
        $q = '?tgl_mulai='.now()->addDays(5)->toDateString().'&durasi=2';

        $this->getJson('/api/v1/katalog/tipe'.$q)->assertOk()->assertJsonPath('data.0.thumbnail', $galeri[0])
            ->assertJsonPath('data.0.galeri', $galeri);

        $this->unggah($id, UploadedFile::fake()->image('t.jpg'))->assertOk();
        $url = Storage::disk('public')->url(TipeKendaraan::find($id)->thumbnail_path);

        $this->getJson('/api/v1/katalog/tipe'.$q)->assertJsonPath('data.0.thumbnail', $url)->assertJsonPath('data.0.galeri', $galeri);
        $this->getJson("/api/v1/katalog/tipe/{$id}{$q}")->assertOk()->assertJsonPath('data.thumbnail', $url)
            ->assertJsonPath('data.galeri', $galeri)->assertJsonPath('data.foto', $galeri);
    }

    public function test_tipe_tanpa_foto_dan_thumbnail_null(): void
    {
        $t = $this->buatTipe();
        $q = '?tgl_mulai='.now()->addDays(5)->toDateString().'&durasi=2';

        $this->getJson("/api/v1/katalog/tipe/{$t->id_tipe}{$q}")->assertJsonPath('data.thumbnail', null)->assertJsonPath('data.galeri', []);
    }

    public function test_berkas_tidak_valid_422_dan_tipe_tidak_ada_404(): void
    {
        $id = $this->tipeDuaFoto();

        $this->unggah($id, UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'))->assertStatus(422)
            ->assertJsonPath('errors.thumbnail.0', 'Thumbnail harus berformat jpg, png, atau webp');
        $this->unggah($id, UploadedFile::fake()->image('besar.jpg')->size(3000))->assertStatus(422)
            ->assertJsonPath('errors.thumbnail.0', 'Thumbnail maksimal 2 MB');
        $this->api('POST', "/{$id}/thumbnail")->assertStatus(422)->assertJsonPath('errors.thumbnail.0', 'Pilih berkas thumbnail');
        $this->assertNull(TipeKendaraan::find($id)->thumbnail_path);

        $this->unggah(999, UploadedFile::fake()->image('t.jpg'))->assertNotFound();
        $this->api('DELETE', '/999/thumbnail')->assertNotFound();
    }

    public function test_tipe_di_sampah_tetap_menyimpan_berkas_thumbnail(): void
    {
        $this->app['auth']->forgetGuards();
        $id = $this->withToken($this->token)->post('/api/v1/admin/tipe', [
            'nama' => 'Ayla', 'merk' => 'Daihatsu', 'tahun' => 2021, 'kursi' => 5, 'bahan_bakar' => 'bensin', 'harga_sopir_manual' => '', 'harga_sopir_matic' => '', 'harga_lepas_kunci_manual' => 250000,
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $this->unggah($id, UploadedFile::fake()->image('t.jpg'))->assertOk();
        $thumb = TipeKendaraan::find($id)->thumbnail_path;

        $this->api('DELETE', "/{$id}")->assertOk();
        Storage::disk('public')->assertExists($thumb);
        $this->assertSame($thumb, TipeKendaraan::withTrashed()->find($id)->thumbnail_path);
        $this->unggah($id, UploadedFile::fake()->image('t2.jpg'))->assertNotFound();
    }
}
