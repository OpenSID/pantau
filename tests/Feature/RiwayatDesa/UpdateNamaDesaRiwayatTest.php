<?php

namespace Tests\Feature\RiwayatDesa;

use App\Models\Region;
use App\Models\RiwayatDesa;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UpdateNamaDesaRiwayatTest extends TestCase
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
            'region_code' => '99.01.01.2001',
            'region_name' => 'Desa Lama',
            'keterangan' => null,
        ], $extra);
    }

    public function test_ubah_nama_tanpa_lampiran_ditolak(): void
    {
        $desa = $this->desaUtama();

        $this->actingAs($this->adminPusat())
            ->put(route('desa.update', $desa->id), $this->payload(['region_name' => 'Desa Baru']))
            ->assertSessionHasErrors('lampiran');

        $this->assertSame('Desa Lama', $desa->fresh()->new_region_name ?? $desa->fresh()->region_name);
        $this->assertNull($desa->fresh()->new_region_name);
        $this->assertSame(0, RiwayatDesa::where('region_id', $desa->id)->count());
    }

    public function test_ubah_nama_dengan_lampiran_mencatat_nama_lama_dan_baru(): void
    {
        $desa = $this->desaUtama();
        $admin = $this->adminPusat();
        $berkas = UploadedFile::fake()->create('sk.pdf', 150, 'application/pdf');

        $this->actingAs($admin)
            ->put(route('desa.update', $desa->id), $this->payload([
                'region_name' => 'Desa Baru',
                'lampiran' => $berkas,
                'jenis_peraturan' => 'Permendagri',
                'nomor_peraturan' => '77/2019',
                'tanggal_peraturan' => '2026-11-20',
                'keterangan_peraturan' => 'Perubahan nama',
            ]))
            ->assertRedirect('desa');

        $this->assertSame('Desa Baru', $desa->fresh()->new_region_name);

        $riwayat = RiwayatDesa::where('region_id', $desa->id)->sole();
        $this->assertSame('ubah', $riwayat->aksi);
        $this->assertSame('Desa Lama', $riwayat->nama_lama);
        $this->assertSame('Desa Baru', $riwayat->nama_baru);
        $this->assertSame('99.01.01.2001', $riwayat->kode_desa_lama);
        $this->assertSame('99.01.01.2001', $riwayat->kode_desa_baru);
        $this->assertSame($admin->id, $riwayat->created_by);
        $this->assertSame('sk.pdf', $riwayat->berkas_nama_asli);
        Storage::disk('local')->assertExists($riwayat->berkas_path);
    }

    public function test_ubah_keterangan_saja_tanpa_lampiran_tidak_membuat_riwayat(): void
    {
        $desa = $this->desaUtama();

        $this->actingAs($this->adminPusat())
            ->put(route('desa.update', $desa->id), $this->payload(['keterangan' => 'Catatan biasa']))
            ->assertRedirect('desa')
            ->assertSessionDoesntHaveErrors();

        $this->assertSame(0, RiwayatDesa::where('region_id', $desa->id)->count());
        $this->assertNull($desa->fresh()->new_region_name);
    }

    public function test_nama_sama_dengan_spasi_di_ujung_dianggap_tidak_berubah(): void
    {
        $desa = $this->desaUtama();

        $this->actingAs($this->adminPusat())
            ->put(route('desa.update', $desa->id), $this->payload(['region_name' => '  Desa Lama  ']))
            ->assertSessionDoesntHaveErrors();

        $this->assertSame(0, RiwayatDesa::where('region_id', $desa->id)->count());
    }

    public function test_ubah_nama_ketika_nama_baru_sudah_pernah_diisi_dan_sama_tidak_mewajibkan_lampiran(): void
    {
        $desa = $this->desaUtama();
        $desa->update(['new_region_name' => 'Desa Baru']);

        $this->actingAs($this->adminPusat())
            ->put(route('desa.update', $desa->id), $this->payload(['region_name' => 'Desa Baru']))
            ->assertSessionDoesntHaveErrors();

        $this->assertSame(0, RiwayatDesa::where('region_id', $desa->id)->count());
    }
}
