<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiwayatDesa extends Model
{
    protected $table = 'riwayat_desa';

    protected $fillable = [
        'region_id',
        'kode_desa',
        'aksi',
        'nama_lama',
        'nama_baru',
        'kode_desa_lama',
        'kode_desa_baru',
        'jenis_peraturan',
        'nomor_peraturan',
        'tanggal_peraturan',
        'keterangan_peraturan',
        'berkas_path',
        'berkas_nama_asli',
        'berkas_mime',
        'berkas_ukuran',
        'created_by',
    ];

    protected $casts = [
        'tanggal_peraturan' => 'date',
    ];

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'region_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
