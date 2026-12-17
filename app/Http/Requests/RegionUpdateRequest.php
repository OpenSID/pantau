<?php

namespace App\Http\Requests;

use App\Models\Region;

class RegionUpdateRequest extends RegionRequest
{
    /**
     * Lampiran wajib bila nama desa berubah. Nama dibandingkan dengan nama efektif
     * (nama baru jika sudah pernah diubah, jika tidak nama asli) setelah trim.
     */
    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $desa = Region::find($this->route('desa'));

            if (! $desa) {
                return;
            }

            $namaEfektif = trim((string) ($desa->new_region_name ?? $desa->region_name));
            $namaInput = trim((string) $this->input('region_name'));

            if ($namaInput !== '' && $namaInput !== $namaEfektif && ! $this->hasFile('lampiran')) {
                $validator->errors()->add('lampiran', 'Lampiran wajib diisi jika nama desa diubah.');
            }
        });
    }
}
