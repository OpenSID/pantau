<?php

namespace App\Http\Controllers\Admin\Wilayah;

use App\Exports\WilayahDesaExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\RegionRequest;
use App\Http\Requests\RegionUpdateRequest;
use App\Imports\RegionImport;
use App\Imports\RegionKodeCek;
use App\Models\Region;
use App\Services\RiwayatDesaService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Yajra\DataTables\DataTables;

class DesaController extends Controller
{
    public function index(Request $request)
    {
        if ($request->excel) {
            $paramDatatable = json_decode(($request->query('params') ?? $request->post('params')), 1);
            $request->merge($paramDatatable);
        }

        if ($request->ajax() || $request->excel) {
            $query = DataTables::of(
                Region::desa()
                    ->aksesWilayahUser()
                    ->when($request->kode_provinsi, function ($q) use ($request) {
                        $q->where('prov.region_code', $request->kode_provinsi);
                    })
                    ->when($request->kode_kabupaten, function ($q) use ($request) {
                        $q->where('kab.region_code', $request->kode_kabupaten);
                    })
                    ->when($request->kode_kecamatan, function ($q) use ($request) {
                        $q->where('kec.region_code', $request->kode_kecamatan);
                    })
            );
            if ($request->excel) {
                $query->filtering();

                return Excel::download(new WilayahDesaExport($query->results()), 'Wilayah-Desa.xlsx');
            }

            return $query->addIndexColumn()
                ->addColumn('action', function ($data) {
                    $riwayat = '<a href="'.url('desa/'.$data->id.'/riwayat').'" class="btn btn-sm btn-info" title="Riwayat"><i class="fas fa-history"></i></a>';
                    $edit = '<a href="'.url('desa/'.$data->id.'/edit').'" class="btn btn-sm btn-warning btn-sm"><i class="fas fa-pencil-alt"></i></a>';
                    $delete = '<button data-href="'.url('desa/'.$data->id).'" class="btn btn-sm btn-danger" data-toggle="modal" data-target="#confirm-delete"><i class="fas fa-trash"></i></button>';

                    return '<div class="btn btn-group">'.$riwayat.$edit.$delete.'</div>';
                })
                // ->editColumn('nama_desa', function ($data) {
                //     if ($data->nama_desa_baru) {
                //         return $data->nama_desa_baru . '<br><code title="Permendagri No. 77 Tahun 2019">' .$data->nama_desa . '</code>';
                //     }

                //     return $data->nama_desa;
                // })
                ->rawColumns(['action'])
                ->make(true);
        }

        $fillters = ['kode_provinsi' => null, 'kode_kabupaten' => null, 'kode_kecamatan' => null];

        return view('admin.wilayah.desa.index', compact('fillters'));
    }

    public function create()
    {
        return view('admin.wilayah.desa.create');
    }

    public function store(RegionRequest $request, RiwayatDesaService $riwayat)
    {
        $input = $request->validated();

        $riwayat->simpan(
            aksi: fn () => Region::create(Arr::only($input, ['region_code', 'region_name', 'parent_code', 'keterangan'])),
            buatRiwayat: fn (Region $region) => array_merge([
                'aksi' => 'tambah',
                'nama_lama' => null,
                'nama_baru' => $region->region_name,
                'kode_desa_lama' => null,
                'kode_desa_baru' => $region->region_code,
            ], $this->metadataRiwayat($input)),
            berkas: $request->file('lampiran'),
        );

        return redirect('desa')->with('success', 'Data berhasil disimpan');
    }

    public function edit($id)
    {
        if (! Region::desaTerizinkan($id)) {
            abort(403);
        }

        return view('admin.wilayah.desa.edit', [
            'desa' => Region::desa()->findOrFail($id),
        ]);
    }

    public function update(RegionUpdateRequest $request, RiwayatDesaService $riwayat, $id)
    {
        $input = $request->validated();
        $desa = Region::findOrFail($id);

        $namaLama = trim((string) ($desa->new_region_name ?? $desa->region_name));
        $kodeLama = $desa->region_code;
        $namaBaru = trim((string) $input['region_name']);
        $namaBerubah = $namaBaru !== '' && $namaBaru !== $namaLama;

        $riwayat->simpan(
            aksi: function () use ($desa, $input, $namaBaru, $namaBerubah) {
                $data = Arr::only($input, ['region_code', 'parent_code', 'keterangan']);

                if ($namaBerubah) {
                    $data['new_region_name'] = $namaBaru;
                }

                $desa->update($data);

                return $desa;
            },
            buatRiwayat: fn (Region $region) => $namaBerubah ? array_merge([
                'aksi' => 'ubah',
                'nama_lama' => $namaLama,
                'nama_baru' => $namaBaru,
                'kode_desa_lama' => $kodeLama,
                'kode_desa_baru' => $region->region_code,
            ], $this->metadataRiwayat($input)) : null,
            berkas: $namaBerubah ? $request->file('lampiran') : null,
        );

        return redirect('desa')->with('success', 'Data berhasil diubah');
    }

    public function import()
    {
        return view('admin.wilayah.desa.import');
    }

    public function prosesImport(Request $request, RiwayatDesaService $riwayat)
    {
        $request->validate([
            'lampiran' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $path = $request->file('file')->store('temp');
        $lampiranTersimpan = null;

        try {
            $baris = $this->bacaBarisImport($path);

            // Admin Wilayah hanya boleh mengimpor baris di wilayahnya; satu baris di luar wilayah menolak seluruh berkas
            if (! collect($baris)->every(fn ($row) => Region::kodeTerizinkan($row['kode']))) {
                return back()->with('error', 'Impor ditolak: berkas berisi kode wilayah di luar wilayah akses Anda.');
            }

            // Kondisi desa sebelum impor (nama lama, desa yang sudah ada) dibaca dulu, karena impor menimpanya
            $analisis = $this->analisisImport($baris);
            $adaRiwayat = ! empty($analisis['tambah']) || ! empty($analisis['perubahan']);

            // Lampiran wajib jika impor mengubah nama atau menambah desa baru; selain itu opsional
            if ($adaRiwayat && ! $request->hasFile('lampiran')) {
                return back()->with('error', 'Lampiran wajib diisi karena impor berisi perubahan nama atau desa baru.');
            }

            // Satu berkas untuk seluruh riwayat dari impor ini. Tidak disimpan jika tidak ada riwayat.
            if ($adaRiwayat && $request->hasFile('lampiran')) {
                $lampiranTersimpan = $riwayat->simpanBerkas($request->file('lampiran'));
            }

            try {
                DB::transaction(function () use ($path, $analisis, $riwayat, $lampiranTersimpan) {
                    Excel::import(new RegionImport, $path);

                    foreach ($analisis['tambah'] as $kode => $nama) {
                        $riwayat->simpan(
                            aksi: fn () => Region::where('region_code', $kode)->firstOrFail(),
                            buatRiwayat: fn () => [
                                'aksi' => 'tambah',
                                'nama_lama' => null,
                                'nama_baru' => $nama,
                                'kode_desa_lama' => null,
                                'kode_desa_baru' => $kode,
                            ],
                            berkasSudahTersimpan: $lampiranTersimpan,
                        );
                    }

                    foreach ($analisis['perubahan'] as $kode => $nama) {
                        $riwayat->simpan(
                            // Setelah impor nama_desa sudah berisi nama baru; kosongkan nama_desa_baru agar nama efektif sama
                            aksi: fn () => tap(Region::withTrashed()->findOrFail($nama['id']), fn (Region $region) => $region->update(['new_region_name' => null])),
                            buatRiwayat: fn () => [
                                'aksi' => 'ubah',
                                'nama_lama' => $nama['nama_lama'],
                                'nama_baru' => $nama['nama_baru'],
                                'kode_desa_lama' => $kode,
                                'kode_desa_baru' => $kode,
                            ],
                            berkasSudahTersimpan: $lampiranTersimpan,
                        );
                    }
                });
            } catch (\Throwable $e) {
                // Transaksi gagal: lampiran yang sudah ditulis tidak boleh tertinggal tanpa riwayat
                if ($lampiranTersimpan) {
                    Storage::disk('local')->delete($lampiranTersimpan['berkas_path']);
                }

                throw $e;
            }
        } catch (\Exception $e) {
            report($e);

            return back()->with('error', 'Data gagal diimport');
        } finally {
            // Berkas sementara selalu dihapus, baik impor berhasil, ditolak, maupun gagal
            Storage::delete($path);
        }

        return redirect('desa')->with('success', 'Data berhasil diimport');
    }

    public function contohImport()
    {
        $file = public_path('/assets/import/data_wilayah_2022.csv');

        return response()->download($file);
    }

    public function destroy($id)
    {
        if (! Region::desaTerizinkan($id)) {
            abort(403);
        }

        if (Region::destroy($id)) {
            return redirect('desa')->with('success', 'Data berhasil dihapus');
        }

        return redirect('desa')->with('error', 'Data gagal dihapus');
    }

    /**
     * Baca baris berkas impor (kode dan nama). Baris yang kosong seluruhnya dilewati.
     *
     * @return array<int, array{kode: string, nama: string}>
     */
    protected function bacaBarisImport(string $path): array
    {
        $baris = [];

        foreach (Excel::toArray(new RegionKodeCek, $path) as $sheet) {
            foreach ($sheet as $row) {
                if (collect($row)->every(fn ($nilai) => trim((string) $nilai) === '')) {
                    continue;
                }

                $baris[] = [
                    'kode' => trim((string) ($row['kode'] ?? '')),
                    'nama' => trim((string) ($row['nama'] ?? '')),
                ];
            }
        }

        return $baris;
    }

    /**
     * Tentukan desa yang akan ditambahkan dan desa yang namanya akan berubah oleh impor.
     * Hanya kode tingkat desa yang dicatat; provinsi, kabupaten, dan kecamatan tidak.
     *
     * @return array{tambah: array<string, string>, perubahan: array<string, array{id: int, nama_lama: string, nama_baru: string}>}
     */
    protected function analisisImport(array $baris): array
    {
        $namaBaruPerKode = collect($baris)
            ->filter(fn ($row) => $row['kode'] !== '' && $row['nama'] !== '' && Region::isKodeDesa($row['kode']))
            ->keyBy('kode')
            ->map(fn ($row) => $row['nama']);

        $tambah = $namaBaruPerKode->all();
        $perubahan = [];

        // withTrashed: desa yang pernah dihapus tetap dianggap sudah ada (bukan penambahan baru)
        foreach ($namaBaruPerKode->keys()->chunk(500) as $kodes) {
            Region::withTrashed()->whereIn('region_code', $kodes->all())->get()->each(function (Region $region) use ($namaBaruPerKode, &$tambah, &$perubahan) {
                unset($tambah[$region->region_code]);

                $namaLama = trim((string) ($region->new_region_name ?? $region->region_name));
                $namaBaru = $namaBaruPerKode[$region->region_code];

                if ($namaBaru !== $namaLama) {
                    $perubahan[$region->region_code] = ['id' => $region->id, 'nama_lama' => $namaLama, 'nama_baru' => $namaBaru];
                }
            });
        }

        return ['tambah' => $tambah, 'perubahan' => $perubahan];
    }

    /**
     * Metadata peraturan yang ikut dicatat di riwayat.
     */
    protected function metadataRiwayat(array $input): array
    {
        return [
            'jenis_peraturan' => $input['jenis_peraturan'] ?? null,
            'nomor_peraturan' => $input['nomor_peraturan'] ?? null,
            'tanggal_peraturan' => $input['tanggal_peraturan'] ?? null,
            'keterangan_peraturan' => $input['keterangan_peraturan'] ?? null,
        ];
    }
}
