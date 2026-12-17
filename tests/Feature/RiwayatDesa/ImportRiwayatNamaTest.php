<?php

namespace Tests\Feature\RiwayatDesa;

use App\Models\Region;
use App\Models\RiwayatDesa;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImportRiwayatNamaTest extends TestCase
{
    use DatabaseTransactions;
    use WilayahFixture;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->buatWilayah();
    }

    protected function impor(string $isi, ?\App\Models\User $user = null, bool $denganLampiran = true)
    {
        $berkas = UploadedFile::fake()->createWithContent('wilayah.csv', "kode,nama\n".$isi);

        $data = ['file' => $berkas];
        if ($denganLampiran) {
            $data['lampiran'] = $this->lampiranPdf();
        }

        return $this->actingAs($user ?? $this->adminPusat())
            ->post(route('desa.proses-import'), $data);
    }

    public function test_perubahan_nama_lewat_impor_dicatat_di_riwayat_dengan_lampiran(): void
    {
        $admin = $this->adminPusat();
        $desa = $this->desaUtama();

        $this->impor("99.01.01.2001,Desa Import\n", $admin)->assertSessionHas('success');

        $this->assertSame('Desa Import', Region::find($desa->id)->fresh()->region_name);

        $riwayat = RiwayatDesa::where('region_id', $desa->id)->sole();
        $this->assertSame('ubah', $riwayat->aksi);
        $this->assertSame('Desa Lama', $riwayat->nama_lama);
        $this->assertSame('Desa Import', $riwayat->nama_baru);
        $this->assertSame('99.01.01.2001', $riwayat->kode_desa_lama);
        $this->assertSame('99.01.01.2001', $riwayat->kode_desa_baru);
        $this->assertSame($admin->id, $riwayat->created_by);
        $this->assertSame('sk.pdf', $riwayat->berkas_nama_asli);
    }

    public function test_nama_efektif_setelah_impor_sama_dengan_nama_dari_berkas(): void
    {
        $desa = $this->desaUtama();
        $desa->update(['new_region_name' => 'Desa Kedua']);

        $this->impor("99.01.01.2001,Desa Ketiga\n");

        $fresh = Region::find($desa->id);
        $this->assertSame('Desa Ketiga', $fresh->new_region_name ?? $fresh->region_name);

        $riwayat = RiwayatDesa::where('region_id', $desa->id)->sole();
        $this->assertSame('Desa Kedua', $riwayat->nama_lama);
        $this->assertSame('Desa Ketiga', $riwayat->nama_baru);
    }

    public function test_nama_sama_lewat_impor_tidak_membuat_riwayat(): void
    {
        $desa = $this->desaUtama();

        $this->impor("99.01.01.2001,Desa Lama\n", null, false);

        $this->assertSame(0, RiwayatDesa::where('region_id', $desa->id)->count());
    }

    public function test_desa_baru_lewat_impor_dicatat_sebagai_tambah(): void
    {
        $admin = $this->adminPusat();

        $this->impor("99.01.01.2020,Desa Baru Impor\n", $admin)->assertSessionHas('success');

        $desaBaru = Region::where('region_code', '99.01.01.2020')->firstOrFail();
        $riwayat = RiwayatDesa::where('region_id', $desaBaru->id)->sole();
        $this->assertSame('tambah', $riwayat->aksi);
        $this->assertNull($riwayat->nama_lama);
        $this->assertSame('Desa Baru Impor', $riwayat->nama_baru);
        $this->assertSame('99.01.01.2020', $riwayat->kode_desa_baru);
        $this->assertNull($riwayat->kode_desa_lama);
        $this->assertSame($admin->id, $riwayat->created_by);
        $this->assertSame('sk.pdf', $riwayat->berkas_nama_asli);
    }

    public function test_kecamatan_dan_kabupaten_baru_lewat_impor_tidak_dicatat_sebagai_desa(): void
    {
        $this->impor("99.01.02,Kecamatan Baru\n99.01,Kabupaten Diganti\n")->assertSessionHas('success');

        $kec = Region::where('region_code', '99.01.02')->firstOrFail();
        $this->assertSame(0, RiwayatDesa::where('region_id', $kec->id)->count());
        $this->assertSame(0, RiwayatDesa::where('kode_desa', '99.01')->count());
    }

    public function test_desa_yang_pernah_dihapus_lalu_diimpor_tidak_dicatat_sebagai_tambah(): void
    {
        $desa = $this->desaUtama();
        $desa->delete();

        $this->impor("99.01.01.2001,Desa Lama\n", null, false);

        $this->assertSame(0, RiwayatDesa::where('region_id', $desa->id)->count());
    }

    public function test_admin_wilayah_penambahan_desa_lewat_impor_di_wilayahnya_dicatat(): void
    {
        $this->impor("99.01.01.2021,Desa Wilayah Baru\n", $this->adminWilayah())->assertSessionHas('success');

        $desaBaru = Region::where('region_code', '99.01.01.2021')->firstOrFail();
        $this->assertSame('tambah', RiwayatDesa::where('region_id', $desaBaru->id)->sole()->aksi);
    }

    public function test_desa_yang_sudah_dihapus_tetap_bisa_diubah_namanya_lewat_impor(): void
    {
        $id = $this->desaUtama()->id;
        Region::find($id)->delete();

        $this->impor("99.01.01.2001,Desa Dihapus Ganti\n")->assertSessionHas('success');

        $this->assertSame('Desa Dihapus Ganti', Region::withTrashed()->find($id)->region_name);
        $this->assertSame('ubah', RiwayatDesa::where('region_id', $id)->sole()->aksi);
    }

    public function test_kode_batas_kabupaten_tidak_boleh_diimpor_admin_wilayah(): void
    {
        // Kode kabupaten sendiri (99.01) bukan desa maupun kecamatan; tidak boleh menimpa nama kabupaten
        $this->impor("99.01,Kabupaten Diganti\n", $this->adminWilayah())->assertSessionHas('error');

        $this->assertSame('Kabupaten 99.01', Region::where('region_code', '99.01')->value('region_name'));
    }

    public function test_nama_dari_berkas_dipangkas_sebelum_disimpan(): void
    {
        $this->impor("99.01.01.2030,  Desa Spasi  \n")->assertSessionHas('success');

        $this->assertSame('Desa Spasi', Region::where('region_code', '99.01.01.2030')->value('region_name'));
    }

    public function test_impor_tidak_menghapus_berkas_sementara_milik_impor_lain(): void
    {
        Storage::disk('local')->put('temp/impor-lain.xlsx', 'milik orang lain');

        $this->impor("99.01.01.2032,Desa Sukses Lain\n")->assertSessionHas('success');

        Storage::disk('local')->assertExists('temp/impor-lain.xlsx');
    }

    public function test_berkas_sementara_impor_dihapus_setelah_selesai_atau_ditolak(): void
    {
        $this->impor("98.01.01.1013,Luar\n", $this->adminWilayah())->assertSessionHas('error');
        $this->assertSame([], Storage::disk('local')->allFiles('temp'));

        $this->impor("99.01.01.2031,Desa Sukses\n")->assertSessionHas('success');
        $this->assertSame([], Storage::disk('local')->allFiles('temp'));
    }

    public function test_admin_wilayah_perubahan_nama_di_wilayahnya_juga_dicatat(): void
    {
        $desa = $this->desaUtama();

        $this->impor("99.01.01.2001,Desa Wilayah\n", $this->adminWilayah())->assertSessionHas('success');

        $this->assertSame('ubah', RiwayatDesa::where('region_id', $desa->id)->sole()->aksi);
    }

    public function test_berkas_ditolak_tidak_mengubah_nama_maupun_riwayat(): void
    {
        $desa = $this->desaUtama();

        $this->impor("99.01.01.2001,Desa Import\n98.01.01.1001,Luar\n", $this->adminWilayah())
            ->assertSessionHas('error');

        $this->assertSame('Desa Lama', $desa->fresh()->region_name);
        $this->assertSame(0, RiwayatDesa::count());
    }
}
