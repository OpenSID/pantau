<?php

namespace App\Http\Controllers\Admin\Wilayah;

use App\Http\Controllers\Controller;
use App\Models\Region;
use App\Models\RiwayatDesa;
use Illuminate\Support\Facades\Storage;

class RiwayatDesaController extends Controller
{
    public function index($id)
    {
        if (! Region::desaTerizinkan($id)) {
            abort(403);
        }

        $desa = Region::desa()->findOrFail($id);
        $riwayat = RiwayatDesa::with('creator:id,name')
            ->where('region_id', $id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return view('admin.wilayah.desa.riwayat', compact('desa', 'riwayat'));
    }

    public function download($id, RiwayatDesa $riwayat)
    {
        if (! Region::desaTerizinkan($id)) {
            abort(403);
        }

        // Berkas hanya boleh diunduh lewat desa yang memang memilikinya
        if ((int) $riwayat->region_id !== (int) $id || ! $riwayat->berkas_path) {
            abort(404);
        }

        if (! Storage::disk('local')->exists($riwayat->berkas_path)) {
            abort(404);
        }

        return Storage::disk('local')->download($riwayat->berkas_path, $riwayat->berkas_nama_asli);
    }
}
