<?php

namespace Tests\Feature\RiwayatDesa;

use App\Models\Region;
use App\Models\RiwayatDesa;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Endpoint desa tidak boleh menyentuh provinsi/kabupaten/kecamatan, untuk semua pengguna.
 */
class ObjekBukanDesaTest extends TestCase
{
    use DatabaseTransactions;
    use WilayahFixture;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->buatWilayah();
    }

    public function test_pengguna_biasa_tidak_bisa_mengubah_kabupaten_lewat_endpoint_desa(): void
    {
        $kab = Region::where('region_code', '99.01')->firstOrFail();

        $this->actingAs($this->adminPusat())
            ->put(route('desa.update', $kab->id), [
                'parent_code' => '99',
                'region_code' => '99.01',
                'region_name' => 'Kabupaten Diganti',
            ])
            ->assertForbidden();

        $this->assertSame('Kabupaten 99.01', $kab->fresh()->region_name);
        $this->assertSame(0, RiwayatDesa::where('region_id', $kab->id)->count());
    }

    public function test_pengguna_biasa_tidak_bisa_menghapus_provinsi_lewat_endpoint_desa(): void
    {
        $prov = Region::where('region_code', '99')->firstOrFail();

        $this->actingAs($this->adminPusat())
            ->delete(route('desa.destroy', $prov->id))
            ->assertForbidden();

        $this->assertNotNull(Region::find($prov->id));
    }

    public function test_pengguna_biasa_tidak_bisa_membuka_form_ubah_kecamatan(): void
    {
        $kec = Region::where('region_code', '99.01.01')->firstOrFail();

        $this->actingAs($this->adminPusat())
            ->get(route('desa.edit', $kec->id))
            ->assertForbidden();
    }

    public function test_pengguna_biasa_tetap_bisa_mengubah_desa(): void
    {
        $desa = $this->desaUtama();

        $this->actingAs($this->adminPusat())
            ->put(route('desa.update', $desa->id), [
                'parent_code' => '99.01.01',
                'region_code' => '99.01.01.2001',
                'region_name' => 'Desa Lama',
                'keterangan' => 'catatan',
            ])
            ->assertSessionDoesntHaveErrors();

        $this->assertSame('catatan', $desa->fresh()->keterangan);
    }
}
