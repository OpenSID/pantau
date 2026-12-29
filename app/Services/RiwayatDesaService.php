<?php

namespace App\Services;

use App\Models\Region;
use App\Models\RiwayatDesa;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class RiwayatDesaService
{
    /**
     * Simpan berkas lampiran ke disk privat dengan nama acak.
     *
     * @return array{berkas_path: string, berkas_nama_asli: string, berkas_mime: string, berkas_ukuran: int}
     */
    public function simpanBerkas(UploadedFile $berkas): array
    {
        $path = Storage::disk('local')->putFile('riwayat-desa/'.now()->format('Y'), $berkas);

        return [
            'berkas_path' => $path,
            'berkas_nama_asli' => $berkas->getClientOriginalName(),
            'berkas_mime' => $berkas->getMimeType(),
            'berkas_ukuran' => $berkas->getSize(),
        ];
    }

    /**
     * Jalankan aksi perubahan wilayah dan catat riwayatnya dalam satu transaksi.
     *
     * - $aksi        : menyimpan perubahan dan mengembalikan Region yang sudah tersimpan.
     * - $buatRiwayat : menerima Region setelah aksi; mengembalikan data riwayat, atau null
     *                  jika perubahan ini tidak perlu dicatat (berkas tidak disimpan).
     * - $berkas      : lampiran opsional. Disimpan hanya bila riwayat dicatat.
     *
     * Jika apa pun gagal setelah berkas tertulis, berkas dihapus dan exception diteruskan.
     */
    public function simpan(callable $aksi, callable $buatRiwayat, ?UploadedFile $berkas = null, ?array $berkasSudahTersimpan = null): Region
    {
        $berkasTersimpan = null;

        try {
            return DB::transaction(function () use ($aksi, $buatRiwayat, $berkas, $berkasSudahTersimpan, &$berkasTersimpan) {
                $region = $aksi();
                $data = $buatRiwayat($region);

                if ($data === null) {
                    return $region;
                }

                // Berkas yang sudah disimpan pemanggil (mis. satu lampiran untuk seluruh impor) dipakai apa adanya;
                // pemanggil yang bertanggung jawab menghapusnya jika gagal.
                $lampiran = $berkasSudahTersimpan ?? [];
                if ($berkas) {
                    $lampiran = $this->simpanBerkas($berkas);
                    $berkasTersimpan = $lampiran['berkas_path'];
                }

                RiwayatDesa::create(array_merge($data, $lampiran, [
                    'region_id' => $region->id,
                    'kode_desa' => $region->region_code,
                    'created_by' => Auth::id(),
                ]));

                return $region;
            });
        } catch (Throwable $e) {
            if ($berkasTersimpan) {
                Storage::disk('local')->delete($berkasTersimpan);
            }

            throw $e;
        }
    }
}
