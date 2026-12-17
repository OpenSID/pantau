<?php

namespace Tests\Feature\RiwayatDesa;

use App\Models\Region;
use App\Models\User;
use App\Models\UserRegionAccess;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\Models\Role;

/**
 * Fixture wilayah untuk test riwayat desa.
 *
 * Memakai kode 97–99 yang tidak ada di data produksi, supaya aman dijalankan
 * di dalam transaksi DatabaseTransactions.
 *
 *  - Wilayah utama : prov 99 > kab 99.01 > kec 99.01.01 > desa 99.01.01.2001
 *  - Wilayah lain  : prov 98 > kab 98.01 > kec 98.01.01 > desa 98.01.01.1001
 */
trait WilayahFixture
{
    protected function buatWilayah(): void
    {
        $this->buatHirarki('99', '99.01', '99.01.01', '99.01.01.2001', 'Desa Lama');
        $this->buatHirarki('98', '98.01', '98.01.01', '98.01.01.1001', 'Desa Luar');
    }

    protected function buatHirarki(string $prov, string $kab, string $kec, string $desa, string $namaDesa): void
    {
        Region::create(['region_code' => $prov, 'region_name' => 'Provinsi '.$prov, 'parent_code' => '0']);
        Region::create(['region_code' => $kab, 'region_name' => 'Kabupaten '.$kab, 'parent_code' => $prov]);
        Region::create(['region_code' => $kec, 'region_name' => 'Kecamatan '.$kec, 'parent_code' => $kab]);
        Region::create(['region_code' => $desa, 'region_name' => $namaDesa, 'parent_code' => $kec]);
    }

    protected function desaUtama(): Region
    {
        return Region::where('region_code', '99.01.01.2001')->firstOrFail();
    }

    protected function desaLuar(): Region
    {
        return Region::where('region_code', '98.01.01.1001')->firstOrFail();
    }

    protected function lampiranPdf(): UploadedFile
    {
        return UploadedFile::fake()->create('sk.pdf', 50, 'application/pdf');
    }

    /**
     * Admin Wilayah dengan akses ke kabupaten 99.01 (wilayah utama).
     */
    protected function adminWilayah(): User
    {
        $role = Role::firstOrCreate(['name' => 'Admin Wilayah']);
        $user = User::factory()->create();
        $user->assignRole($role);

        UserRegionAccess::create([
            'user_id' => $user->id,
            'kode_provinsi' => '99',
            'kode_kabupaten' => '99.01',
        ]);

        return $user;
    }

    /**
     * Admin biasa tanpa role Admin Wilayah (akses penuh).
     */
    protected function adminPusat(): User
    {
        return User::factory()->create();
    }
}
