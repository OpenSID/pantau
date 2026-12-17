<?php

namespace Tests\Feature\RiwayatDesa;

use App\Models\Region;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Menutup celah impor massal: Admin Wilayah hanya boleh mengimpor baris di wilayahnya.
 */
class ImportWilayahAksesTest extends TestCase
{
    use DatabaseTransactions;
    use WilayahFixture;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->buatWilayah();
    }

    protected function berkasCsv(string $isi): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('wilayah.csv', "kode,nama\n".$isi);
    }

    public function test_admin_wilayah_bisa_mengimpor_baris_di_wilayahnya(): void
    {
        $this->actingAs($this->adminWilayah())
            ->post(route('desa.proses-import'), ['lampiran' => $this->lampiranPdf(), 'file' => $this->berkasCsv("99.01.01.2010,Desa Impor\n")])
            ->assertRedirect('desa')
            ->assertSessionHas('success');

        $this->assertNotNull(Region::where('region_code', '99.01.01.2010')->first());
    }

    public function test_admin_wilayah_ditolak_jika_ada_baris_di_luar_wilayah(): void
    {
        $this->actingAs($this->adminWilayah())
            ->post(route('desa.proses-import'), ['lampiran' => $this->lampiranPdf(), 'file' => $this->berkasCsv("99.01.01.2011,Desa Boleh\n98.01.01.1011,Desa Luar\n")])
            ->assertRedirect()
            ->assertSessionHas('error');

        // Seluruh berkas ditolak, termasuk baris yang sebenarnya boleh
        $this->assertNull(Region::where('region_code', '99.01.01.2011')->first());
        $this->assertNull(Region::where('region_code', '98.01.01.1011')->first());
    }

    public function test_admin_wilayah_ditolak_untuk_baris_level_kabupaten_di_luar_wilayah(): void
    {
        // Kode kabupaten/provinsi lain tidak boleh disisipkan atau ditimpa
        $this->actingAs($this->adminWilayah())
            ->post(route('desa.proses-import'), ['lampiran' => $this->lampiranPdf(), 'file' => $this->berkasCsv("98.01,Kab Luar\n")])
            ->assertSessionHas('error');

        // Kabupaten 98.01 sudah ada di fixture; namanya tidak boleh berubah
        $this->assertSame('Kabupaten 98.01', Region::where('region_code', '98.01')->value('region_name'));
    }

    public function test_admin_wilayah_tidak_bisa_menimpa_desa_luar_lewat_impor(): void
    {
        $this->actingAs($this->adminWilayah())
            ->post(route('desa.proses-import'), ['lampiran' => $this->lampiranPdf(), 'file' => $this->berkasCsv("98.01.01.1001,Nama Diganti\n")])
            ->assertSessionHas('error');

        $this->assertSame('Desa Luar', Region::where('region_code', '98.01.01.1001')->value('region_name'));
    }

    public function test_admin_pusat_tetap_bisa_mengimpor_lintas_wilayah(): void
    {
        $this->actingAs($this->adminPusat())
            ->post(route('desa.proses-import'), ['lampiran' => $this->lampiranPdf(), 'file' => $this->berkasCsv("98.01.01.1012,Desa Pusat\n")])
            ->assertSessionHas('success');

        $this->assertNotNull(Region::where('region_code', '98.01.01.1012')->first());
    }
}
