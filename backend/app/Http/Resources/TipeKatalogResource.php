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
            fn ($t) => $this->{"harga_lepas_kunci_{$t}"}));
        // Tarif hanya untuk transmisi yang punya unit (pada rentang tanggal bila ada); null = tidak bisa dipesan
        $tarif = fn (string $jenis, string $t) => in_array($t, $this->transmisi_unit ?? [], true) ? $this->{"harga_{$jenis}_{$t}"} : null;

        return [
            'id' => $this->id_tipe,
            'nama' => $this->nama,
            'merk' => $this->merk,
            'tahun' => $this->tahun,
            'kursi' => $this->kursi,
            'bahan_bakar' => $this->bahan_bakar,
            'tarif' => [
                // Tarif sopir terendah tipe ini tanpa melihat stok; dipertahankan untuk FE lama, bukan dasar tagihan
                'dengan_sopir' => collect([$this->harga_sopir_manual, $this->harga_sopir_matic])->filter()->min(),
                'dengan_sopir_manual' => $tarif('sopir', 'manual'),
                'dengan_sopir_matic' => $tarif('sopir', 'matic'),
                'lepas_kunci_manual' => $tarif('lepas_kunci', 'manual'),
                'lepas_kunci_matic' => $tarif('lepas_kunci', 'matic'),
            ],
            'transmisi_tersedia' => $transmisi,
            // Thumbnail khusus, cadangan foto galeri pertama, lalu null
            'thumbnail' => $this->thumbnail_path ? Storage::disk('public')->url($this->thumbnail_path) : ($foto[0] ?? null),
            'galeri' => $foto,
            'foto' => $foto, // = galeri; dipertahankan untuk FE lama
            'rating_rata' => $this->rating_rata !== null ? round((float) $this->rating_rata, 1) : null,
            'sisa_unit' => $this->sisa_unit ?? null,
            // Stok fisik per transmisi pada rentang tanggal, untuk kedua jenis sewa (null tanpa tanggal)
            'sisa_per_transmisi' => $this->sisa_per_transmisi ?? null,
        ];
    }
}
