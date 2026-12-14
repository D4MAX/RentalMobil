<?php

namespace App\Http\Requests\Api;

class PerpanjangRequest extends ApiRequest
{
    public function rules(): array
    {
        return ['tambah_hari' => ['required', 'integer', 'min:1', 'max:'.config('rental.maks_perpanjang_hari')]];
    }

    public function messages(): array
    {
        return [
            'tambah_hari.required' => 'Jumlah hari tambahan wajib diisi',
            'tambah_hari.integer' => 'Jumlah hari tambahan harus bilangan bulat',
            'tambah_hari.min' => 'Minimal tambah 1 hari',
            'tambah_hari.max' => 'Maksimal tambah '.config('rental.maks_perpanjang_hari').' hari',
        ];
    }
}
