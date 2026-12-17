<?php

namespace App\Http\Controllers;

use App\Exports\DesaAktifExport;
use App\Models\Desa;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Yajra\DataTables\Facades\DataTables;

class LaporanDesaAktifController extends Controller
{
    public function index(Request $request)
    {
        $fillters = [
            'kode_provinsi' => $request->kode_provinsi,
            'kode_kabupaten' => $request->kode_kabupaten,
            'kode_kecamatan' => $request->kode_kecamatan,
            'status' => $request->status,
            'akses' => $request->akses,
            'versi_lokal' => $request->versi_lokal,
            'versi_hosting' => $request->versi_hosting,
            'tte' => $request->tte,
        ];

        if ($request->excel) {
            // Export memakai filter, kata kunci Cari, dan urutan tabel, tanpa paginasi (semua baris).
            $dataTable = DataTables::of($this->queryDesaAktif($fillters));
            $dataTable->filtering();
            $dataTable->ordering();

            return Excel::download(new DesaAktifExport($dataTable->results()), 'Desa-Aktif-OpenSID.xlsx');
        }

        if ($request->ajax()) {
            return DataTables::of($this->queryDesaAktif($fillters))
                ->addIndexColumn()
                ->make(true);
        }

        return view('laporan.desa_aktif', compact('fillters'));
    }

    private function queryDesaAktif(array $fillters)
    {
        // Batas awal 30 hari kalender, sama dengan definisi Desa::scopeAktifBulanan().
        $_30HariLalu = Carbon::now()->subDays(Desa::HARI_AKTIF_BULANAN)->startOfDay();

        $query = Desa::query()
            ->select([
                'desa.id',
                'desa.nama_desa',
                'desa.jml_surat_tte',
                'desa.jml_mandiri',
                'desa.jml_artikel',
                'desa.jml_dokumen',
                'desa.kode_provinsi',
                'desa.kode_kabupaten',
                'desa.kode_kecamatan',
                'desa.versi_lokal',
                'desa.versi_hosting',
                'desa.tgl_akses_lokal',
                'desa.tgl_akses_hosting',
                'desa.modul_tte',
                'desa.updated_at',
            ])
            ->selectRaw(
                '(SELECT COUNT(*) FROM akses WHERE akses.desa_id = desa.id AND akses.created_at >= ?) as akses_count',
                [$_30HariLalu]
            )
            ->selectRaw(
                "date_format(greatest(coalesce(desa.tgl_akses_lokal, 0), coalesce(desa.tgl_akses_hosting, 0)), '%Y-%m-%d') as tgl_akses"
            )
            // Definisi & cakupan sama dengan kartu "Desa Aktif" di dashboard admin (Desa::scopeJumlahDesa).
            ->aktifBulanan()
            ->desaValid()
            ->when(session('provinsi'), function ($q, $provinsi) {
                $q->where('desa.kode_provinsi', $provinsi->kode_prov);
            });

        $this->applyFilters($query, $fillters);

        return $query;
    }

    /**
     * Apply filters directly without calling scopeFillter (which overrides SELECT with *).
     */
    private function applyFilters($query, array $fillters): void
    {
        $fillters = array_merge([
            'kode_provinsi' => null,
            'kode_kabupaten' => null,
            'kode_kecamatan' => null,
            'akses' => null,
            'status' => null,
            'versi_lokal' => null,
            'versi_hosting' => null,
            'tte' => null,
        ], $fillters);

        $query
            ->when($fillters['kode_provinsi'] ?? false, function ($q, $kode_provinsi) {
                $q->where('desa.kode_provinsi', $kode_provinsi);
            })
            ->when($fillters['kode_kabupaten'] ?? false, function ($q, $kode_kabupaten) {
                $q->where('desa.kode_kabupaten', $kode_kabupaten);
            })
            ->when($fillters['kode_kecamatan'] ?? false, function ($q, $kode_kecamatan) {
                $q->where('desa.kode_kecamatan', $kode_kecamatan);
            })
            ->when($fillters['status'] == 1, function ($q) {
                $q->whereRaw(Desa::sqlOnline('desa.'));
            })
            ->when($fillters['status'] == 2, function ($q) {
                $q->whereRaw(Desa::sqlOffline('desa.'));
            })
            ->when($fillters['status'] == 3, function ($q) {
                $q->where(function ($sub) {
                    $version = lastrelease_opensid();
                    $sub->where('desa.versi_hosting', 'LIKE', $version.'-premium%')
                        ->orWhere('desa.versi_lokal', 'LIKE', $version.'-premium%');
                });
            })
            ->when($fillters['akses'] == 1, function ($q) {
                $q->whereRaw('greatest(coalesce(desa.tgl_akses_lokal, 0), coalesce(desa.tgl_akses_hosting, 0)) < now() - interval 2 month');
            })
            ->when($fillters['akses'] == 2, function ($q) {
                $q->whereRaw('greatest(coalesce(desa.tgl_akses_lokal, 0), coalesce(desa.tgl_akses_hosting, 0)) >= now() - interval 2 month');
            })
            ->when($fillters['akses'] == 3, function ($q) {
                $q->whereRaw('greatest(coalesce(desa.tgl_akses_lokal, 0), coalesce(desa.tgl_akses_hosting, 0)) < now() - interval 4 month');
            })
            ->when($fillters['akses'] == 4, function ($q) {
                $q->whereRaw('greatest(coalesce(desa.tgl_akses_lokal, 0), coalesce(desa.tgl_akses_hosting, 0)) >= now() - interval '.Desa::HARI_AKTIF_MINGGUAN.' day');
            })
            ->when($fillters['akses'] == 5, function ($q) {
                $q->whereRaw(Desa::sqlOffline('desa.').' and coalesce(desa.tgl_akses_lokal, 0) >= now() - interval 7 day');
            })
            ->when($fillters['akses'] == 6, function ($q) {
                $q->whereRaw('greatest(coalesce(desa.tgl_akses_lokal, 0), coalesce(desa.tgl_akses_hosting, 0)) >= DATE(now() - interval '.Desa::HARI_AKTIF_BULANAN.' day)');
            })
            ->when($fillters['akses'] == 7, function ($q) {
                $q->whereRaw('greatest(coalesce(desa.tgl_akses_lokal, 0), coalesce(desa.tgl_akses_hosting, 0)) >= now() - interval 3 month');
            })
            ->when($fillters['akses'] == 8, function ($q) {
                $q->whereRaw('greatest(coalesce(desa.tgl_akses_lokal, 0), coalesce(desa.tgl_akses_hosting, 0)) >= now() - interval 6 month');
            })
            ->when($fillters['akses'] == 9, function ($q) {
                $q->whereRaw('greatest(coalesce(desa.tgl_akses_lokal, 0), coalesce(desa.tgl_akses_hosting, 0)) < now() - interval 6 month');
            })
            ->when($fillters['versi_lokal'], function ($q, $versi) {
                $q->where('desa.versi_lokal', $versi);
            })
            ->when($fillters['versi_hosting'], function ($q, $versi) {
                $q->where('desa.versi_hosting', $versi);
            })
            ->when(in_array($fillters['tte'], ['1', '0']), function ($q) use ($fillters) {
                $q->where('desa.modul_tte', $fillters['tte']);
            });
    }
}
