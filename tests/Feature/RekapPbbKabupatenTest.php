<?php

namespace Tests\Feature;

use App\Models\Pbb;
use App\Models\Region;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class RekapPbbKabupatenTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Satu kode kabupaten yang tercatat dengan beberapa nama hanya tampil satu baris
     * dan jumlah desanya tidak dihitung dua kali.
     *
     * @return void
     */
    public function test_kode_kabupaten_yang_sama_hanya_tampil_satu_baris_dengan_jumlah_benar()
    {
        $this->actingAs(User::factory()->create());

        Pbb::factory()->create(['kode_desa' => '98.98.01.0001', 'kode_kabupaten' => '98.98', 'kode_provinsi' => '98', 'nama_kabupaten' => 'Purbalingga', 'nama_provinsi' => 'Jawa Tengah']);
        Pbb::factory()->create(['kode_desa' => '98.98.02.0001', 'kode_kabupaten' => '98.98', 'kode_provinsi' => '98', 'nama_kabupaten' => 'Purbalingga', 'nama_provinsi' => 'Jawa Tengah']);
        Pbb::factory()->create(['kode_desa' => '98.98.03.0001', 'kode_kabupaten' => '98.98', 'kode_provinsi' => '98', 'nama_kabupaten' => 'Cilacap', 'nama_provinsi' => 'Jawa Tengah']);

        $data = collect($this->get('/pbb/kabupaten', ['X-Requested-With' => 'XMLHttpRequest'])->json('data'))
            ->where('kode_kabupaten', '98.98');

        $this->assertCount(1, $data);
        $this->assertSame(3, $data->first()['jumlah']);
    }

    /**
     * Total kolom jumlah sama dengan jumlah desa PBB, dan nama wilayah diambil dari referensi kode.
     *
     * @return void
     */
    public function test_total_jumlah_sama_dengan_jumlah_desa_dan_nama_mengikuti_referensi_kode()
    {
        $this->actingAs(User::factory()->create());

        Region::withTrashed()->updateOrCreate(['region_code' => '98'], ['region_name' => 'Jawa Tengah', 'parent_code' => '0', 'deleted_at' => null]);
        Region::withTrashed()->updateOrCreate(['region_code' => '98.98'], ['region_name' => 'Purbalingga', 'parent_code' => '98', 'deleted_at' => null]);
        Region::withTrashed()->updateOrCreate(['region_code' => '97'], ['region_name' => 'Aceh', 'parent_code' => '0', 'deleted_at' => null]);
        Region::withTrashed()->updateOrCreate(['region_code' => '97.97'], ['region_name' => 'Aceh Tengah', 'parent_code' => '97', 'deleted_at' => null]);

        // Nama salah tercatat sebagai Purbalingga pada kode 11.10
        Pbb::factory()->create(['kode_desa' => '98.98.01.0001', 'kode_kabupaten' => '98.98', 'kode_provinsi' => '98', 'nama_kabupaten' => 'Purbalingga', 'nama_provinsi' => 'Jawa Tengah']);
        Pbb::factory()->create(['kode_desa' => '98.98.02.0001', 'kode_kabupaten' => '98.98', 'kode_provinsi' => '98', 'nama_kabupaten' => 'Purbalingga', 'nama_provinsi' => 'Jawa Tengah']);
        Pbb::factory()->create(['kode_desa' => '97.97.01.0001', 'kode_kabupaten' => '97.97', 'kode_provinsi' => '97', 'nama_kabupaten' => 'Purbalingga', 'nama_provinsi' => 'Jawa Tengah']);
        Pbb::factory()->create(['kode_desa' => '97.97.02.0001', 'kode_kabupaten' => '97.97', 'kode_provinsi' => '97', 'nama_kabupaten' => 'Aceh Tengah', 'nama_provinsi' => 'Aceh']);

        $data = collect($this->get('/pbb/kabupaten', ['X-Requested-With' => 'XMLHttpRequest'])->json('data'))
            ->whereIn('kode_kabupaten', ['97.97', '98.98']);

        $this->assertCount(2, $data);
        $this->assertSame(4, $data->sum('jumlah'));

        $aceh = $data->firstWhere('kode_kabupaten', '97.97');
        $this->assertSame('Aceh Tengah', $aceh['nama_kabupaten']);
        $this->assertSame('Aceh', $aceh['nama_provinsi']);
        $this->assertSame(2, $aceh['jumlah']);

        $purbalingga = $data->firstWhere('kode_kabupaten', '98.98');
        $this->assertSame('Purbalingga', $purbalingga['nama_kabupaten']);
        $this->assertSame(2, $purbalingga['jumlah']);
    }

    /**
     * Jika provinsi kabupaten tidak ada di referensi, nama provinsi dari data PBB tetap dipakai.
     *
     * @return void
     */
    public function test_nama_provinsi_dari_pbb_dipakai_jika_referensi_provinsi_tidak_ada()
    {
        $this->actingAs(User::factory()->create());

        Region::withTrashed()->updateOrCreate(['region_code' => '96.96'], ['region_name' => 'Kabupaten Uji', 'parent_code' => '96.9', 'deleted_at' => null]);
        Pbb::factory()->create(['kode_desa' => '96.96.01.0001', 'kode_kabupaten' => '96.96', 'kode_provinsi' => '96', 'nama_kabupaten' => 'Kabupaten Uji', 'nama_provinsi' => 'Provinsi Uji']);

        $data = collect($this->get('/pbb/kabupaten', ['X-Requested-With' => 'XMLHttpRequest'])->json('data'))
            ->firstWhere('kode_kabupaten', '96.96');

        $this->assertSame('Kabupaten Uji', $data['nama_kabupaten']);
        $this->assertSame('Provinsi Uji', $data['nama_provinsi']);
    }

    /**
     * Kolom jumlah mengikuti filter versi, sehingga cocok dengan data yang tampil.
     *
     * @return void
     */
    public function test_jumlah_mengikuti_filter_versi()
    {
        $this->actingAs(User::factory()->create());

        Pbb::factory()->create(['kode_desa' => '95.95.01.0001', 'kode_kabupaten' => '95.95', 'kode_provinsi' => '95', 'versi' => '2612.0.0']);
        Pbb::factory()->create(['kode_desa' => '95.95.02.0001', 'kode_kabupaten' => '95.95', 'kode_provinsi' => '95', 'versi' => '2612.0.0']);
        Pbb::factory()->create(['kode_desa' => '95.95.03.0001', 'kode_kabupaten' => '95.95', 'kode_provinsi' => '95', 'versi' => '2511.0.0']);

        $data = collect($this->get('/pbb/kabupaten?versi_opendk=2612', ['X-Requested-With' => 'XMLHttpRequest'])->json('data'))
            ->firstWhere('kode_kabupaten', '95.95');

        $this->assertSame(2, $data['jumlah']);
    }

    /**
     * Paging server-side bekerja: jumlah baris per halaman dan total mengikuti jumlah kode kabupaten.
     *
     * @return void
     */
    public function test_paging_server_side_mengembalikan_total_kode_kabupaten()
    {
        $this->actingAs(User::factory()->create());

        Pbb::factory()->create(['kode_desa' => '94.94.01.0001', 'kode_kabupaten' => '94.94', 'kode_provinsi' => '94']);
        Pbb::factory()->create(['kode_desa' => '94.93.01.0001', 'kode_kabupaten' => '94.93', 'kode_provinsi' => '94']);

        $json = $this->get('/pbb/kabupaten?draw=1&start=0&length=1', ['X-Requested-With' => 'XMLHttpRequest'])->json();

        $this->assertCount(1, $json['data']);
        $this->assertGreaterThanOrEqual(2, $json['recordsTotal']);
        $this->assertSame($json['recordsTotal'], $json['recordsFiltered']);
    }

    /**
     * Total kolom jumlah di rekap kabupaten dan rekap versi sama, dan sama dengan total di rekap kecamatan dan jumlah desa PBB.
     *
     * @return void
     */
    public function test_total_jumlah_kabupaten_sama_dengan_total_versi_dan_jumlah_desa()
    {
        $this->actingAs(User::factory()->create());

        // Kode kabupaten yang sama tercatat dengan dua nama, dan beberapa versi
        Pbb::factory()->create(['kode_desa' => '93.93.01.0001', 'kode_kabupaten' => '93.93', 'kode_provinsi' => '93', 'nama_kabupaten' => 'Purbalingga', 'versi' => '2612.0.0']);
        Pbb::factory()->create(['kode_desa' => '93.93.02.0001', 'kode_kabupaten' => '93.93', 'kode_provinsi' => '93', 'nama_kabupaten' => 'Cilacap', 'versi' => '2612.0.0']);
        Pbb::factory()->create(['kode_desa' => '93.93.03.0001', 'kode_kabupaten' => '93.93', 'kode_provinsi' => '93', 'nama_kabupaten' => 'Cilacap', 'versi' => '2511.0.0']);
        Pbb::factory()->create(['kode_desa' => '92.92.01.0001', 'kode_kabupaten' => '92.92', 'kode_provinsi' => '92', 'nama_kabupaten' => 'Purbalingga', 'versi' => '2511.0.0']);

        $totalKabupaten = collect($this->get('/pbb/kabupaten', ['X-Requested-With' => 'XMLHttpRequest'])->json('data'))->sum('jumlah');
        $totalVersi = collect($this->get('/pbb/versi', ['X-Requested-With' => 'XMLHttpRequest'])->json('data'))->sum('jumlah');

        $totalKecamatan = $this->get('/pbb/kecamatan', ['X-Requested-With' => 'XMLHttpRequest'])->json('recordsTotal');

        $this->assertSame(Pbb::count(), $totalKabupaten);
        $this->assertSame(Pbb::count(), $totalVersi);
        $this->assertSame($totalKecamatan, $totalKabupaten);
        $this->assertSame($totalVersi, $totalKabupaten);
    }

    /**
     * Satu kode kabupaten yang tercatat dengan dua kode provinsi tetap dihitung satu kali.
     *
     * @return void
     */
    public function test_kode_kabupaten_dengan_dua_kode_provinsi_tetap_dihitung_sekali()
    {
        $this->actingAs(User::factory()->create());

        Pbb::factory()->create(['kode_desa' => '91.91.01.0001', 'kode_kabupaten' => '91.91', 'kode_provinsi' => '91']);
        Pbb::factory()->create(['kode_desa' => '91.91.02.0001', 'kode_kabupaten' => '91.91', 'kode_provinsi' => '90']);

        $totalKabupaten = collect($this->get('/pbb/kabupaten', ['X-Requested-With' => 'XMLHttpRequest'])->json('data'))
            ->where('kode_kabupaten', '91.91')
            ->sum('jumlah');

        $this->assertSame(2, $totalKabupaten);
    }
}
