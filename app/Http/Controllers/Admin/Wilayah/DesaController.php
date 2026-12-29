<?php

namespace App\Http\Controllers\Admin\Wilayah;

use App\Exports\WilayahDesaExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\RegionRequest;
use App\Imports\RegionImport;
use App\Models\Region;
use Illuminate\Http\Request;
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
                    $edit = '<a href="'.url('desa/'.$data->id.'/edit').'" class="btn btn-sm btn-warning btn-sm"><i class="fas fa-pencil-alt"></i></a>';
                    $delete = '<button data-href="'.url('desa/'.$data->id).'" class="btn btn-sm btn-danger" data-toggle="modal" data-target="#confirm-delete"><i class="fas fa-trash"></i></button>';

                    return '<div class="btn btn-group">'.$edit.$delete.'</div>';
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

    public function store(RegionRequest $request)
    {
        $input = $request->all();

        if (Region::create($input)) {
            return redirect('desa')->with('success', 'Data berhasil disimpan');
        }

        return back()->with('error', 'Data gagal disimpan');
    }

    public function edit($id)
    {
        return view('admin.wilayah.desa.edit', [
            'desa' => Region::desa()->findOrFail($id),
        ]);
    }

    public function update(RegionRequest $request, $id)
    {
        $input = $request->all();
        $desa = Region::desa()->find($id);

        if ($desa->nama_desa_baru) {
            $input['new_region_name'] = $input['region_name'];
        } else {
            if ($desa->nama_desa != $input['region_name']) {
                $input['new_region_name'] = $input['region_name'];
            }
        }
        unset($input['region_name']);

        if ($desa->update($input)) {
            return redirect('desa')->with('success', 'Data berhasil diubah');
        }

        return back()->with('error', 'Data gagal diubah');
    }

    public function import()
    {
        return view('admin.wilayah.desa.import');
    }

    public function prosesImport(Request $request)
    {
        try {
            Excel::import(new RegionImport, $request->file('file')->store('temp'));
        } catch (\Exception $e) {
            report($e);

            return back()->with('error', 'Data gagal diimport');
        }

        // Hapus folder temp ketika sudah selesai
        Storage::deleteDirectory('temp');

        return redirect('desa')->with('success', 'Data berhasil diimport');
    }

    public function contohImport()
    {
        $file = public_path('/assets/import/data_wilayah_2022.csv');

        return response()->download($file);
    }

    public function destroy($id)
    {
        if (Region::destroy($id)) {
            return redirect('desa')->with('success', 'Data berhasil dihapus');
        }

        return redirect('desa')->with('error', 'Data gagal dihapus');
    }
}
