<?php

namespace App\Models;

use App\Models\Traits\HasRegionAccess;
use App\Traits\FilterWilayahTrait;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Opendk extends Model
{
    use HasFactory, HasRegionAccess, FilterWilayahTrait;

    const ACTIVE_DAYS = 7;

    /** {@inheritdoc} */
    protected $table = 'opendk';

    /** {@inheritdoc} */
    protected $keyType = 'string';

    /** {@inheritdoc} */
    protected $guarded = [];

    /** {@inheritdoc} */
    protected $primaryKey = 'kode_kecamatan';

    /** {@inheritdoc} */
    public $incrementing = false;

    /** {@inheritdoc} */
    protected $casts = [
        'updated_at' => 'datetime',
        'tgl_rekam' => 'datetime',
        'batas_wilayah' => 'array',
    ];

    /**
     * Scope a query versi Opendk.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeVersi($query, $fillters = [])
    {
        return $query->filterDatatable($fillters)->selectRaw('versi, count(versi) as jumlah, right((LEFT(replace(versi, \'.\',\'\'),5)),4) as versi_clean')->groupBy(['versi']);
    }

    /**
     * Scope a query Kecamatan Opendk.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeKecamatan($query, $fillters = [])
    {
        return $query->filterDatatable($fillters)->select('*');
    }

    /**
     * Scope pengguna OpenDK untuk datatable dengan whitelist kolom aman.
     * Tidak menyertakan data sensitif seperti url, peta_wilayah, batas_wilayah,
     * nama_camat, jumlah_*, dan alamat.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopePengguna($query)
    {
        return $query->select([
            'kode_kecamatan',
            'kode_kabupaten',
            'kode_provinsi',
            'nama_kecamatan',
            'nama_kabupaten',
            'nama_provinsi',
            'versi',
            'sebutan_wilayah',
            'updated_at',
            'created_at',
        ]);
    }

    /**
     * Scope daftar kabupaten unik (satu baris per kode_kabupaten) beserta jumlah
     * kecamatan yang lolos filter. Dikelompokkan hanya berdasarkan kode, agar
     * nama kabupaten/provinsi yang berbeda ejaan tidak memunculkan baris ganda.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeKabupaten($query, $fillters = [])
    {
        return $query->filterDatatable($fillters)
            ->selectRaw('kode_kabupaten, MAX(nama_kabupaten) as nama_kabupaten, MAX(nama_provinsi) as nama_provinsi, MAX(kode_provinsi) as kode_provinsi, COUNT(*) as jumlah')
            ->groupBy('kode_kabupaten');
    }

    public function childKecamatan()
    {
        return $this->hasMany(Opendk::class, 'kode_kabupaten', 'kode_kabupaten');
    }

    protected function scopeFilterDatatable($query, $fillters)
    {
        return $query->when(! empty($fillters['versi_opendk']), function ($query) use ($fillters) {
            return $query->whereRaw("right((LEFT(replace(versi, '.',''),5)),4) = ?", [(string) $fillters['versi_opendk']]);
        })->when(! empty($fillters['akses_opendk']), function ($query) use ($fillters) {
            $interval = 'interval '.self::ACTIVE_DAYS.' day';
            $sign = '>=';
            switch($fillters['akses_opendk']) {
                case '1':
                    $interval = 'interval '.self::ACTIVE_DAYS.' day';
                    break;
                case '2':
                    $interval = 'interval 2 month';
                    break;
                case '3':
                    $interval = 'interval 2 month';
                    $sign = '<=';
                    break;
            }

            return $query->whereRaw('updated_at '.$sign.' now() - '.$interval);
        })->when(! (empty($fillters['kode_provinsi'])), function ($query) use ($fillters) {
            return $query->whereKodeProvinsi($fillters['kode_provinsi']);
        })->when(! (empty($fillters['kode_kabupaten'])), function ($query) use ($fillters) {
            return $query->whereKodeKabupaten($fillters['kode_kabupaten']);
        })->when(! (empty($fillters['kode_kecamatan'])), function ($query) use ($fillters) {
            return $query->whereKodeKecamatan($fillters['kode_kecamatan']);
        });
    }

    /**
     * Scope a query Kecamatan Opendk.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeSummaryCount($query, $groupByColumn)
    {
        return $query->selectRaw("count($groupByColumn) as total")->groupBy($groupByColumn);
    }

    public function scopeActive($query)
    {
        $request = request();

        return $query->when($request->period, function ($query) use ($request) {
            $dates = explode(' - ', $request->period);
            if (count($dates) === 2) {
                $start = $dates[0].' 00:00:00';
                $end = $dates[1].' 23:59:59';
                $query->whereRaw('updated_at between ? and ?', [$start, $end]);
            }
        }, function ($query) {
            $query->whereRaw('updated_at >= now() - interval '.self::ACTIVE_DAYS.' day');
        });
    }

    public function scopeNonActive($query)
    {
        return $query->whereRaw('updated_at <= now() - interval '.self::ACTIVE_DAYS.' day');
    }

    public function scopeWilayahKhusus($query)
    {
        $provinsi = session('provinsi');

        return $query
        ->when($provinsi, function ($query, $provinsi) {
            $query->where('kode_provinsi', $provinsi->kode_prov);
        });
    }

    /**
     * Scope a query jumlah Kecamatan.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeVersiTerbaru($query, $version)
    {
        return $query->where('versi', 'like', "%{$version}%");
    }

    public function getFormatUpdatedAtAttribute()
    {
        if ($this->updated_at) {
            return $this->updated_at->format('Y-m-d H:i:s');
        }

        return null;
    }

    public function scopeAktif($query, $batasTgl, $tglAwal = null)
    {
        if ($tglAwal) {
            $start = Carbon::parse($tglAwal)->startOfDay();
            $end = Carbon::parse($batasTgl)->endOfDay();

            return $query->whereBetween('updated_at', [$start, $end]);
        }

        $maksimalTanggal = Carbon::parse($batasTgl)->subDays(7)->startOfDay();

        return $query->where('updated_at', '>=', $maksimalTanggal);
    }

    /**
     * Scope a query laporan desa.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeFilter($query, array $fillters)
    {
        return $query
            ->when($fillters['period'] ?? false, function ($subQuery, $period) {
                $dates = explode(' - ', $period);
                if (count($dates) === 2) {
                    // Validasi jika tanggal awal dan akhir berbeda
                    if ($dates[0] !== $dates[1]) {
                        $subQuery->whereBetween('created_at', [$dates[0], $dates[1]]);
                    } else {
                        $subQuery->whereDate('created_at', '=', $dates[0]);
                    }
                }
            })->when(! empty($fillters['akses']), function ($query) use ($fillters) {
                $interval = 'interval '.self::ACTIVE_DAYS.' day';
                $sign = '>=';
                switch($fillters['akses']) {
                    case '4':
                        $interval = 'interval '.self::ACTIVE_DAYS.' day';
                        break;
                    case '2':
                        $interval = 'interval 2 month';
                        break;
                    case '1':
                        $interval = 'interval 2 month';
                        $sign = '<';
                        break;
                    case '3':
                        $interval = 'interval 4 month';
                        $sign = '<';
                        break;
                }

                return $query->whereRaw('updated_at '.$sign.' now() - '.$interval);
            })
            ->when($fillters['kode_provinsi'] ?? false, function ($query, $kode_provinsi) {
                $query->where('kode_provinsi', $kode_provinsi);
            })
            ->when($fillters['kode_kabupaten'] ?? false, function ($query, $kode_kabupaten) {
                $query->where('kode_kabupaten', $kode_kabupaten);
            })
            ->when($fillters['kode_kecamatan'] ?? false, function ($query, $kode_kecamatan) {
                $query->where('kode_kecamatan', $kode_kecamatan);
            });
    }
}
