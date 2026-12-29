<?php

namespace Tests\Feature\RiwayatDesa;

use App\Models\Region;
use App\Models\RiwayatDesa;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RiwayatDesaModelTest extends TestCase
{
    use DatabaseTransactions;
    use WilayahFixture;

    public function test_tabel_riwayat_desa_memiliki_kolom_yang_dibutuhkan(): void
    {
        $this->assertTrue(Schema::hasTable('riwayat_desa'));

        foreach (['region_id', 'kode_desa', 'aksi', 'nama_lama', 'nama_baru', 'kode_desa_lama', 'kode_desa_baru',
            'jenis_peraturan', 'nomor_peraturan', 'tanggal_peraturan', 'keterangan_peraturan',
            'berkas_path', 'berkas_nama_asli', 'berkas_mime', 'berkas_ukuran', 'created_by'] as $kolom) {
            $this->assertTrue(Schema::hasColumn('riwayat_desa', $kolom), "Kolom {$kolom} tidak ada");
        }
    }

    public function test_region_memiliki_relasi_riwayat(): void
    {
        $this->buatWilayah();
        $desa = $this->desaUtama();

        RiwayatDesa::create([
            'region_id' => $desa->id,
            'kode_desa' => $desa->region_code,
            'aksi' => 'tambah',
            'nama_baru' => 'Desa Lama',
            'kode_desa_baru' => $desa->region_code,
        ]);

        $this->assertCount(1, $desa->fresh()->riwayat);
        $this->assertSame($desa->id, RiwayatDesa::first()->region->id);
    }
}
