<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

class Region extends Model
{
    use HasFactory;
    use SoftDeletes;

    /** {@inheritdoc} */
    protected $table = 'tbl_regions';

    /** {@inheritdoc} */
    protected $fillable = [
        'region_code',
        'region_name',
        'new_region_name',
        'keterangan',
        'parent_code',
        'desa_id',
    ];

    /**
     * Scope a query daftar provinsi.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeProvinsi($query)
    {
        return $query
            ->select(
                'tbl_regions.id',
                'tbl_regions.region_code AS kode_provinsi',
                'tbl_regions.region_name AS nama_provinsi',
                'tbl_regions.new_region_name AS nama_provinsi_baru',
                'tbl_regions.keterangan',
            )->where('parent_code', 0);
    }

    /**
     * Scope a query daftar kabupaten.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeKabupaten($query)
    {
        return $query
            ->select(
                'tbl_regions.id',
                'tbl_regions.region_code AS kode_kabupaten',
                'tbl_regions.region_name AS nama_kabupaten',
                'tbl_regions.new_region_name AS nama_kabupaten_baru',
                'prov.region_code AS kode_provinsi',
                'prov.region_name AS nama_provinsi',
                'tbl_regions.keterangan',
            )
            ->leftJoin('tbl_regions AS prov', 'tbl_regions.parent_code', '=', 'prov.region_code')
            ->whereRaw('LENGTH(tbl_regions.parent_code) = 2');
    }

    /**
     * Scope a query daftar kecamatan.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeKecamatan($query)
    {
        return $query
            ->select(
                'tbl_regions.id',
                'tbl_regions.region_code AS kode_kecamatan',
                'tbl_regions.new_region_name AS nama_kecamatan_baru',
                'kab.region_code AS kode_kabupaten',
                'prov.region_code AS kode_provinsi',
                'prov.region_name AS nama_provinsi',
                'tbl_regions.keterangan',
            )->selectRaw('coalesce(tbl_regions.new_region_name, tbl_regions.region_name) AS nama_kecamatan')
            ->selectRaw('coalesce(kab.new_region_name, kab.region_name) AS nama_kabupaten')
            ->join('tbl_regions AS kab', 'tbl_regions.parent_code', '=', 'kab.region_code')
            ->join('tbl_regions AS prov', 'kab.parent_code', '=', 'prov.region_code')
            ->whereRaw('LENGTH(tbl_regions.parent_code) = 5');
    }

    /**
     * Scope a query daftar desa.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeDesa($query)
    {
        return $query
            ->select(
                'tbl_regions.id',
                'tbl_regions.region_code AS kode_desa',
                'tbl_regions.region_name AS nama_desa',
                'tbl_regions.new_region_name AS nama_desa_baru',
                'kec.region_code AS kode_kecamatan',
                'kec.region_name AS nama_kecamatan',
                'kab.region_code AS kode_kabupaten',
                'kab.region_name AS nama_kabupaten',
                'prov.region_code AS kode_provinsi',
                'prov.region_name AS nama_provinsi',
                'tbl_regions.keterangan',
            )
            ->join('tbl_regions AS kec', 'tbl_regions.parent_code', '=', 'kec.region_code')
            ->join('tbl_regions AS kab', 'kec.parent_code', '=', 'kab.region_code')
            ->join('tbl_regions AS prov', 'kab.parent_code', '=', 'prov.region_code')
            ->whereRaw('LENGTH(tbl_regions.parent_code) = 8');
    }

    /**
     * Riwayat perubahan (tambah dan ubah nama) untuk desa ini.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function riwayat()
    {
        return $this->hasMany(RiwayatDesa::class, 'region_id')->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * Batasi query desa (scope desa()/kecamatan()) ke wilayah Admin Wilayah.
     * Pengguna selain Admin Wilayah tidak dibatasi.
     *
     * Scope ini mengandalkan alias join `kab` dan `prov` yang sudah ada pada
     * scopeDesa() dan scopeKecamatan().
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeAksesWilayahUser($query, ?User $user = null)
    {
        $user ??= Auth::user();

        if (! $user || ! $user->hasRole('Admin Wilayah')) {
            return $query;
        }

        $akses = $user->userRegionAccess;

        if ($akses?->kode_kabupaten) {
            return $query->where('kab.region_code', $akses->kode_kabupaten);
        }

        if ($akses?->kode_provinsi) {
            return $query->where('prov.region_code', $akses->kode_provinsi);
        }

        return $query->whereRaw('1 = 0');
    }

    /**
     * Apakah id ini desa dan boleh diakses pengguna. Admin Wilayah dibatasi wilayahnya.
     */
    public static function desaTerizinkan(int|string $id, ?User $user = null): bool
    {
        $user ??= Auth::user();

        // Id harus benar-benar desa (bukan provinsi/kabupaten/kecamatan) untuk semua pengguna
        $query = static::desa()->where('tbl_regions.id', $id);

        if (! $user || ! $user->hasRole('Admin Wilayah')) {
            return $query->exists();
        }

        return $query->aksesWilayahUser($user)->exists();
    }

    /**
     * Apakah kode ini tingkat desa (format XX.XX.XX.XXXX). Provinsi, kabupaten, dan kecamatan bukan desa.
     */
    public static function isKodeDesa(string $kode): bool
    {
        return preg_match('/^\d{2}\.\d{2}\.\d{2}\.\d{4}$/', $kode) === 1;
    }

    /**
     * Apakah kode wilayah (provinsi, kabupaten, kecamatan, atau desa) berada di dalam
     * wilayah akses pengguna. Dipakai untuk memeriksa berkas impor sebelum diproses.
     */
    public static function kodeTerizinkan(string $kode, ?User $user = null): bool
    {
        $user ??= Auth::user();

        if (! $user || ! $user->hasRole('Admin Wilayah')) {
            return true;
        }

        $akses = $user->userRegionAccess;
        $batas = $akses?->kode_kabupaten ?: $akses?->kode_provinsi;

        if (! $batas || $kode === '') {
            return false;
        }

        // Hanya kode di bawah batas; kode batas itu sendiri (kabupaten/provinsi) tidak diizinkan
        return $kode !== $batas && str_starts_with($kode, $batas.'.');
    }

    /**
     * Apakah kecamatan dengan kode ini boleh dipakai sebagai induk desa oleh pengguna.
     */
    public static function kecamatanTerizinkan(string $kodeKecamatan, ?User $user = null): bool
    {
        $user ??= Auth::user();

        if (! $user || ! $user->hasRole('Admin Wilayah')) {
            return true;
        }

        return static::kecamatan()->aksesWilayahUser($user)->where('tbl_regions.region_code', $kodeKecamatan)->exists();
    }

    /**
     * Get all of thn child for the Region
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function child()
    {
        return $this->hasMany(Region::class, 'parent_code', 'region_code');
    }

    public function scopeLevelKecamatan($query)
    {
        return $query->whereRaw('LENGTH(tbl_regions.parent_code) = 5');
    }

    /**
     * Get all of the opendk for the Region
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function opendk()
    {
        return $this->hasMany(Opendk::class, 'kode_kecamatan', 'region_code')->whereRaw('LENGTH(tbl_regions.parent_code) = 5');
    }

    /**
     * Get the boundary for this region.
     *
     * @return \Illuminate\Database\Eloquent\Relations\hasOne
     */
    public function boundary()
    {
        return $this->hasOne(WilayahBoundary::class, 'kode', 'region_code');
    }

    public static function boot()
    {
        parent::boot();

        if (Auth::user()) {
            $user_id = Auth::user()->id;
            static::creating(function ($model) use ($user_id) {
                $model->created_by = $user_id;
                $model->updated_by = $user_id;
            });
            static::updating(function ($model) use ($user_id) {
                $model->updated_by = $user_id;
            });
        }
    }
}
