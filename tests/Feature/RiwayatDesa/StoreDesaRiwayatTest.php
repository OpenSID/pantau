<?php

namespace Tests\Feature\RiwayatDesa;

use App\Models\Region;
use App\Models\RiwayatDesa;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StoreDesaRiwayatTest extends TestCase
{
    use DatabaseTransactions;
    use WilayahFixture;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->buatWilayah();
    }

    protected function payload(array $extra = []): array
    {
        return array_merge([
            'parent_code' => '99.01.01',
            'region_code' => '99.01.01.2002',
            'region_name' => 'Desa Baru',
            'jenis_peraturan' => 'Perbup',
            'nomor_peraturan' => '12/2026',
            'tanggal_peraturan' => '2026-12-01',
            'keterangan_peraturan' => 'Pemekaran',
        ], $extra);
    }

    public function test_tambah_desa_tanpa_lampiran_tercatat_di_riwayat(): void
    {
        $admin = $this->adminPusat();

        $this->actingAs($admin)->post(route('desa.store'), $this->payload())
            ->assertRedirect('desa');

        $desa = Region::where('region_code', '99.01.01.2002')->firstOrFail();
        $riwayat = RiwayatDesa::where('region_id', $desa->id)->sole();

        $this->assertSame('tambah', $riwayat->aksi);
        $this->assertNull($riwayat->nama_lama);
        $this->assertSame('Desa Baru', $riwayat->nama_baru);
        $this->assertSame('99.01.01.2002', $riwayat->kode_desa_baru);
        $this->assertSame($admin->id, $riwayat->created_by);
        $this->assertNull($riwayat->berkas_path);
        $this->assertSame('Perbup', $riwayat->jenis_peraturan);
        $this->assertSame('Pemekaran', $riwayat->keterangan_peraturan);
    }

    public function test_tambah_desa_dengan_pdf_menyimpan_berkas_dan_riwayat(): void
    {
        $berkas = UploadedFile::fake()->create('perdes.pdf', 200, 'application/pdf');

        $this->actingAs($this->adminPusat())
            ->post(route('desa.store'), $this->payload(['lampiran' => $berkas]))
            ->assertRedirect('desa');

        $riwayat = RiwayatDesa::where('kode_desa', '99.01.01.2002')->sole();

        $this->assertSame('perdes.pdf', $riwayat->berkas_nama_asli);
        $this->assertSame('application/pdf', $riwayat->berkas_mime);
        $this->assertGreaterThan(0, $riwayat->berkas_ukuran);
        Storage::disk('local')->assertExists($riwayat->berkas_path);
    }

    public function test_halaman_tambah_desa_memuat_isian_lampiran_opsional(): void
    {
        $this->actingAs($this->adminPusat())
            ->get(route('desa.create'))
            ->assertOk()
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('name="lampiran"', false)
            ->assertSee('name="jenis_peraturan"', false)
            ->assertSee('(opsional)', false);
    }

    public function test_halaman_ubah_desa_menandai_lampiran_wajib_jika_nama_diubah(): void
    {
        $this->actingAs($this->adminPusat())
            ->get(route('desa.edit', $this->desaUtama()->id))
            ->assertOk()
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('wajib jika nama desa diubah', false);
    }

    public function test_tamu_tidak_bisa_menambah_desa(): void
    {
        $this->post(route('desa.store'), $this->payload())->assertRedirect('/login');

        $this->assertNull(Region::where('region_code', '99.01.01.2002')->first());
    }
}
