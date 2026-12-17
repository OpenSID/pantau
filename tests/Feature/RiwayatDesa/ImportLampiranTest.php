<?php

namespace Tests\Feature\RiwayatDesa;

use App\Models\Region;
use App\Models\RiwayatDesa;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Lampiran pada impor: opsional, dan wajib jika impor berisi perubahan nama atau desa baru.
 */
class ImportLampiranTest extends TestCase
{
    use DatabaseTransactions;
    use WilayahFixture;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->buatWilayah();
    }

    protected function impor(string $isi, array $lampiran = [], ?\App\Models\User $user = null)
    {
        $berkas = UploadedFile::fake()->createWithContent('wilayah.csv', "kode,nama\n".$isi);

        return $this->actingAs($user ?? $this->adminPusat())
            ->post(route('desa.proses-import'), array_merge(['file' => $berkas], $lampiran));
    }

    public function test_perubahan_nama_tanpa_lampiran_ditolak(): void
    {
        $this->impor("99.01.01.2001,Desa Diganti\n")->assertSessionHas('error');

        $this->assertSame('Desa Lama', Region::where('region_code', '99.01.01.2001')->value('region_name'));
        $this->assertSame(0, RiwayatDesa::count());
    }

    public function test_desa_baru_tanpa_lampiran_ditolak(): void
    {
        $this->impor("99.01.01.2040,Desa Baru\n")->assertSessionHas('error');

        $this->assertNull(Region::where('region_code', '99.01.01.2040')->first());
    }

    public function test_perubahan_dan_desa_baru_tanpa_lampiran_ditolak_seluruhnya(): void
    {
        $this->impor("99.01.01.2001,Desa Diganti\n99.01.01.2041,Desa Baru\n")->assertSessionHas('error');

        $this->assertNull(Region::where('region_code', '99.01.01.2041')->first());
        $this->assertSame('Desa Lama', Region::where('region_code', '99.01.01.2001')->value('region_name'));
    }

    public function test_impor_tanpa_perubahan_tidak_memerlukan_lampiran(): void
    {
        $this->impor("99.01.01.2001,Desa Lama\n")->assertSessionHas('success');

        $this->assertSame(0, RiwayatDesa::count());
    }

    public function test_lampiran_opsional_diabaikan_jika_tidak_ada_perubahan(): void
    {
        $this->impor("99.01.01.2001,Desa Lama\n", ['lampiran' => $this->lampiranPdf()])->assertSessionHas('success');

        $this->assertSame(0, RiwayatDesa::count());
        $this->assertSame([], Storage::disk('local')->allFiles('riwayat-desa'));
    }

    public function test_perubahan_nama_dengan_lampiran_menyimpan_berkas_ke_riwayat(): void
    {
        $this->impor("99.01.01.2001,Desa Diganti\n", ['lampiran' => $this->lampiranPdf()])->assertSessionHas('success');

        $riwayat = RiwayatDesa::where('kode_desa', '99.01.01.2001')->sole();
        $this->assertSame('ubah', $riwayat->aksi);
        $this->assertSame('sk.pdf', $riwayat->berkas_nama_asli);
        Storage::disk('local')->assertExists($riwayat->berkas_path);
    }

    public function test_desa_baru_dan_perubahan_berbagi_satu_berkas(): void
    {
        $this->impor(
            "99.01.01.2001,Desa Diganti\n99.01.01.2042,Desa Baru\n",
            ['lampiran' => $this->lampiranPdf()]
        )->assertSessionHas('success');

        $tambah = RiwayatDesa::where('kode_desa', '99.01.01.2042')->sole();
        $ubah = RiwayatDesa::where('kode_desa', '99.01.01.2001')->sole();

        $this->assertSame('tambah', $tambah->aksi);
        $this->assertSame('ubah', $ubah->aksi);
        $this->assertSame($tambah->berkas_path, $ubah->berkas_path);
        $this->assertCount(1, Storage::disk('local')->allFiles('riwayat-desa'));
    }

    public function test_lampiran_bukan_pdf_jpg_png_ditolak(): void
    {
        $exe = UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload');

        $this->impor("99.01.01.2001,Desa Diganti\n", ['lampiran' => $exe])->assertSessionHasErrors('lampiran');

        $this->assertSame('Desa Lama', Region::where('region_code', '99.01.01.2001')->value('region_name'));
    }
}
