<?php

namespace Tests\Feature\RiwayatDesa;

use App\Models\Region;
use App\Models\RiwayatDesa;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BerkasValidasiTest extends TestCase
{
    use DatabaseTransactions;
    use WilayahFixture;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->buatWilayah();
    }

    protected function payload(UploadedFile $berkas): array
    {
        return [
            'parent_code' => '99.01.01',
            'region_code' => '99.01.01.2003',
            'region_name' => 'Desa Uji',
            'lampiran' => $berkas,
        ];
    }

    public function test_berkas_berekstensi_exe_ditolak(): void
    {
        $berkas = UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload');

        $this->actingAs($this->adminPusat())
            ->post(route('desa.store'), $this->payload($berkas))
            ->assertSessionHasErrors('lampiran');

        $this->assertNull(Region::where('region_code', '99.01.01.2003')->first());
        $this->assertSame(0, RiwayatDesa::count());
    }

    public function test_berkas_lebih_dari_5_mb_ditolak(): void
    {
        $berkas = UploadedFile::fake()->create('besar.pdf', 6144, 'application/pdf');

        $this->actingAs($this->adminPusat())
            ->post(route('desa.store'), $this->payload($berkas))
            ->assertSessionHasErrors('lampiran');

        $this->assertNull(Region::where('region_code', '99.01.01.2003')->first());
    }

    public function test_pdf_tepat_5_mb_diterima(): void
    {
        $berkas = UploadedFile::fake()->create('pas.pdf', 5120, 'application/pdf');

        $this->actingAs($this->adminPusat())
            ->post(route('desa.store'), $this->payload($berkas))
            ->assertSessionDoesntHaveErrors();

        $this->assertNotNull(Region::where('region_code', '99.01.01.2003')->first());
    }

    public function test_png_diterima(): void
    {
        $berkas = UploadedFile::fake()->image('dasar.png');

        $this->actingAs($this->adminPusat())
            ->post(route('desa.store'), $this->payload($berkas))
            ->assertSessionDoesntHaveErrors();

        $this->assertNotNull(Region::where('region_code', '99.01.01.2003')->first());
    }

    public function test_file_pdf_yang_isinya_bukan_pdf_ditolak(): void
    {
        // Ekstensi .pdf tetapi isi bukan PDF. UploadedFile::fake() menentukan MIME dari
        // ekstensi, jadi pakai file nyata agar MIME dibaca dari isi (seperti upload HTTP).
        $path = tempnam(sys_get_temp_dir(), 'palsu');
        file_put_contents($path, str_repeat('A', 1024));
        $palsu = new UploadedFile($path, 'palsu.pdf', 'application/pdf', null, true);

        $this->actingAs($this->adminPusat())
            ->post(route('desa.store'), $this->payload($palsu))
            ->assertSessionHasErrors('lampiran');
    }

    public function test_kode_desa_harus_berformat_xx_xx_xx_xxxx(): void
    {
        foreach (['99.01.99', '99.01.01.20021', '99.01.01.ABCD'] as $kode) {
            $this->actingAs($this->adminPusat())
                ->post(route('desa.store'), [
                    'parent_code' => '99.01.01',
                    'region_code' => $kode,
                    'region_name' => 'Desa Format',
                ])
                ->assertSessionHasErrors('region_code');

            $this->assertNull(Region::where('region_code', $kode)->first(), "Kode {$kode} tidak boleh tersimpan");
        }
    }
}
