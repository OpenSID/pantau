<?php

namespace Tests\Feature\RiwayatDesa;

use App\Models\Region;
use App\Models\RiwayatDesa;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Menutup celah: Admin Wilayah sebelumnya bisa menambah, mengubah, dan menghapus
 * desa di luar kabupaten yang diizinkan, dan daftar desa menampilkan semua wilayah.
 */
class AksesWilayahDesaTest extends TestCase
{
    use DatabaseTransactions;
    use WilayahFixture;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->buatWilayah();
    }

    public function test_admin_wilayah_tidak_bisa_membuka_form_ubah_desa_luar_wilayah(): void
    {
        $this->actingAs($this->adminWilayah())
            ->get(route('desa.edit', $this->desaLuar()->id))
            ->assertForbidden();
    }

    public function test_admin_wilayah_bisa_membuka_form_ubah_desa_dalam_wilayah(): void
    {
        $this->actingAs($this->adminWilayah())
            ->get(route('desa.edit', $this->desaUtama()->id))
            ->assertOk();
    }

    public function test_admin_wilayah_tidak_bisa_mengubah_desa_luar_wilayah(): void
    {
        $desa = $this->desaLuar();

        $this->actingAs($this->adminWilayah())
            ->put(route('desa.update', $desa->id), [
                'parent_code' => '98.01.01',
                'region_code' => '98.01.01.1001',
                'region_name' => 'Desa Diubah',
                'lampiran' => UploadedFile::fake()->create('sk.pdf', 10, 'application/pdf'),
            ])
            ->assertForbidden();

        $this->assertNull($desa->fresh()->new_region_name);
        $this->assertSame(0, RiwayatDesa::where('region_id', $desa->id)->count());
    }

    public function test_admin_wilayah_tidak_bisa_menghapus_desa_luar_wilayah(): void
    {
        $desa = $this->desaLuar();

        $this->actingAs($this->adminWilayah())
            ->delete(route('desa.destroy', $desa->id))
            ->assertForbidden();

        $this->assertNotNull(Region::find($desa->id));
    }

    public function test_admin_wilayah_tidak_bisa_menambah_desa_ke_kecamatan_luar_wilayah(): void
    {
        $this->actingAs($this->adminWilayah())
            ->post(route('desa.store'), [
                'parent_code' => '98.01.01',
                'region_code' => '98.01.01.1002',
                'region_name' => 'Desa Nyasar',
            ])
            ->assertForbidden();

        $this->assertNull(Region::where('region_code', '98.01.01.1002')->first());
    }

    public function test_admin_wilayah_tidak_bisa_menambah_desa_dengan_kode_desa_luar_wilayah(): void
    {
        // parent_code di dalam wilayah, tetapi region_code milik kabupaten lain
        $this->actingAs($this->adminWilayah())
            ->post(route('desa.store'), [
                'parent_code' => '99.01.01',
                'region_code' => '98.01.01.1099',
                'region_name' => 'Desa Nyasar Kode',
            ])
            ->assertForbidden();

        $this->assertNull(Region::where('region_code', '98.01.01.1099')->first());
    }

    public function test_admin_wilayah_tidak_bisa_mengganti_kode_desa_ke_luar_wilayah(): void
    {
        $desa = $this->desaUtama();

        $this->actingAs($this->adminWilayah())
            ->put(route('desa.update', $desa->id), [
                'parent_code' => '99.01.01',
                'region_code' => '98.01.01.1098',
                'region_name' => 'Desa Lama',
            ])
            ->assertForbidden();

        $this->assertSame('99.01.01.2001', $desa->fresh()->region_code);
    }

    public function test_admin_wilayah_tidak_bisa_memindahkan_desa_ke_kecamatan_luar_wilayah(): void
    {
        $desa = $this->desaUtama();

        $this->actingAs($this->adminWilayah())
            ->put(route('desa.update', $desa->id), [
                'parent_code' => '98.01.01',
                'region_code' => '99.01.01.2001',
                'region_name' => 'Desa Lama',
            ])
            ->assertForbidden();

        $this->assertSame('99.01.01', $desa->fresh()->parent_code);
    }

    public function test_daftar_desa_untuk_admin_wilayah_hanya_menampilkan_wilayahnya(): void
    {
        $response = $this->actingAs($this->adminWilayah())
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->get(route('desa.index'))
            ->assertOk();

        $response->assertSee('99.01.01.2001');
        $response->assertDontSee('98.01.01.1001');
    }

    public function test_admin_pusat_tetap_bisa_mengakses_semua_desa(): void
    {
        $this->actingAs($this->adminPusat())
            ->get(route('desa.edit', $this->desaLuar()->id))
            ->assertOk();

        $response = $this->actingAs($this->adminPusat())
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->get(route('desa.index'))
            ->assertOk();

        $response->assertSee('98.01.01.1001');
    }

    public function test_admin_wilayah_tanpa_akses_wilayah_ditolak_semua(): void
    {
        $role = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Admin Wilayah']);
        $user = \App\Models\User::factory()->create();
        $user->assignRole($role);

        $this->actingAs($user)
            ->get(route('desa.edit', $this->desaUtama()->id))
            ->assertForbidden();
    }
}
