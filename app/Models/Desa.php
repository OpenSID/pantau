<?php

namespace App\Models;

use App\Models\Traits\HasRegionAccess;
use App\Traits\FilterWilayahTrait;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Desa extends Model
{
    use HasFactory, HasRegionAccess, FilterWilayahTrait;

    public const TEMA_PRO = ['Silir', 'Batuah', 'Pusako', 'DeNava', 'Lestari'];

    /**
     * Tema bawaan OpenSID. Satu-satunya sumber daftar untuk kartu, tabel, dan total
     * di laporan tema bawaan. Tidak boleh beririsan dengan TEMA_PRO.
     */
    public const TEMA_BAWAAN = ['Esensi', 'Natra', 'Palanta'];

    /**
     * Definisi "Aktif Bulanan": diakses sejak DATE(now() - interval 29 day),
     * yaitu hari ini + 29 hari sebelumnya = 30 hari kalender.
     */
    public const HARI_AKTIF_BULANAN = 29;

    /** Definisi "Aktif Mingguan": diakses dalam 7 hari terakhir. */
    public const HARI_AKTIF_MINGGUAN = 7;

    /** {@inheritdoc} */
    protected $table = 'desa';

    /** {@inheritdoc} */
    protected $appends = ['format_created_at'];

    /** {@inheritdoc} */
    protected $casts = [
        'tgl_rekam_lokal' => 'datetime',
        'tgl_rekam_hosting' => 'datetime',
        'tgl_akses_lokal' => 'datetime',
        'tgl_akses_hosting' => 'datetime',
        'kontak' => 'array',
        'anjungan' => 'bool',
        'tema' => 'string',
        'sebutan_desa' => 'string',
        'layanan' => 'string',
        'domain_updated_at' => 'datetime'
    ];

    /** {@inheritdoc} */
    protected $guarded = [];

    /**
     * Define a one-to-many relationship.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function akses(): HasMany
    {
        return $this->hasMany(Akses::class);
    }

    /**
     * Define a one-to-many relationship with domain history.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function domainHistories(): HasMany
    {
        return $this->hasMany(DomainHistory::class);
    }

    /**
     * Get current active domain.
     *
     * @return string|null
     */
    public function currentDomain(): ?string
    {
        return $this->domain;
    }

    /**
     * Define a many-to-many relationship.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany
     */
    public function notifikasi(): BelongsToMany
    {
        return $this->belongsToMany(Notifikasi::class, 'notifikasi_desa', 'id_desa', 'id_notifikasi');
    }

    /**
     * Ubah string periode daterangepicker "Y-m-d - Y-m-d" menjadi rentang datetime.
     *
     * Dipakai bersama oleh kartu desa aktif (scopeJumlahDesa) dan filter tabel
     * (scopeFillter) agar keduanya memakai satu definisi rentang yang sama.
     *
     * @return array{0: string, 1: string}|null [awal 00:00:00, akhir 23:59:59] atau null jika tidak valid
     */
    public static function parsePeriode($period): ?array
    {
        if (! is_string($period) || $period === '') {
            return null;
        }

        $dates = explode(' - ', $period);
        if (count($dates) !== 2) {
            return null;
        }

        $parsed = [];
        foreach ($dates as $date) {
            $date = trim($date);
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                return null;
            }

            try {
                $carbon = Carbon::createFromFormat('!Y-m-d', $date);
            } catch (\Throwable $e) {
                return null;
            }

            // Tolak tanggal yang "meluap" seperti 2025-13-01 atau 2025-02-30
            if (! $carbon || $carbon->format('Y-m-d') !== $date) {
                return null;
            }

            $parsed[] = $carbon;
        }

        if ($parsed[0]->gt($parsed[1])) {
            return null;
        }

        return [
            $parsed[0]->format('Y-m-d').' 00:00:00',
            $parsed[1]->format('Y-m-d').' 23:59:59',
        ];
    }

    /**
     * Scope a query jumlah desa.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeJumlahDesa(Builder $query): Builder
    {
        $states = '';
        $version = lastrelease_opensid();
        $sqlOnline = self::sqlOnline('x.');
        $sqlOffline = self::sqlOffline('x.');

        $user = auth()->user();

        if ($user && $user->hasRole('Admin Wilayah')) {
            $regionAccess = $user->userRegionAccess;
            if ($regionAccess->kode_kabupaten) {
                $safe_kode = DB::connection()->getPdo()->quote($regionAccess->kode_kabupaten);
                $states = "and x.kode_kabupaten={$safe_kode}";
            } elseif ($regionAccess->kode_provinsi) {
                $safe_kode = DB::connection()->getPdo()->quote($regionAccess->kode_provinsi);
                $states = "and x.kode_provinsi={$safe_kode}";
            }
        }

        if ($provinsi = session('provinsi')) {
            $safe_kode = DB::connection()->getPdo()->quote($provinsi->kode_prov);
            $states = "and x.kode_provinsi={$safe_kode}";
        }

        $filterWilayah = Desa::desaValid();
        $request = request();
        if ($request->kode_provinsi || $request->kode_kabupaten || $request->kode_kecamatan) {
            $filterWilayah = $filterWilayah->filterWilayah($request);
        }
        $filterWilayah = $filterWilayah->toBoundSql();
        if ($filterWilayah) {
            $filterWilayah = Str::replaceFirst('select * from `desa` where ', 'and ', $filterWilayah);
            $filterWilayah = Str::replaceMatches('/\b(kode_provinsi|kode_kabupaten|kode_kecamatan)\b/', 'x.$1', $filterWilayah);
            $filterWilayah = Str::replace('`', '', $filterWilayah);
        }

        return $query
            ->selectRaw('count(id) as desa_total')
            ->selectRaw('count(distinct kode_kabupaten) as kabupaten_total')
            ->selectRaw("(select count(distinct x.kode_kabupaten) from desa as x where (x.versi_hosting like '{$version}-premium%' or x.versi_lokal like '{$version}-premium%') {$states} {$filterWilayah}) as kabupaten_premium")
            ->selectRaw("(select count(distinct x.kode_kabupaten) from desa as x where {$sqlOffline} {$states} {$filterWilayah}) kabupaten_offline")
            ->selectRaw("(select count(distinct x.kode_kabupaten) from desa as x where {$sqlOnline} {$states} {$filterWilayah}) kabupaten_online")
            ->selectRaw("(select count(id) from desa as x where x.jenis = 2 {$states} {$filterWilayah}) bukan_desa")
            ->selectRaw("(select count(id) from desa as x where greatest(coalesce(x.tgl_akses_lokal, '1970-01-01 00:00:00'), coalesce(x.tgl_akses_hosting, '1970-01-01 00:00:00')) >= now() - interval 4 month and greatest(coalesce(x.tgl_akses_lokal, '1970-01-01 00:00:00'), coalesce(x.tgl_akses_hosting, '1970-01-01 00:00:00')) < DATE(now() - interval ".self::HARI_AKTIF_BULANAN." day) {$states} {$filterWilayah}) tidak_aktif")
            ->when(self::parsePeriode($request->period), function ($query, $range) use ($states, $filterWilayah) {
                [$start, $end] = $range;
                $query->selectRaw("
                (
                    select count(id)
                    from desa as x
                    where greatest(
                        coalesce(x.tgl_akses_lokal, '1970-01-01 00:00:00'),
                        coalesce(x.tgl_akses_hosting, '1970-01-01 00:00:00')
                    ) between ? and ?
                    {$states} {$filterWilayah}
                ) as aktif
                ", [$start, $end])
                ->selectRaw("
                (
                    select count(id)
                    from desa as x
                    where x.versi_hosting <> ''
                    and greatest(
                        coalesce(x.tgl_akses_lokal, '1970-01-01 00:00:00'),
                        coalesce(x.tgl_akses_hosting, '1970-01-01 00:00:00')
                    ) between ? and ?
                    {$states} {$filterWilayah}
                ) as desa_online
                ", [$start, $end])
                ->selectRaw("
                (
                    select count(id)
                    from desa as x
                    where x.versi_lokal <> ''
                    and x.versi_hosting is null
                    and coalesce(x.tgl_akses_lokal, '1970-01-01 00:00:00') between ? and ?
                    {$states} {$filterWilayah}
                ) as desa_offline
                ", [$start, $end]);
            }, function ($query) use ($states, $filterWilayah, $sqlOnline, $sqlOffline) {
                $query->selectRaw("
                (
                    select count(id)
                    from desa as x
                    where greatest(
                        coalesce(x.tgl_akses_lokal, '1970-01-01 00:00:00'),
                        coalesce(x.tgl_akses_hosting, '1970-01-01 00:00:00')
                    ) >= DATE(now() - interval ".self::HARI_AKTIF_BULANAN." day)
                    {$states} {$filterWilayah}
                ) as aktif
                ")
                ->selectRaw("
                (
                    select count(id)
                    from desa as x
                    where {$sqlOnline}
                    and greatest(
                        coalesce(x.tgl_akses_lokal, '1970-01-01 00:00:00'),
                        coalesce(x.tgl_akses_hosting, '1970-01-01 00:00:00')
                    ) >= DATE(now() - interval ".self::HARI_AKTIF_BULANAN." day)
                    {$states} {$filterWilayah}
                ) as desa_online
                ")
                ->selectRaw("
                (
                    select count(id)
                    from desa as x
                    where {$sqlOffline}
                    and greatest(
                        coalesce(x.tgl_akses_lokal, '1970-01-01 00:00:00'),
                        coalesce(x.tgl_akses_hosting, '1970-01-01 00:00:00')
                    ) >= DATE(now() - interval ".self::HARI_AKTIF_BULANAN." day)
                    {$states} {$filterWilayah}
                ) as desa_offline
                ");
            })
            ->when($provinsi, function ($query, $provinsi) {
                $query->where('kode_provinsi', $provinsi->kode_prov);
            })->desaValid();
    }

    /**
     * Scope a query desa baru.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeDesaBaru(Builder $query, array $fillters = []): Builder
    {
        return $query
            ->select(['*'])
            ->selectRaw('(CASE WHEN (versi_hosting IS NULL) THEN versi_lokal WHEN (versi_lokal IS NULL) THEN versi_hosting WHEN (tgl_rekam_hosting > tgl_rekam_lokal) THEN versi_hosting ELSE versi_lokal END) as versi')
            ->selectRaw("date_format(greatest(coalesce(tgl_akses_lokal, 0), coalesce(tgl_akses_hosting, 0)), '%Y-%m-%d') as tgl_akses")
            ->when(isset($fillters['akses']) && $fillters['akses'] !== '', function ($query) use ($fillters) {
                switch ((string) $fillters['akses']) {
                    case '0':
                        break;
                    case '4':
                        $query->where('created_at', '>=', now()->subDays(7));
                        break;
                    case '6':
                        $query->where('created_at', '>=', now()->subDays(30));
                        break;
                    case '7':
                        $query->where('created_at', '>=', now()->subMonths(3));
                        break;
                    case '8':
                        $query->where('created_at', '>=', now()->subMonths(6));
                        break;
                    case '2':
                        $query->where('created_at', '>=', now()->subMonths(2));
                        break;
                    case '1':
                        $query->where('created_at', '<', now()->subMonths(2));
                        break;
                    case '3':
                        $query->where('created_at', '<', now()->subMonths(4));
                        break;
                    case '9':
                        $query->where('created_at', '<', now()->subMonths(6));
                        break;
                    default:
                        $query->where('created_at', '>=', now()->subDays(7));
                        break;
                }
            }, function ($query) {
                $query->where('created_at', '>=', now()->subDays(7));
            })
            // filter ip lokal
            //->whereRaw("(CASE WHEN ((url_hosting = '' || url_hosting IS NULL) && (url_lokal Like 'localhost%' || url_lokal Like '10.%' || url_lokal Like '127.%' || url_lokal Like '192.168.%' || url_lokal Like '169.254.%' || url_lokal REGEXP '(^172\.1[6-9]\.)|(^172\.2[0-9]\.)|(^172\.3[0-1]\.)')) THEN 0 ELSE 1 END) = 1") // 0 = i local
            ->when(session('provinsi'), function ($query, $provinsi) {
                $query->where('kode_provinsi', $provinsi->kode_prov);
            });
    }

    public function scopeSemuaDesa(Builder $query): Builder
    {
        return $query
            ->select(['*'])
            ->selectRaw('(CASE WHEN (versi_hosting IS NULL) THEN versi_lokal WHEN (versi_lokal IS NULL) THEN versi_hosting WHEN (tgl_rekam_hosting > tgl_rekam_lokal) THEN versi_hosting ELSE versi_lokal END) as versi')
            // filter ip lokal
            //->whereRaw("(CASE WHEN ((url_hosting = '' || url_hosting IS NULL) && (url_lokal Like 'localhost%' || url_lokal Like '10.%' || url_lokal Like '127.%' || url_lokal Like '192.168.%' || url_lokal Like '169.254.%' || url_lokal REGEXP '(^172\.1[6-9]\.)|(^172\.2[0-9]\.)|(^172\.3[0-1]\.)')) THEN 0 ELSE 1 END) = 1") // 0 = i local
            ->when(session('provinsi'), function ($query, $provinsi) {
                $query->where('kode_provinsi', $provinsi->kode_prov);
            });
    }

    /**
     * Scope semua desa untuk tampilan publik — whitelist kolom aman, tanpa PII.
     *
     * Kolom yang TIDAK disertakan (PII & infrastruktur):
     * email_desa, telepon, kontak, ip_lokal, ip_hosting,
     * url_lokal, url_hosting, lat, lng, alamat_kantor,
     * kode_pos, anjungan, tgl_rekam_*, tgl_akses_*, opensid_valid, jenis.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeSemuaDesaPublik(Builder $query): Builder
    {
        return $query
            ->select([
                'nama_desa',
                'nama_kecamatan',
                'kode_kecamatan',
                'nama_kabupaten',
                'kode_kabupaten',
                'nama_provinsi',
                'kode_provinsi',
                'versi_lokal',
                'versi_hosting',
                'modul_tte',
                'jml_surat_tte',
                'updated_at',
                'created_at',
            ])
            ->selectRaw('(CASE WHEN (versi_hosting IS NULL) THEN versi_lokal WHEN (versi_lokal IS NULL) THEN versi_hosting WHEN (tgl_rekam_hosting > tgl_rekam_lokal) THEN versi_hosting ELSE versi_lokal END) as versi')
            ->when(session('provinsi'), function ($query, $provinsi) {
                $query->where('kode_provinsi', $provinsi->kode_prov);
            });
    }

    /**
     * Scope semua desa untuk user terautentikasi — kolom lebih lengkap termasuk URL.
     * Tetap TIDAK menyertakan PII individu (email_desa, telepon, kontak, IP).
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeSemuaDesaAuth(Builder $query): Builder
    {
        return $query
            ->select([
                'id',
                'nama_desa',
                'kode_desa',
                'nama_kecamatan',
                'kode_kecamatan',
                'nama_kabupaten',
                'kode_kabupaten',
                'nama_provinsi',
                'kode_provinsi',
                'versi_lokal',
                'versi_hosting',
                'modul_tte',
                'jml_surat_tte',
                'updated_at',
                'created_at',
                'url_hosting',
                'domain',
            ])
            ->selectRaw('(CASE WHEN (versi_hosting IS NULL) THEN versi_lokal WHEN (versi_lokal IS NULL) THEN versi_hosting WHEN (tgl_rekam_hosting > tgl_rekam_lokal) THEN versi_hosting ELSE versi_lokal END) as versi')
            ->selectRaw('(select count(*) from domain_histories dh where dh.desa_id = desa.id) as jumlah_domain')
            ->when(session('provinsi'), function ($query, $provinsi) {
                $query->where('kode_provinsi', $provinsi->kode_prov);
            });
    }

    public function scopeDesaValid(Builder $query): Builder
    {
        return $query->whereRaw('1 = 1');
        //return $query->whereRaw("(CASE WHEN ((url_hosting = '' || url_hosting IS NULL) && (url_lokal Like 'localhost%' || url_lokal Like '10.%' || url_lokal Like '127.%' || url_lokal Like '192.168.%' || url_lokal Like '169.254.%' || url_lokal REGEXP '(^172\.1[6-9]\.)|(^172\.2[0-9]\.)|(^172\.3[0-1]\.)')) THEN 0 ELSE 1 END) = 1"); // 0 = i local;
    }

    /**
     * Scope desa "Aktif Bulanan": diakses (lokal/hosting) dalam 30 hari kalender terakhir.
     * Definisi ini sama dengan kartu "Desa Aktif" di dashboard admin (scopeJumlahDesa).
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeAktifBulanan($query)
    {
        $table = $this->getTable();

        return $query->whereRaw(
            "greatest(coalesce({$table}.tgl_akses_lokal, 0), coalesce({$table}.tgl_akses_hosting, 0)) >= DATE(now() - interval ".self::HARI_AKTIF_BULANAN.' day)'
        );
    }

    /**
     * Scope a query review desa.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeReviewDesa(Builder $query, array $fillters = []): Builder
    {
        return $query
            ->select(['*'])
            ->selectRaw("date_format(greatest(coalesce(tgl_akses_lokal, 0), coalesce(tgl_akses_hosting, 0)),'%Y-%m-%d') as tgl_akses")
            // Pelengkap scopeAktifBulanan(): desa yang tidak diakses dalam 30 hari kalender terakhir.
            ->whereRaw('greatest(coalesce(tgl_akses_lokal, 0), coalesce(tgl_akses_hosting, 0)) < DATE(now() - interval '.self::HARI_AKTIF_BULANAN.' day)')
            ->when(isset($fillters['akses']) && $fillters['akses'] !== '' && $fillters['akses'] != 0, function ($query) use ($fillters) {
                switch ((string) $fillters['akses']) {
                    case '1':
                        $query->whereRaw('greatest(coalesce(tgl_akses_lokal, 0), coalesce(tgl_akses_hosting, 0)) < now() - interval 2 month');
                        break;
                    case '2':
                        $query->whereRaw('greatest(coalesce(tgl_akses_lokal, 0), coalesce(tgl_akses_hosting, 0)) >= now() - interval 2 month');
                        break;
                    case '3':
                        $query->whereRaw('greatest(coalesce(tgl_akses_lokal, 0), coalesce(tgl_akses_hosting, 0)) < now() - interval 4 month');
                        break;
                    case '4':
                        $query->whereRaw('greatest(coalesce(tgl_akses_lokal, 0), coalesce(tgl_akses_hosting, 0)) >= now() - interval 7 day');
                        break;
                    case '5':
                        $query->whereRaw(self::sqlOffline().' and coalesce(tgl_akses_lokal, 0) >= now() - interval 7 day');
                        break;
                    case '6':
                        $query->whereRaw('greatest(coalesce(tgl_akses_lokal, 0), coalesce(tgl_akses_hosting, 0)) >= DATE(now() - interval '.self::HARI_AKTIF_BULANAN.' day)');
                        break;
                    case '7':
                        $query->whereRaw('greatest(coalesce(tgl_akses_lokal, 0), coalesce(tgl_akses_hosting, 0)) >= now() - interval 3 month');
                        break;
                    case '8':
                        $query->whereRaw('greatest(coalesce(tgl_akses_lokal, 0), coalesce(tgl_akses_hosting, 0)) >= now() - interval 6 month');
                        break;
                    case '9':
                        $query->whereRaw('greatest(coalesce(tgl_akses_lokal, 0), coalesce(tgl_akses_hosting, 0)) < now() - interval 6 month');
                        break;
                }
            })
            ->when(session('provinsi'), function ($query, $provinsi) {
                $query->where('kode_provinsi', $provinsi->kode_prov);
            });
    }

    /**
     * Scope a query kabupaten kosong.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeKabupatenKosong(Builder $query): array
    {
        $user = auth()->user();

        $regionFilter = '';

        if ($user && $user->hasRole('Admin Wilayah')) {
            $regionAccess = $user->userRegionAccess;
            if ($regionAccess->kode_kabupaten) {
                $safe_kode = DB::connection()->getPdo()->quote($regionAccess->kode_kabupaten);
                $regionFilter = "and t.region_code = {$safe_kode}";
            } elseif ($regionAccess->kode_provinsi) {
                $safe_kode = DB::connection()->getPdo()->quote($regionAccess->kode_provinsi);
                $regionFilter = "and left(t.region_code, 2) = {$safe_kode}";
            }
        }

        return DB::select("select a.region_code, a.region_name as nama_kabupaten, c.region_name as nama_provinsi, b.jml_desa from (select region_code, region_name from `tbl_regions` t left join desa d on t.region_name = d.nama_kabupaten where length(region_code) = 5 and region_name not like 'kota %' and d.id is null {$regionFilter}) a left join (select left(region_code, 5) as kabupaten_code, left(region_code, 2) as provinsi_code, count(*) as jml_desa from tbl_regions where char_length(region_code) = 13 group by kabupaten_code, provinsi_code ) b on a.region_code = b.kabupaten_code left join tbl_regions c on c.region_code = b.provinsi_code order by a.region_code");
    }

    /**
     * Scope a query kabupaten OpenSID.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeKabupatenOpenSID(Builder $query, array $fillters = []): Builder
    {
        // Versi premium hanya dibutuhkan untuk filter status 3, di-resolve sekali di luar subquery
        $versiPremium = ($fillters['status'] ?? null) == 3 ? lastrelease_opensid() : null;

        return $query
            ->selectRaw('sub.kode_kabupaten')
            ->selectRaw('sub.nama_kabupaten')
            ->selectRaw('sub.kode_provinsi')
            ->selectRaw('sub.nama_provinsi')
            ->selectRaw("count(case when ".self::sqlOffline()." then 1 else null end) as 'offline'")
            ->selectRaw("count(case when ".self::sqlOnline()." then 1 else null end) as 'online'")
            ->fromSub(function ($query) use ($fillters, $versiPremium) {
                $query
                    ->select(
                        'd.versi_lokal',
                        'd.versi_hosting',
                        'desa.kode_kabupaten',
                        'desa.nama_kabupaten',
                        'desa.kode_provinsi',
                        'desa.nama_provinsi'
                    )
                    ->from('desa')
                    ->leftJoin('desa as d', 'desa.kode_desa', 'd.kode_desa')
                    ->whereRaw("desa.kode_kabupaten <> ''")
                    // filter
                    // $query di dalam fromSub adalah Query\Builder, jadi memakai helper statis, bukan scope model
                    ->when($fillters['status'] == 1, function ($query) {
                        self::whereHostingOnline($query, 'desa');
                    })
                    ->when($fillters['status'] == 2, function ($query) {
                        self::whereHostingOffline($query, 'desa');
                    })
                    ->when($fillters['status'] == 3, function ($query) use ($versiPremium) {
                        $query->where(function ($q) use ($versiPremium) {
                            $q->where('d.versi_hosting', 'like', "{$versiPremium}-premium%")
                                ->orWhere('d.versi_lokal', 'like', "{$versiPremium}-premium%");
                        });
                    });
            }, 'sub')
            ->when(session('provinsi'), function ($query, $provinsi) {
                $query->where('sub.kode_provinsi', $provinsi->kode_prov);
            })
            ->groupBy(['sub.nama_kabupaten', 'sub.nama_provinsi']);
    }

    /**
     * Scope a query versi OpenSID.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeVersiOpenSID(Builder $query, array $fillters = []): Builder
    {
        return $query->fromSub(function ($query) use ($fillters) {
            $query->selectRaw("versi, sum( CASE WHEN jenis = 'offline' THEN 1 ELSE 0 END ) AS offline, sum( CASE WHEN jenis = 'online' THEN 1 ELSE 0 END ) AS online")
                ->fromSub(function ($query) use ($fillters) {
                    // Satu baris per desa (tanpa UNION ALL agar desa dengan dua versi tidak dihitung ganda):
                    // versi hosting jika online, selain itu versi lokal.
                    $tglAkses = 'CASE WHEN '.self::sqlOnline().' THEN tgl_akses_hosting ELSE tgl_akses_lokal END';

                    $query
                        ->selectRaw('CASE WHEN '.self::sqlOnline().' THEN versi_hosting ELSE versi_lokal END AS versi')
                        ->selectRaw("CASE WHEN ".self::sqlOnline()." THEN 'online' ELSE 'offline' END AS jenis")
                        ->filterWilayah(request())
                        ->whereRaw(self::sqlOnline().' OR '.self::sqlOffline())
                        ->when(session('provinsi'), function ($query, $provinsi) {
                            $query->where('kode_provinsi', $provinsi->kode_prov);
                        })
                        ->when($fillters['aktif'] == '1', function ($query) use ($tglAkses) {
                            $query->whereRaw("coalesce({$tglAkses}, 0) >= now() - interval 7 day");
                        })
                        ->when($fillters['aktif'] == '0', function ($query) use ($tglAkses) {
                            $query->whereRaw("coalesce({$tglAkses}, 0) <= now() - interval 7 day");
                        })
                        ->from('desa');
                }, 't')->groupBy(['versi']);
        }, 'x');
    }

    /**
     * Set opensid valid attribute.
     *
     * @param mixed $value
     * @return void
     */
    public function setOpensidValidAttribute(mixed $value): void
    {
        if (version_compare($value, '20.12', '>=')) {
            $this->attributes['opensid_valid'] = true;
        }
    }

    public static function hapusNonaktifTidakTerdaftar(): Expression
    {
        return DB::raw('DELETE FROM desa WHERE GREATEST(COALESCE(tgl_akses_lokal,0), COALESCE(tgl_akses_hosting,0)) < NOW()-INTERVAL 1 MONTH');
    }

    /**
     * Scope bersama untuk semua peta desa: hanya koordinat yang valid.
     *
     * - lat/lng terisi dan berupa bilangan
     * - berada dalam batas wilayah Indonesia (lat -10 s/d 6, lng 95 s/d 142)
     * - bukan desa contoh (berdasarkan kode desa atau pasangan koordinat bawaan)
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeKoordinatValid(Builder $query): Builder
    {
        $contoh = config('tracksid.desa_contoh');

        return $query
            ->whereNotNull('lat')
            ->whereNotNull('lng')
            ->whereRaw("CONCAT('', lat * 1) = lat") // tdk ikut sertakan data bukan bilangan
            ->whereRaw("CONCAT('', lng * 1) = lng") // tdk ikut sertakan data bukan bilangan
            ->whereRaw('lat BETWEEN -10 AND 6')
            ->whereRaw('lng BETWEEN 95 AND 142')
            ->where(function ($query) use ($contoh) {
                $query->whereNull('kode_desa')->orWhere('kode_desa', '!=', $contoh['kode_desa']);
            })
            ->whereNot(function ($query) use ($contoh) {
                $query->where('lat', $contoh['lat'])->where('lng', $contoh['lng']);
            });
    }

    /**
     * Scope a query desa map: desa aktif dalam 60 hari terakhir.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopePeta(Builder $query): Builder
    {
        return $query
            ->koordinatValid()
            ->when(session('provinsi'), function ($query, $provinsi) {
                $query->where('kode_provinsi', $provinsi->kode_prov);
            })
            ->whereRaw('GREATEST(tgl_akses_lokal, tgl_akses_hosting) >= NOW()-INTERVAL 60 DAY') //sejak dua bulan yang lalu
            ->orderBy('kode_desa', 'ASC');
    }

    /**
     * Scope a query desa map tanpa batasan tanggal akses.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopePetaSemua(Builder $query): Builder
    {
        return $query
            ->koordinatValid()
            ->when(session('provinsi'), function ($query, $provinsi) {
                $query->where('kode_provinsi', $provinsi->kode_prov);
            })
            ->orderBy('kode_desa', 'ASC');
    }

    /**
     * Scope a query laporan desa.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeLaporan(Builder $query): Builder
    {
        return $query
            // ->select(['*'])
            ->select(['id', 'nama_desa', 'kode_desa', 'nama_kecamatan', 'nama_kabupaten', 'kode_kecamatan', 'kode_kabupaten', 'nama_provinsi', 'kode_provinsi', 'versi_lokal', 'versi_hosting', 'jml_surat_tte', 'modul_tte', 'jml_penduduk', 'jml_artikel', 'jml_surat_keluar', 'jml_bantuan', 'jml_mandiri', 'jml_pengguna', 'jml_unsur_peta', 'jml_persil', 'jml_dokumen', 'jml_keluarga', 'kontak', 'tema', 'layanan', 'sebutan_desa', 'domain'])
            ->selectRaw("date_format(greatest(coalesce(tgl_akses_lokal, 0), coalesce(tgl_akses_hosting, 0)), '%Y-%m-%d') as tgl_akses")
            ->when(auth()->check() === true, function ($query) {
                $query->selectRaw('url_lokal, url_hosting');
            })
            ->when(session('provinsi'), function ($query, $provinsi) {
                $query->where('kode_provinsi', $provinsi->kode_prov);
            });
    }

    /**
     * Scope a query laporan desa.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeFillter(Builder $query, array $fillters): Builder
    {
        $fillters = array_merge([
            'akses' => null,
            'status' => null,
            'versi_lokal' => null,
            'versi_hosting' => null,
            'tte' => null,
            'tipe_pengguna' => null,
            'layanan' => null,
            'sebutan_desa' => null,
            'tema' => null,
            'kode_desa' => null,
            'domain' => null,
            'jumlah_domain' => null,
            'punya_riwayat' => null,
            'period' => null,
        ], $fillters);

        return $query->select(['*'])
            ->when($fillters['kode_provinsi'] ?? false, function ($query, $kode_provinsi) {
                $query->where($this->getTable().'.kode_provinsi', $kode_provinsi);
            })
            ->when($fillters['kode_kabupaten'] ?? false, function ($query, $kode_kabupaten) {
                $query->where($this->getTable().'.kode_kabupaten', $kode_kabupaten);
            })
            ->when($fillters['kode_kecamatan'] ?? false, function ($query, $kode_kecamatan) {
                $query->where($this->getTable().'.kode_kecamatan', $kode_kecamatan);
            })
            ->when($fillters['status'] == 1, function ($query) {
                $query->hostingOnline();
            })
            ->when($fillters['status'] == 2, function ($query) {
                $query->hostingOffline();
            })
            ->when($fillters['status'] == 3, function ($query) {
                $query->where(function ($query_versi) {
                    $version = lastrelease_opensid();
                    $query_versi->where($this->getTable().'.versi_hosting', 'LIKE', $version.'-premium%')
                        ->orWhere($this->getTable().'.versi_lokal', 'LIKE', $version.'-premium%');
                });
            })
            ->when($fillters['akses'] == 1, function ($query) {
                $query->whereRaw('greatest(coalesce(tgl_akses_lokal, 0), coalesce(tgl_akses_hosting, 0)) < now() - interval 2 month');
            })
            ->when($fillters['akses'] == 2, function ($query) {
                $query->whereRaw('greatest(coalesce(tgl_akses_lokal, 0), coalesce(tgl_akses_hosting, 0)) >= now() - interval 2 month');
            })
            ->when($fillters['akses'] == 3, function ($query) {
                $query->whereRaw("greatest(coalesce(tgl_akses_lokal, '1970-01-01 00:00:00'), coalesce(tgl_akses_hosting, '1970-01-01 00:00:00')) >= now() - interval 4 month and greatest(coalesce(tgl_akses_lokal, '1970-01-01 00:00:00'), coalesce(tgl_akses_hosting, '1970-01-01 00:00:00')) < DATE(now() - interval ".self::HARI_AKTIF_BULANAN." day)");
            })
            ->when($fillters['akses'] == 4, function ($query) {
                $query->whereRaw('greatest(coalesce(tgl_akses_lokal, 0), coalesce(tgl_akses_hosting, 0)) >= now() - interval 7 day');
            })
            ->when($fillters['akses'] == 5, function ($query) {
                $query->whereRaw(self::sqlOffline().' and coalesce(tgl_akses_lokal, 0) >= now() - interval 7 day');
            })
            ->when($fillters['akses'] == 6, function ($query) {
                $query->whereRaw('greatest(coalesce(tgl_akses_lokal, 0), coalesce(tgl_akses_hosting, 0)) >= DATE(now() - interval '.self::HARI_AKTIF_BULANAN.' day)');
            })
            ->when($fillters['akses'] == 7, function ($query) {
                $query->whereRaw('greatest(coalesce(tgl_akses_lokal, 0), coalesce(tgl_akses_hosting, 0)) >= now() - interval 3 month');
            })
            ->when($fillters['akses'] == 8, function ($query) {
                $query->whereRaw('greatest(coalesce(tgl_akses_lokal, 0), coalesce(tgl_akses_hosting, 0)) >= now() - interval 6 month');
            })
            ->when($fillters['akses'] == 9, function ($query) {
                $query->whereRaw('greatest(coalesce(tgl_akses_lokal, 0), coalesce(tgl_akses_hosting, 0)) < now() - interval 6 month');
            })
            // Rentang akses terakhir; rumus identik dengan kolom "aktif" di scopeJumlahDesa
            ->when(self::parsePeriode($fillters['period']), function ($query, $range) {
                $query->whereRaw(
                    "greatest(coalesce(tgl_akses_lokal, '1970-01-01 00:00:00'), coalesce(tgl_akses_hosting, '1970-01-01 00:00:00')) between ? and ?",
                    $range
                );
            })
            ->when($fillters['versi_lokal'], function ($query, $versi) {
                $query->where('versi_lokal', $versi);
            })
            ->when($fillters['versi_hosting'], function ($query, $versi) {
                $query->where('versi_hosting', $versi);
            })
            ->when(in_array($fillters['tte'], ['1', '0']), function ($query) use ($fillters) {
                $query->where('modul_tte', $fillters['tte']);
            })
            ->when($fillters['tipe_pengguna'] === 'premium', function ($query) {
                $query->where(function ($sub) {
                    $sub->where($this->getTable().'.versi_hosting', 'LIKE', '%-premium%')
                        ->orWhere($this->getTable().'.versi_lokal', 'LIKE', '%-premium%');
                });
            })
            ->when($fillters['tipe_pengguna'] === 'umum', function ($query) {
                $query->where(function ($sub) {
                    $sub->where($this->getTable().'.versi_hosting', 'NOT LIKE', '%-premium%')
                        ->orWhereNull($this->getTable().'.versi_hosting');
                })->where(function ($sub) {
                    $sub->where($this->getTable().'.versi_lokal', 'NOT LIKE', '%-premium%')
                        ->orWhereNull($this->getTable().'.versi_lokal');
                });
            })
            ->when($fillters['layanan'], function ($query, $layanan) {
                $query->layanan($layanan);
            })
            ->when($fillters['sebutan_desa'], function ($query, $sebutanDesa) {
                $query->sebutanDesa($sebutanDesa);
            })->when($fillters['tema'], function ($query, $tema) {
                $query->where('tema', $tema);
            })
            ->when($fillters['kode_desa'], function ($query, $kodeDesa) {
                $query->where($this->getTable().'.kode_desa', 'LIKE', '%'.$kodeDesa.'%');
            })
            ->when($fillters['domain'], function ($query, $domain) {
                if (! auth()->check()) {
                    return;
                }
                $query->where(function ($sub) use ($domain) {
                    $sub->where($this->getTable().'.domain', 'LIKE', '%'.$domain.'%')
                        ->orWhereExists(function ($q) use ($domain) {
                            $q->select(DB::raw(1))
                                ->from('domain_histories')
                                ->whereColumn('domain_histories.desa_id', $this->getTable().'.id')
                                ->where('domain_histories.domain_normalized', 'LIKE', '%'.strtolower(trim($domain)).'%');
                        });
                });
            })
            ->when($fillters['jumlah_domain'], function ($query, $jumlah) {
                if (! auth()->check()) {
                    return;
                }
                $query->whereIn($this->getTable().'.id', function ($sub) use ($jumlah) {
                    $sub->select('desa_id')
                        ->from('domain_histories')
                        ->whereNotNull('desa_id')
                        ->groupBy('desa_id')
                        ->havingRaw('COUNT(*) > ?', [(int) $jumlah]);
                });
            })
            ->when($fillters['punya_riwayat'] !== null && $fillters['punya_riwayat'] !== '', function ($query) use ($fillters) {
                if (! auth()->check()) {
                    return;
                }
                if ($fillters['punya_riwayat'] == '1') {
                    $query->whereHas('domainHistories');
                } else {
                    $query->whereDoesntHave('domainHistories');
                }
            });
    }

    public function getFormatCreatedAtAttribute(): ?string
    {
        if ($this->created_at) {
            return $this->created_at->format('d/m/Y');
        }

        return null;
    }

    /**
     * Get all of the mobile for the Desa
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function mobile(): HasMany
    {
        return $this->hasMany(TrackMobile::class, 'kode_desa', 'kode_desa');
    }

    /**
     * Get all of the kelolaDesa for the Desa
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function kelolaDesa(): HasMany
    {
        return $this->hasMany(TrackKeloladesa::class, 'kode_desa', 'kode_desa');
    }

    public function scopeWilayahKhusus(Builder $query): void
    {
        $provinsi = session('provinsi');
        $query->when($provinsi, function ($r) use ($provinsi) {
            $r->where('kode_provinsi', $provinsi);
        });
    }

    public function scopeWhereNotNullLatLng(Builder $query): Builder
    {
        return $query->whereNotNull('lat')->whereNotNull('lng');
    }

    public function scopeOnline(Builder $query): Builder
    {
        return $query->where('versi_hosting', '!=', '');
    }

    public function scopeAktif(Builder $query, $batasTgl, ?string $tglAwal = null): Builder
    {
        if ($tglAwal) {
            $start = Carbon::parse($tglAwal)->startOfDay();
            $end = Carbon::parse($batasTgl)->endOfDay();

            return $query->whereRaw("
                greatest(
                    coalesce(tgl_akses_lokal, '1970-01-01 00:00:00'),
                    coalesce(tgl_akses_hosting, '1970-01-01 00:00:00')
                ) between ? and ?
            ", [$start, $end]);
        }

        $maksimalTanggal = Carbon::parse($batasTgl)->subDays(7)->startOfDay();

        return $query->whereRaw("
            greatest(
                coalesce(tgl_akses_lokal, '1970-01-01 00:00:00'),
                coalesce(tgl_akses_hosting, '1970-01-01 00:00:00')
            ) >= ?
        ", [$maksimalTanggal]);
    }

    public function scopeAktifOnline(Builder $query, $batasTgl): Builder
    {
        return $query->online()->aktif($batasTgl);
    }

    public function scopeLatestPremiumVersion(Builder $query): string
    {
        $versi = $query->where('versi_hosting', 'like', '%-premium')
            ->orderByRaw(
                "CAST(SUBSTRING_INDEX(versi_hosting, '-', 1) AS UNSIGNED) DESC,
                        CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(versi_hosting, '-', -1), '.', 1) AS UNSIGNED) DESC,
                        CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(versi_hosting, '.', -2), '.', 1) AS UNSIGNED) DESC"
            )->first();

        $versi = $versi ? 'v'.$versi->versi_hosting : 'Belum ada data';

        return $versi;
    }

    public function scopeLatestUmumVersion(Builder $query): string
    {
        $versi = $query->where('versi_hosting', 'not like', '%-premium')
            ->orderByRaw(
                "CAST(SUBSTRING_INDEX(versi_hosting, '-', 1) AS UNSIGNED) DESC,
                        CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(versi_hosting, '-', -1), '.', 1) AS UNSIGNED) DESC,
                        CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(versi_hosting, '.', -2), '.', 1) AS UNSIGNED) DESC"
            )->first();

        $versi = $versi ? 'v'.$versi->versi_hosting : 'Belum ada data';

        return $versi;
    }

    public function scopeLatestVersion(Builder $query): Builder
    {
        return $query->orderByRaw('CAST(SUBSTRING_INDEX(versi_hosting, "-", 1) AS DECIMAL) DESC')
            ->orderBy('versi_hosting', 'DESC');
    }

    public function scopeAnjungan(Builder $query): Builder
    {
        return $query->where('anjungan', true);
    }

    public function isPemdaHosting(): bool
    {
        return Str::endsWith($this->url_hosting, '.go.id');
    }

    public function isNew(): bool
    {
        return $this->created_at->format('Y-m-d') == date('Y-m-d');
    }

    public function scopeTemaPalanta(Builder $query): int
    {
        return $query->where('tema', 'Palanta')->count();
    }

    public function scopeTemaNatra(Builder $query): int
    {
        return $query->where('tema', 'Natra')->count();
    }

    public function scopeTemaEsensi(Builder $query): int
    {
        return $query->where('tema', 'Esensi')->count();
    }

    public function scopeTema(Builder $query): int
    {
        return $query->whereIn('tema', self::TEMA_BAWAAN)->count();
    }

    public function scopeHostingOnline(Builder $query): Builder
    {
        return self::whereHostingOnline($query, $this->getTable());
    }

    public function scopeHostingOffline(Builder $query): Builder
    {
        return self::whereHostingOffline($query, $this->getTable());
    }

    /**
     * Definisi tunggal status server desa (issue #748).
     * Online: versi hosting terisi. Offline: versi lokal terisi dan belum ada versi hosting.
     * Semua laporan memakai dua fungsi ini agar angkanya konsisten.
     *
     * @param  string  $prefix  Prefix kolom, misalnya 'desa.' atau '' (kosong)
     */
    public static function sqlOnline(string $prefix = ''): string
    {
        return "({$prefix}versi_hosting IS NOT NULL AND {$prefix}versi_hosting <> '')";
    }

    /**
     * @param  string  $prefix  Prefix kolom, misalnya 'desa.' atau '' (kosong)
     */
    public static function sqlOffline(string $prefix = ''): string
    {
        return "({$prefix}versi_lokal IS NOT NULL AND {$prefix}versi_lokal <> '' AND ({$prefix}versi_hosting IS NULL OR {$prefix}versi_hosting = ''))";
    }

    /**
     * @param  \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder
     */
    private static function whereHostingOnline(QueryBuilder|Builder $query, string $table): QueryBuilder|Builder
    {
        return $query->whereRaw(self::sqlOnline($table.'.'));
    }

    /**
     * @param  \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder
     */
    private static function whereHostingOffline(QueryBuilder|Builder $query, string $table): QueryBuilder|Builder
    {
        return $query->whereRaw(self::sqlOffline($table.'.'));
    }

    /**
     * Scope a query by layanan.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @param  string|null  $layanan
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeLayanan(Builder $query, ?string $layanan = null): Builder
    {
        if ($layanan === null) {
            return $query;
        }

        return $query->where($this->getTable().'.layanan', $layanan);
    }

    /**
     * Scope a query by sebutan desa.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @param  string|null  $sebutanDesa
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeSebutanDesa(Builder $query, ?string $sebutanDesa = null): Builder
    {
        if ($sebutanDesa === null) {
            return $query;
        }

        return $query->where($this->getTable().'.sebutan_desa', $sebutanDesa);
    }

    /**
     * Scope a query kecamatan OpenSID.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeKecamatanOpenSID(Builder $query, array $fillters = []): Builder
    {
        $subQuery = Desa::fillter($fillters)->toBoundSql();

        return $query
            ->selectRaw('sub.kode_kecamatan')
            ->selectRaw('sub.nama_kecamatan')
            ->selectRaw('sub.kode_kabupaten')
            ->selectRaw('sub.nama_kabupaten')
            ->selectRaw('sub.kode_provinsi')
            ->selectRaw('sub.nama_provinsi')
            ->selectRaw("count(case when ".self::sqlOffline()." then 1 else null end) as 'offline'")
            ->selectRaw("count(case when ".self::sqlOnline()." then 1 else null end) as 'online'")
            ->selectRaw("count(*) as 'total_desa'")
            ->fromRaw("({$subQuery}) as sub")
            ->groupBy(['sub.kode_kecamatan', 'sub.nama_kecamatan', 'sub.kode_kabupaten', 'sub.nama_kabupaten', 'sub.kode_provinsi', 'sub.nama_provinsi'])
            ->orderBy('sub.nama_kecamatan');
    }

    public function scopeTemaPro(Builder $query): int
    {
        return $query->where(function ($q) {
            foreach (self::TEMA_PRO as $tema) {
                $q->orWhere('tema', 'like', "%{$tema}%");
            }
        })->whereNotNull('tema')->count();
    }

    public function scopeTemaProList(Builder $query): Collection
    {
        // Get data for themes that exist in database
        $existingThemes = $query->where(function ($q) {
            foreach (self::TEMA_PRO as $tema) {
                $q->orWhere('tema', 'like', "%{$tema}%");
            }
        })
            ->selectRaw('
        CASE 
            '.collect(self::TEMA_PRO)->map(function ($tema) {
                return "WHEN tema LIKE \"%{$tema}%\" THEN \"{$tema}\"";
            })->implode(' ').'
            ELSE tema
        END AS tema_nama,
        COUNT(*) as total
    ')
            ->groupBy('tema_nama')
            ->pluck('total', 'tema_nama')
            ->toArray();

        // Ensure all TEMA_PRO themes are included with 0 count if not found
        $allThemes = collect(self::TEMA_PRO)->map(function ($tema) use ($existingThemes) {
            return (object) [
                'tema_nama' => $tema,
                'total' => $existingThemes[$tema] ?? 0,
            ];
        })->sortByDesc('total')->values();

        return $allThemes;
    }
}
