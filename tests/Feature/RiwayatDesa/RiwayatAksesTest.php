<?php

namespace Tests\Feature\RiwayatDesa;

use App\Models\RiwayatDesa;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RiwayatAksesTest extends TestCase
{
    use DatabaseTransactions;
    use WilayahFixture;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->buatWilayah();
    }

    protected function buatRiwayat(string $namaBaru, ?string $berkasPath = null, ?string $namaAsli = null): RiwayatDesa
    {
        $desa = $this->desaUtama();

        return RiwayatDesa::create([
            'region_id' => $desa->id,
            'kode_desa' => $desa->region_code,
            'aksi' => 'ubah',
            'nama_lama' => 'Desa Lama',
            'nama_baru' => $namaBaru,
            'kode_desa_lama' => $desa->region_code,
            'kode_desa_baru' => $desa->region_code,
            'berkas_path' => $berkasPath,
            'berkas_nama_asli' => $namaAsli,
            'berkas_mime' => $berkasPath ? 'application/pdf' : null,
            'berkas_ukuran' => $berkasPath ? 100 : null,
        ]);
    }

    public function test_riwayat_ditampilkan_terbaru_dulu(): void
    {
        $lama = $this->buatRiwayat('Nama Pertama');
        $lama->forceFill(['created_at' => now()->subDays(2)])->save();
        $baru = $this->buatRiwayat('Nama Kedua');

        $response = $this->actingAs($this->adminPusat())
            ->get(route('desa.riwayat', $this->desaUtama()->id))
            ->assertOk()
            ->assertSee('Nama Pertama')
            ->assertSee('Nama Kedua');

        $konten = $response->getContent();
        $this->assertLessThan(strpos($konten, 'Nama Pertama'), strpos($konten, 'Nama Kedua'));
    }

    public function test_berkas_bisa_diunduh_dengan_nama_asli(): void
    {
        $path = 'riwayat-desa/2026/contoh.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4 contoh');
        $riwayat = $this->buatRiwayat('Desa Baru', $path, 'sk-asli.pdf');

        $this->actingAs($this->adminPusat())
            ->get(route('desa.riwayat.berkas', [$this->desaUtama()->id, $riwayat->id]))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename=sk-asli.pdf');
    }

    public function test_unduh_berkas_dari_desa_lain_ditolak(): void
    {
        $path = 'riwayat-desa/2026/contoh.pdf';
        Storage::disk('local')->put($path, 'x');
        $riwayat = $this->buatRiwayat('Desa Baru', $path, 'sk.pdf');

        // Pakai id desa luar wilayah tetapi id riwayat milik desa utama
        $this->actingAs($this->adminPusat())
            ->get(route('desa.riwayat.berkas', [$this->desaLuar()->id, $riwayat->id]))
            ->assertNotFound();
    }

    public function test_admin_wilayah_di_luar_wilayah_tidak_bisa_melihat_riwayat(): void
    {
        $this->buatRiwayat('Desa Baru');

        $this->actingAs($this->adminWilayah())
            ->get(route('desa.riwayat', $this->desaLuar()->id))
            ->assertForbidden();
    }

    public function test_admin_wilayah_di_luar_wilayah_tidak_bisa_mengunduh_berkas(): void
    {
        $path = 'riwayat-desa/2026/contoh.pdf';
        Storage::disk('local')->put($path, 'x');
        $riwayat = $this->buatRiwayat('Desa Baru', $path, 'sk.pdf');

        $this->actingAs($this->adminWilayah())
            ->get(route('desa.riwayat.berkas', [$this->desaUtama()->id, $riwayat->id]))
            ->assertOk();

        // Desa utama di dalam wilayah boleh; desa luar tidak
        $this->actingAs($this->adminWilayah())
            ->get(route('desa.riwayat.berkas', [$this->desaLuar()->id, $riwayat->id]))
            ->assertForbidden();
    }

    public function test_admin_wilayah_di_dalam_wilayah_bisa_melihat_riwayat(): void
    {
        $this->buatRiwayat('Desa Baru');

        $this->actingAs($this->adminWilayah())
            ->get(route('desa.riwayat', $this->desaUtama()->id))
            ->assertOk();
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(route('desa.riwayat', $this->desaUtama()->id))->assertRedirect('/login');
    }
}
