<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/** Tipe untuk publik dan user: tanpa data internal. */
class TipeKatalogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $foto = $this->foto->map(fn ($f) => Storage::disk('public')->url($f->path_foto))->values()->all();
        // Lepas kunci hanya untuk transmisi yang punya unit aktif DAN tarifnya diisi (transmisi_unit diisi KatalogController)
        $transmisi = array_values(array_filter($this->transmisi_unit ?? [],
            fn ($t) => $t === 'matic' ? $this->harga_lepas_kunci_matic : $this->harga_lepas_kunci_manual));

        return [
            'id' => $this->id_tipe,
            'nama' => $this->nama,
            'merk' => $this->merk,
            'tahun' => $this->tahun,
            'kursi' => $this->kursi,
            'bahan_bakar' => $this->bahan_bakar,
            'tarif' => [
                'dengan_sopir' => $this->harga_sopir_per_hari,
                'lepas_kunci_manual' => in_array('manual', $transmisi, true) ? $this->harga_lepas_kunci_manual : null,
                'lepas_kunci_matic' => in_array('matic', $transmisi, true) ? $this->harga_lepas_kunci_matic : null,
            ],
            'transmisi_tersedia' => $transmisi,
            // Thumbnail khusus, cadangan foto galeri pertama, lalu null
            'thumbnail' => $this->thumbnail_path ? Storage::disk('public')->url($this->thumbnail_path) : ($foto[0] ?? null),
            'galeri' => $foto,
            'foto' => $foto, // = galeri; dipertahankan untuk FE lama
            'rating_rata' => $this->rating_rata !== null ? round((float) $this->rating_rata, 1) : null,
            'sisa_unit' => $this->sisa_unit ?? null,
        ];
    }
}
