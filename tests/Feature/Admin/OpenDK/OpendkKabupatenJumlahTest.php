<?php

namespace Tests\Feature\Admin\OpenDK;

use App\Models\Opendk;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class OpendkKabupatenJumlahTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Satu kode kabupaten dengan dua ejaan nama tidak boleh muncul dua kali,
     * dan jumlah kecamatan tidak boleh dihitung ulang per baris ganda.
     */
    public function test_kode_kabupaten_yang_sama_hanya_muncul_sekali_dengan_jumlah_benar()
    {
        // Kode acak agar tidak bentrok dengan data awal di database (CI maupun lokal)
        $unik = strtoupper(Str::random(8));
        $kodeProvinsi = 'P'.$unik;
        $kodeKabupaten = 'K'.$unik;

        $this->buatKecamatan('KEC1'.$unik, $kodeKabupaten, $kodeProvinsi, 'KAB. CONTOH', 'PROV CONTOH');
        $this->buatKecamatan('KEC2'.$unik, $kodeKabupaten, $kodeProvinsi, 'KAB. CONTOH', 'PROV CONTOH');
        $this->buatKecamatan('KEC3'.$unik, $kodeKabupaten, $kodeProvinsi, 'CONTOH', 'PROVINSI CONTOH');

        $response = $this->actingAs(User::factory()->create())
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson('/opendk/kabupaten');

        $response->assertStatus(200);

        $baris = collect($response->json('data'))->where('kode_kabupaten', $kodeKabupaten);
        $this->assertCount(1, $baris, 'Kode kabupaten yang sama muncul lebih dari sekali');
        $this->assertEquals(3, (int) $baris->first()['jumlah']);
    }

    /**
     * Jumlah mengikuti filter versi, dan nilai filter yang berbahaya tidak
     * mengubah query (parameter diikat, bukan disisipkan ke SQL).
     */
    public function test_jumlah_mengikuti_filter_versi_dan_aman_dari_injeksi()
    {
        $unik = strtoupper(Str::random(8));
        $kodeProvinsi = 'P'.$unik;
        $kodeKabupaten = 'K'.$unik;

        // versi "12345" menghasilkan kode versi "2345"; "99999" menghasilkan "9999"
        $this->buatKecamatan('KEC1'.$unik, $kodeKabupaten, $kodeProvinsi, 'KAB. CONTOH', 'PROV CONTOH', '12345');
        $this->buatKecamatan('KEC2'.$unik, $kodeKabupaten, $kodeProvinsi, 'KAB. CONTOH', 'PROV CONTOH', '12345');
        $this->buatKecamatan('KEC3'.$unik, $kodeKabupaten, $kodeProvinsi, 'KAB. CONTOH', 'PROV CONTOH', '99999');

        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson('/opendk/kabupaten?versi_opendk=2345');
        $response->assertStatus(200);
        $baris = collect($response->json('data'))->where('kode_kabupaten', $kodeKabupaten);
        $this->assertEquals(2, (int) $baris->first()['jumlah']);

        $injeksi = $this->actingAs($user)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson('/opendk/kabupaten?versi_opendk='.urlencode("x' OR '1'='1"));
        $injeksi->assertStatus(200);
        $this->assertCount(0, collect($injeksi->json('data'))->where('kode_kabupaten', $kodeKabupaten));
    }

    /**
     * Paging dan pencarian server-side menghitung per kabupaten (bukan per kecamatan).
     */
    public function test_paging_dan_pencarian_server_side_menghitung_per_kabupaten()
    {
        $unik = strtoupper(Str::random(8));
        $kodeProvinsi = 'P'.$unik;
        $kodeKabupaten = 'K'.$unik;

        $this->buatKecamatan('KEC1'.$unik, $kodeKabupaten, $kodeProvinsi, 'KAB. CONTOH', 'PROV CONTOH');
        $this->buatKecamatan('KEC2'.$unik, $kodeKabupaten, $kodeProvinsi, 'KAB. CONTOH', 'PROV CONTOH');

        $response = $this->actingAs(User::factory()->create())
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson('/opendk/kabupaten?'.http_build_query([
                'draw' => 1,
                'start' => 0,
                'length' => 10,
                'columns' => [
                    ['data' => 'kode_kabupaten', 'name' => 'kode_kabupaten', 'searchable' => 'true', 'orderable' => 'false'],
                    ['data' => 'nama_kabupaten', 'name' => 'nama_kabupaten', 'searchable' => 'true', 'orderable' => 'false'],
                ],
                'search' => ['value' => $kodeKabupaten, 'regex' => 'false'],
            ]));

        $response->assertStatus(200);
        $this->assertEquals(1, $response->json('recordsFiltered'));
        $baris = collect($response->json('data'));
        $this->assertCount(1, $baris);
        $this->assertEquals(2, (int) $baris->first()['jumlah']);
    }

    /**
     * Halaman dashboard (index) dan halaman kabupaten tetap dapat dirender setelah
     * total widget digabung menjadi satu query agregat.
     */
    public function test_halaman_dashboard_dan_kabupaten_dapat_dirender()
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/opendk')->assertStatus(200);
        $this->actingAs($user)->get('/opendk/kabupaten')->assertStatus(200);
    }

    private function buatKecamatan(string $kodeKecamatan, string $kodeKabupaten, string $kodeProvinsi, string $namaKabupaten, string $namaProvinsi, string $versi = '1.0.0'): void
    {
        Opendk::create([
            'kode_kecamatan' => $kodeKecamatan,
            'kode_kabupaten' => $kodeKabupaten,
            'kode_provinsi' => $kodeProvinsi,
            'nama_kecamatan' => 'KEC '.$kodeKecamatan,
            'nama_kabupaten' => $namaKabupaten,
            'nama_provinsi' => $namaProvinsi,
            'url' => 'contoh-'.$kodeKecamatan.'.example.test',
            'versi' => $versi,
        ]);
    }
}
