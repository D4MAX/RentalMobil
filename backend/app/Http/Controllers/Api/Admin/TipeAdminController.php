<?php

namespace App\Http\Controllers\Api\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\TipeKendaraan;
use App\Services\KendaraanAdminService;
use App\Support\TeksNama;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * /admin/tipe (Spek API bagian 8). Ubah tipe adalah POST /admin/tipe/{id} (multipart/form-data, foto opsional): PHP tidak
 * mengurai multipart pada PUT, jadi tidak ada PUT dan tidak perlu field `_method`. Foto yang dikirim ditambahkan
 * (total maks rental.maks_foto_tipe); satu foto dihapus lewat DELETE /admin/tipe/{id}/foto/{id_foto}. Thumbnail katalog terpisah dari galeri:
 * POST/DELETE /admin/tipe/{id}/thumbnail.
 */
class TipeAdminController extends Controller
{
    public function __construct(private KendaraanAdminService $kendaraan) {}

    public function index(): JsonResponse
    {
        $tipe = TipeKendaraan::query()->withCount('kendaraan')->with('foto')->orderBy('nama')->orderBy('tahun')->get();

        return response()->json(['data' => $tipe->map(fn ($t) => $this->kendaraan->bentukTipe($t))->values()->all()]);
    }

    public function show(int $id): JsonResponse
    {
        $t = TipeKendaraan::query()->withCount('kendaraan')->with('foto')->find($id)
            ?? throw ApiException::tidakDitemukan('Tipe');

        return response()->json(['data' => $this->kendaraan->bentukTipe($t)]);
    }

    public function store(Request $request): JsonResponse
    {
        $d = $this->validasi($request);
        $tipe = $this->kendaraan->buatTipe($request->user(), $d, $request->file('foto', []));

        return response()->json(['data' => $this->kendaraan->bentukTipe($tipe)], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $d = $this->validasi($request);
        $tipe = $this->kendaraan->ubahTipe($request->user(), $id, $d, $request->file('foto', []));

        return response()->json(['data' => $this->kendaraan->bentukTipe($tipe)]);
    }

    public function hapusFoto(Request $request, int $id, int $idFoto): JsonResponse
    {
        $tipe = $this->kendaraan->hapusFoto($request->user(), $id, $idFoto);

        return response()->json(['data' => $this->kendaraan->bentukTipe($tipe)]);
    }

    public function simpanThumbnail(Request $request, int $id): JsonResponse
    {
        $request->validate(['thumbnail' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048']], [
            'thumbnail.required' => 'Pilih berkas thumbnail',
            'thumbnail.file' => 'Thumbnail harus berupa berkas',
            'thumbnail.mimes' => 'Thumbnail harus berformat jpg, png, atau webp',
            'thumbnail.max' => 'Thumbnail maksimal 2 MB',
        ]);
        $tipe = $this->kendaraan->aturThumbnail($request->user(), $id, $request->file('thumbnail'));

        return response()->json(['data' => $this->kendaraan->bentukTipe($tipe)]);
    }

    public function hapusThumbnail(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => $this->kendaraan->bentukTipe($this->kendaraan->aturThumbnail($request->user(), $id, null))]);
    }

    public function destroy(Request $request, int $id)
    {
        $this->kendaraan->hapusTipe($request->user(), $id);

        return response()->json(['message' => 'Tipe kendaraan berhasil dihapus']);
    }

    private function validasi(Request $request): array
    {
        // Dirapikan sebelum divalidasi dan disimpan: "tOYOta" menjadi "Toyota" (lihat TeksNama::judul)
        foreach (['nama', 'merk'] as $kolom) {
            if (is_string($request->input($kolom))) {
                $request->merge([$kolom => TeksNama::judul($request->input($kolom))]);
            }
        }

        $maksTarif = (int) config('rental.maks_tarif_per_hari');
        $maksFoto = config('rental.maks_foto_tipe');
        $pesanTarif = 'Tarif maksimal Rp '.number_format($maksTarif, 0, ',', '.').' per hari';

        $d = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'merk' => ['required', 'string', 'max:100'],
            'tahun' => ['required', 'integer', 'between:1990,'.(now()->year + 1)],
            'kursi' => ['required', 'integer', 'min:1', 'max:60'],
            'bahan_bakar' => ['required', 'in:bensin,diesel'],
            // present: form lama yang belum mengirim kedua kolom ditolak, bukan diam-diam mengosongkan tarif sopir
            'harga_sopir_manual' => ['present', 'nullable', 'integer', 'min:1', 'max:'.$maksTarif],
            'harga_sopir_matic' => ['present', 'nullable', 'integer', 'min:1', 'max:'.$maksTarif],
            'harga_lepas_kunci_manual' => ['nullable', 'integer', 'min:1', 'max:'.$maksTarif],
            'harga_lepas_kunci_matic' => ['nullable', 'integer', 'min:1', 'max:'.$maksTarif],
            'foto' => ['nullable', 'array', 'max:'.$maksFoto],
            'foto.*' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:2048'], // nullable: kolom foto kosong dari form dianggap tidak dikirim
        ], [
            'harga_sopir_manual.present' => 'Tarif sopir manual wajib dikirim (kosongkan bila tidak ditawarkan)',
            'harga_sopir_matic.present' => 'Tarif sopir matic wajib dikirim (kosongkan bila tidak ditawarkan)',
            'harga_sopir_manual.max' => $pesanTarif,
            'harga_sopir_matic.max' => $pesanTarif,
            'harga_lepas_kunci_manual.max' => $pesanTarif,
            'harga_lepas_kunci_matic.max' => $pesanTarif,
            'foto.max' => "Foto maksimal {$maksFoto} berkas.",
            'foto.*.max' => 'Setiap foto maksimal 2 MB',
            'foto.*.mimes' => 'Foto harus berformat jpg atau png',
        ]);

        // Minimal satu tarif terisi (tarif yang kosong berarti jenis sewa dan transmisi itu tidak ditawarkan)
        if (empty($d['harga_sopir_manual']) && empty($d['harga_sopir_matic']) && empty($d['harga_lepas_kunci_manual']) && empty($d['harga_lepas_kunci_matic'])) {
            throw ValidationException::withMessages(['harga_sopir_manual' => ['Isi minimal satu tarif']]);
        }

        // Tarif lepas kunci yang tidak dikirim saat ubah dianggap dikosongkan: ubah mengganti seluruh data
        return $d + ['harga_lepas_kunci_manual' => null, 'harga_lepas_kunci_matic' => null];
    }
}
