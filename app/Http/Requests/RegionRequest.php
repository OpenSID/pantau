<?php

namespace App\Http\Requests;

use App\Models\Region;
use Illuminate\Foundation\Http\FormRequest;

class RegionRequest extends FormRequest
{
    /**
     * Admin Wilayah hanya boleh mengelola desa di wilayahnya dan memilih kecamatan di wilayahnya.
     * Pemeriksaan ini dijalankan sebelum validasi.
     */
    public function authorize()
    {
        if ($this->route('desa') && ! Region::desaTerizinkan($this->route('desa'), $this->user())) {
            return false;
        }

        if ($this->filled('parent_code') && ! Region::kecamatanTerizinkan((string) $this->input('parent_code'), $this->user())) {
            return false;
        }

        if ($this->filled('region_code') && ! Region::kodeTerizinkan(trim((string) $this->input('region_code')), $this->user())) {
            return false;
        }

        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'region_code' => [
                'required',
                'string',
                'min:2',
                'max:15',
                // Format kode desa: XX.XX.XX.XXXX (semua kode desa yang ada mengikuti format ini)
                'regex:/^\d{2}\.\d{2}\.\d{2}\.\d{4}$/',
                "unique:tbl_regions,region_code,{$this->route('desa')}",
            ],
            'region_name' => 'required|string|min:1|max:80',
            'parent_code' => 'required|string|min:2|max:15',
            'keterangan' => 'max:250',
            // Lampiran dasar hukum (opsional di form ini; wajib di RegionUpdateRequest bila nama berubah)
            'lampiran' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'jenis_peraturan' => 'nullable|string|max:100',
            'nomor_peraturan' => 'nullable|string|max:100',
            'tanggal_peraturan' => 'nullable|date',
            'keterangan_peraturan' => 'nullable|string|max:1000',
        ];
    }
}
