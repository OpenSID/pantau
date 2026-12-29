<?php

namespace App\Http\Controllers\Admin\Pengaturan;

use App\Http\Controllers\Controller;
use App\Http\Requests\PengaturanAplikasiRequest;
use App\Models\PengaturanAplikasi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class PengaturanAplikasiController extends Controller
{
    public function index(Request $request)
    {
        $pengaturan = PengaturanAplikasi::where(['kategori' => 'setting'])->get();
        $kategori = ['setting', 'wilayah_khusus'];

        return view('admin.pengaturan.pengaturan_aplikasi.index', compact('pengaturan', 'kategori'));
    }

    public function store(PengaturanAplikasiRequest $request)
    {
        try {
            if (! ($request->query('wilayah_khusus') ?? $request->post('wilayah_khusus'))) {
                $request->merge(['wilayah_khusus' => '[]']);
            }
            if (! ($request->query('abaikan_domain_opendk') ?? $request->post('abaikan_domain_opendk'))) {
                $request->merge(['abaikan_domain_opendk' => null]);
            }
            if (! ($request->query('abaikan_domain_opensid') ?? $request->post('abaikan_domain_opensid'))) {
                $request->merge(['abaikan_domain_opensid' => null]);
            }
            foreach ($request->all() as $key => $value) {
                if (is_array($value)) {
                    switch ($key) {
                        case 'id_telegram':
                        case 'abaikan_domain_opendk':
                        case 'abaikan_domain_opensid':
                        case 'abaikan_domain_openkab':
                            $value = $value ? implode('|', $value) : null;
                            break;
                        default:
                            $value = collect($value)->map(function ($item) {
                                return json_decode($item);
                            })->toJson();
                    }
                }
                PengaturanAplikasi::where(['key' => $key])->update(['value' => $value]);

                switch($key) {
                    case 'abaikan_domain_opendk':
                        Cache::forever('abaikan_domain_opendk', $value);
                        break;
                    case 'abaikan_domain_opensid':
                        Cache::forever('abaikan_domain_opensid', $value);
                        break;
                    case 'abaikan_domain_openkab':
                        Cache::forever('abaikan_domain_openkab', $value);
                        break;
                }
            }
            $wilayahKhusus = [];
            $tmp = PengaturanAplikasi::where(['key' => 'wilayah_khusus', 'kategori' => 'setting'])->select(['value'])->first();
            if (! empty($tmp->value)) {
                foreach (json_decode($tmp->value) as $key => $val) {
                    $wilayahKhusus[$val->key] = $val->value;
                }
            }

            Cache::forever('pantau_wilayah_khusus', $wilayahKhusus);
            Cache::forever('token_bot_telegram', ($request->query('token_bot_telegram') ?? $request->post('token_bot_telegram')));
            Cache::forever('id_telegram', ($request->query('id_telegram') ?? $request->post('id_telegram')));
        } catch (\Throwable $th) {
            return back()->with('error', 'Data gagal diubah');
        }

        return redirect('pengaturan/aplikasi')->with('success', 'Data berhasil diubah');
    }
}
