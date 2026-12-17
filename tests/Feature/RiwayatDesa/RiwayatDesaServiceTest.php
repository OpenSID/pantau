<?php

namespace Tests\Feature\RiwayatDesa;

use App\Models\Region;
use App\Models\RiwayatDesa;
use App\Services\RiwayatDesaService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class RiwayatDesaServiceTest extends TestCase
{
    use DatabaseTransactions;
    use WilayahFixture;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->buatWilayah();
    }

    public function test_simpan_berkas_menulis_ke_disk_local_dengan_nama_acak(): void
    {
        $berkas = UploadedFile::fake()->create('dasar.pdf', 100, 'application/pdf');

        $hasil = app(RiwayatDesaService::class)->simpanBerkas($berkas);

        $this->assertStringStartsWith('riwayat-desa/'.now()->format('Y').'/', $hasil['berkas_path']);
        $this->assertSame('dasar.pdf', $hasil['berkas_nama_asli']);
        $this->assertSame('application/pdf', $hasil['berkas_mime']);
        Storage::disk('local')->assertExists($hasil['berkas_path']);
    }

    public function test_simpan_mencatat_riwayat_dan_mengembalikan_region(): void
    {
        $desa = $this->desaUtama();
        $berkas = UploadedFile::fake()->create('dasar.pdf', 100, 'application/pdf');

        $hasil = app(RiwayatDesaService::class)->simpan(
            aksi: fn () => $desa,
            buatRiwayat: fn (Region $r) => ['aksi' => 'ubah', 'nama_lama' => 'Desa Lama', 'nama_baru' => 'Desa Baru', 'kode_desa_lama' => $r->region_code, 'kode_desa_baru' => $r->region_code],
            berkas: $berkas,
        );

        $this->assertSame($desa->id, $hasil->id);
        $riwayat = RiwayatDesa::where('region_id', $desa->id)->firstOrFail();
        $this->assertSame('ubah', $riwayat->aksi);
        $this->assertNotNull($riwayat->berkas_path);
        Storage::disk('local')->assertExists($riwayat->berkas_path);
    }

    public function test_buat_riwayat_mengembalikan_null_tidak_mencatat_dan_tidak_menyimpan_berkas(): void
    {
        $desa = $this->desaUtama();
        $berkas = UploadedFile::fake()->create('dasar.pdf', 100, 'application/pdf');

        app(RiwayatDesaService::class)->simpan(
            aksi: fn () => $desa,
            buatRiwayat: fn () => null,
            berkas: $berkas,
        );

        $this->assertSame(0, RiwayatDesa::where('region_id', $desa->id)->count());
        $this->assertEmpty(Storage::disk('local')->allFiles());
    }

    public function test_jika_insert_riwayat_gagal_setelah_berkas_tersimpan_berkas_dihapus(): void
    {
        $desa = $this->desaUtama();
        $berkas = UploadedFile::fake()->create('dasar.pdf', 100, 'application/pdf');

        // nama_baru NOT NULL: insert gagal setelah berkas sudah ditulis ke disk
        try {
            app(RiwayatDesaService::class)->simpan(
                aksi: fn () => $desa,
                buatRiwayat: fn () => ['aksi' => 'ubah', 'nama_baru' => null],
                berkas: $berkas,
            );
            $this->fail('Seharusnya melempar exception');
        } catch (QueryException $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        $this->assertSame(0, RiwayatDesa::count());
        $this->assertEmpty(Storage::disk('local')->allFiles());
        $this->assertSame('Desa Lama', $desa->fresh()->region_name);
    }

    public function test_exception_dari_aksi_dibiarkan_naik_dan_tidak_menyisakan_riwayat(): void
    {
        $berkas = UploadedFile::fake()->create('dasar.pdf', 100, 'application/pdf');

        $this->expectException(RuntimeException::class);

        app(RiwayatDesaService::class)->simpan(
            aksi: fn () => throw new RuntimeException('gagal'),
            buatRiwayat: fn () => ['aksi' => 'tambah', 'nama_baru' => 'x'],
            berkas: $berkas,
        );
    }
}
