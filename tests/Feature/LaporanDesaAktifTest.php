<?php

namespace Tests\Feature;

use App\Exports\DesaAktifExport;
use App\Models\Akses;
use App\Models\Desa;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LaporanDesaAktifTest extends TestCase
{
    use DatabaseTransactions;

    protected $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'email_verified_at' => now(),
        ]);
    }

    public function test_laporan_desa_aktif_page_loads()
    {
        $response = $this->actingAs($this->user)
            ->get('/laporan/desa-aktif');

        $response->assertStatus(200);
        $response->assertViewIs('laporan.desa_aktif');
    }

    public function test_laporan_desa_aktif_ajax_returns_datatable_json()
    {
        $response = $this->actingAs($this->user)
            ->get('/laporan/desa-aktif?length=999', [
                'X-Requested-With' => 'XMLHttpRequest',
            ]);

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'draw',
            'recordsTotal',
            'recordsFiltered',
            'data',
        ]);
    }

    public function test_active_desa_is_included_in_response()
    {
        // Create active desa (within 7 days)
        $desa = Desa::factory()->create([
            'nama_desa' => 'DesaTestAktif_' . uniqid(),
            'updated_at' => now()->subDays(3),
            'tgl_akses_lokal' => now()->subDays(3),
        ]);

        $response = $this->actingAs($this->user)
            ->get('/laporan/desa-aktif?length=999', [
                'X-Requested-With' => 'XMLHttpRequest',
            ]);

        $response->assertStatus(200);
        $data = $response->json('data');

        $names = collect($data)->pluck('nama_desa')->toArray();
        $this->assertContains($desa->nama_desa, $names);

        $desaData = collect($data)->firstWhere('nama_desa', $desa->nama_desa);
        $this->assertNotNull($desaData);
        $this->assertArrayHasKey('tgl_akses', $desaData);
        $this->assertEquals(now()->subDays(3)->format('Y-m-d'), $desaData['tgl_akses']);
    }

    public function test_inactive_desa_is_excluded_from_response()
    {
        // Create inactive desa (di luar 30 hari kalender)
        $desa = Desa::factory()->create([
            'nama_desa' => 'DesaTestInaktif_' . uniqid(),
            'updated_at' => now()->subDays(35),
            // Factory mengisi tgl_akses_hosting acak (1 tahun terakhir); set eksplisit supaya tidak ikut menjadi "akses terbaru"
            'tgl_akses_lokal' => now()->subDays(35),
            'tgl_akses_hosting' => now()->subDays(35),
        ]);

        $response = $this->actingAs($this->user)
            ->get('/laporan/desa-aktif?length=999', [
                'X-Requested-With' => 'XMLHttpRequest',
            ]);

        $response->assertStatus(200);
        $data = $response->json('data');

        $names = collect($data)->pluck('nama_desa')->toArray();
        $this->assertNotContains($desa->nama_desa, $names);
    }

    public function test_akses_count_is_present_in_response()
    {
        $desa = Desa::factory()->create([
            'nama_desa' => 'DesaAksesCount_' . uniqid(),
            'updated_at' => now(),
            'tgl_akses_lokal' => now()->subDays(3),
        ]);

        // Create recent akses records (within 30 days)
        Akses::factory()->count(3)->create([
            'desa_id' => $desa->id,
            'created_at' => now()->subDays(5),
        ]);

        // Create old akses records (older than 30 days, should NOT be counted)
        Akses::factory()->count(2)->create([
            'desa_id' => $desa->id,
            'created_at' => now()->subDays(45),
        ]);

        $response = $this->actingAs($this->user)
            ->get('/laporan/desa-aktif?length=999', [
                'X-Requested-With' => 'XMLHttpRequest',
            ]);

        $response->assertStatus(200);
        $data = $response->json('data');

        $desaData = collect($data)->firstWhere('nama_desa', $desa->nama_desa);
        $this->assertNotNull($desaData, 'Test desa should be in response');
        $this->assertEquals(3, $desaData['akses_count'], 'Only recent akses should be counted');
    }

    public function test_filter_by_provinsi_works()
    {
        $uniqueSuffix = uniqid();

        $desaJawa = Desa::factory()->create([
            'nama_desa' => 'DesaJawa_' . $uniqueSuffix,
            'kode_provinsi' => '99',
            'updated_at' => now(),
            'tgl_akses_lokal' => now()->subDays(3),
        ]);

        $desaSumatra = Desa::factory()->create([
            'nama_desa' => 'DesaSumatra_' . $uniqueSuffix,
            'kode_provinsi' => '98',
            'updated_at' => now(),
            'tgl_akses_lokal' => now()->subDays(3),
        ]);

        $response = $this->actingAs($this->user)
            ->get('/laporan/desa-aktif?kode_provinsi=99&length=999', [
                'X-Requested-With' => 'XMLHttpRequest',
            ]);

        $response->assertStatus(200);
        $data = $response->json('data');

        $names = collect($data)->pluck('nama_desa')->toArray();
        $this->assertContains($desaJawa->nama_desa, $names);
        $this->assertNotContains($desaSumatra->nama_desa, $names);
    }

    /**
     * Ambil daftar nama desa dari endpoint DataTables Desa Aktif.
     */
    private function namaDesaAktif(string $query = ''): array
    {
        $response = $this->actingAs($this->user)
            ->get('/laporan/desa-aktif?length=-1' . ($query ? '&' . $query : ''), [
                'X-Requested-With' => 'XMLHttpRequest',
            ]);

        $response->assertStatus(200);

        return collect($response->json('data'))->pluck('nama_desa')->toArray();
    }

    /**
     * Regresi #745: desa yang diakses 8-29 hari lalu dulu tidak tampil (batas 7 hari).
     */
    public function test_desa_diakses_10_hari_lalu_termasuk_aktif()
    {
        $desa = Desa::factory()->create([
            'nama_desa' => 'Desa10Hari_' . uniqid(),
            'tgl_akses_lokal' => now()->subDays(10),
            'tgl_akses_hosting' => null,
        ]);

        $this->assertContains($desa->nama_desa, $this->namaDesaAktif());
    }

    /**
     * Batas hari: hari ke-29 masuk, hari ke-30 keluar.
     * Jam 12:00 dipakai agar tahan selisih zona waktu PHP vs MySQL (DATE(now()) dihitung MySQL).
     */
    public function test_batas_hari_ke_29_masuk_dan_hari_ke_30_keluar()
    {
        $suffix = uniqid();

        // Tanggal patokan diambil dari MySQL (DATE(now()) di sisi DB), bukan dari PHP,
        // karena zona waktu PHP dan MySQL bisa berbeda satu hari di sekitar tengah malam.
        $hariIniDb = Carbon::parse(DB::selectOne('SELECT DATE(now()) AS tgl')->tgl);

        $desaHari29 = Desa::factory()->create([
            'nama_desa' => 'DesaHari29_' . $suffix,
            'tgl_akses_lokal' => null,
            'tgl_akses_hosting' => $hariIniDb->copy()->subDays(29)->setTime(12, 0),
        ]);

        $desaHari30 = Desa::factory()->create([
            'nama_desa' => 'DesaHari30_' . $suffix,
            'tgl_akses_lokal' => null,
            'tgl_akses_hosting' => $hariIniDb->copy()->subDays(30)->setTime(12, 0),
        ]);

        // Tanpa filter, endpoint menampilkan semua desa; batas 1 bulan ada di akses=6.
        $names = $this->namaDesaAktif('akses=6');

        $this->assertContains($desaHari29->nama_desa, $names);
        $this->assertNotContains($desaHari30->nama_desa, $names);
    }

    /**
     * Jumlah di menu Desa Aktif sama dengan kartu "Desa Aktif" dashboard admin untuk filter yang sama.
     */
    public function test_jumlah_sama_dengan_kartu_dashboard_admin()
    {
        Desa::factory()->create(['kode_provinsi' => '99', 'tgl_akses_lokal' => now()->subDays(2)]);
        Desa::factory()->create(['kode_provinsi' => '99', 'tgl_akses_lokal' => now()->subDays(20)]);
        Desa::factory()->create(['kode_provinsi' => '99', 'tgl_akses_lokal' => now()->subDays(40)]);

        foreach (['', 'kode_provinsi=99'] as $query) {
            parse_str($query, $params);
            $this->app['request']->merge($params);

            $this->actingAs($this->user);
            $kartu = (int) Desa::jumlahDesa()->first()->aktif;

            $response = $this->get('/laporan/desa-aktif?length=-1' . ($query ? '&' . $query : ''), [
                'X-Requested-With' => 'XMLHttpRequest',
            ]);

            $response->assertStatus(200);
            $this->assertSame($kartu, (int) $response->json('recordsFiltered'), "Filter: '{$query}'");

            $this->app['request']->replace([]);
        }
    }

    public function test_filter_aktif_mingguan_hanya_7_hari()
    {
        $suffix = uniqid();

        // tgl_akses_hosting dikosongkan agar factory (acak 1 tahun terakhir) tidak membuat desa 10 hari lalu ikut masuk mingguan.
        $desa3Hari = Desa::factory()->create([
            'nama_desa' => 'DesaMingguan3_' . $suffix,
            'tgl_akses_lokal' => now()->subDays(3),
            'tgl_akses_hosting' => null,
        ]);
        $desa10Hari = Desa::factory()->create([
            'nama_desa' => 'DesaMingguan10_' . $suffix,
            'tgl_akses_lokal' => now()->subDays(10),
            'tgl_akses_hosting' => null,
        ]);

        $names = $this->namaDesaAktif('akses=4');

        $this->assertContains($desa3Hari->nama_desa, $names);
        $this->assertNotContains($desa10Hari->nama_desa, $names);
    }

    public function test_label_filter_aktif_mingguan_dan_bulanan()
    {
        $response = $this->actingAs($this->user)->get('/laporan/desa-aktif');

        $response->assertStatus(200);
        $response->assertSee('30 hari terakhir');
        $response->assertSee('Aktif Mingguan (7 hari)');
        $response->assertSee('Aktif Bulanan (30 hari)');
        $response->assertDontSee('7 Hari Terakhir');
    }

    public function test_akses_count_mengikuti_30_hari_kalender()
    {
        $desa = Desa::factory()->create([
            'nama_desa' => 'DesaAksesBatas_' . uniqid(),
            'tgl_akses_lokal' => now()->subDays(1),
        ]);

        Akses::factory()->create(['desa_id' => $desa->id, 'created_at' => now()->subDays(29)->setTime(0, 30)]);
        Akses::factory()->create(['desa_id' => $desa->id, 'created_at' => now()->subDays(30)->setTime(23, 30)]);

        $response = $this->actingAs($this->user)
            ->get('/laporan/desa-aktif?length=-1', ['X-Requested-With' => 'XMLHttpRequest']);

        $desaData = collect($response->json('data'))->firstWhere('nama_desa', $desa->nama_desa);
        $this->assertNotNull($desaData);
        $this->assertEquals(1, $desaData['akses_count']);
    }

    /**
     * Parameter DataTables yang dikirim tabel Desa Aktif saat tombol Excel diklik.
     */
    private function paramsExportExcel(string $cari = '', array $extra = []): array
    {
        $kolom = ['DT_RowIndex', 'nama_desa', 'akses_count', 'akses_count', 'jml_surat_tte', 'jml_mandiri', 'jml_artikel', 'jml_mutasi_penduduk', 'jml_dokumen', 'tgl_akses'];

        return array_merge([
            'excel' => 1,
            'columns' => collect($kolom)->values()->map(fn ($data, $i) => [
                'data' => $data,
                'name' => $data,
                'searchable' => $data === 'nama_desa' ? 'true' : 'false',
                'orderable' => $data === 'DT_RowIndex' ? 'false' : 'true',
            ])->all(),
            'search' => ['value' => $cari, 'regex' => 'false'],
            'order' => [['column' => 2, 'dir' => 'desc']],
        ], $extra);
    }

    public function test_tombol_export_excel_mengunduh_file_dengan_kolom_tabel()
    {
        Excel::fake();

        $this->actingAs($this->user)
            ->get('/laporan/desa-aktif?'.http_build_query($this->paramsExportExcel()))
            ->assertOk();

        Excel::assertDownloaded('Desa-Aktif-OpenSID.xlsx', function (DesaAktifExport $export) {
            return $export->headings() === [
                'No',
                'Desa',
                'Akses Publik selama 30 hari',
                'Akses Admin selama 30 hari',
                'Total Surat Tercetak',
                'Jumlah Pengguna Layanan Mandiri',
                'Jumlah Artikel',
                'Jumlah Mutasi Penduduk',
                'Jumlah Dokumen',
                'Akses Terakhir',
            ];
        });
    }

    public function test_export_excel_mengikuti_filter_dan_kata_kunci_cari()
    {
        Excel::fake();

        $kunci = 'ExportCari_'.uniqid();

        Desa::factory()->create([
            'nama_desa' => $kunci.'_Jawa',
            'kode_provinsi' => '99',
            'updated_at' => now(),
            'tgl_akses_lokal' => now()->subDays(3),
        ]);
        Desa::factory()->create([
            'nama_desa' => $kunci.'_Sumatra',
            'kode_provinsi' => '98',
            'updated_at' => now(),
            'tgl_akses_lokal' => now()->subDays(3),
        ]);
        Desa::factory()->create([
            'nama_desa' => 'DesaLainTanpaKunci_'.uniqid(),
            'kode_provinsi' => '99',
            'updated_at' => now(),
            'tgl_akses_lokal' => now()->subDays(3),
        ]);

        $this->actingAs($this->user)
            ->get('/laporan/desa-aktif?'.http_build_query($this->paramsExportExcel($kunci, ['kode_provinsi' => '99'])))
            ->assertOk();

        Excel::assertDownloaded('Desa-Aktif-OpenSID.xlsx', function (DesaAktifExport $export) use ($kunci) {
            $desa = $export->collection()->pluck(1)->all();

            return $desa === [$kunci.'_Jawa'];
        });
    }

    public function test_export_excel_berisi_semua_baris_bukan_hanya_satu_halaman()
    {
        Excel::fake();

        $kunci = 'ExportSemua_'.uniqid();
        foreach (range(1, 3) as $i) {
            Desa::factory()->create([
                'nama_desa' => $kunci.'_'.$i,
                'updated_at' => now(),
                'tgl_akses_lokal' => now()->subDays(3),
            ]);
        }

        // Tabel menampilkan 1 baris per halaman; export harus tetap memuat ketiganya.
        $this->actingAs($this->user)
            ->get('/laporan/desa-aktif?'.http_build_query($this->paramsExportExcel($kunci, ['length' => 1, 'start' => 0])))
            ->assertOk();

        Excel::assertDownloaded('Desa-Aktif-OpenSID.xlsx', function (DesaAktifExport $export) use ($kunci) {
            return $export->collection()->count() === 3;
        });
    }

    public function test_export_excel_menampilkan_angka_nol()
    {
        // Maatwebsite melewati nilai 0 tanpa WithStrictNullComparison; tes ini membaca isi file untuk memastikan 0 tercetak.
        $data = collect([(object) [
            'nama_desa' => 'DesaNol',
            'akses_count' => 0,
            'jml_surat_tte' => 0,
            'jml_mandiri' => 0,
            'jml_artikel' => 0,
            'jml_dokumen' => 0,
            'tgl_akses' => null,
        ]]);

        $raw = Excel::raw(new DesaAktifExport($data), \Maatwebsite\Excel\Excel::XLSX);
        $path = tempnam(sys_get_temp_dir(), 'desa-aktif').'.xlsx';
        file_put_contents($path, $raw);

        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();
        unlink($path);

        foreach (['C', 'D', 'E', 'F', 'G', 'I'] as $kolom) {
            $this->assertSame(0, $sheet->getCell($kolom.'2')->getValue(), "Kolom {$kolom} harus berisi 0");
        }
    }

    public function test_export_excel_mengikuti_urutan_tabel()
    {
        Excel::fake();

        $kunci = 'ExportUrut_'.uniqid();
        foreach (['B', 'C', 'A'] as $huruf) {
            Desa::factory()->create([
                'nama_desa' => $kunci.'_'.$huruf,
                'updated_at' => now(),
                'tgl_akses_lokal' => now()->subDays(3),
            ]);
        }

        // Kolom 1 (Desa) diurutkan naik, seperti klik header pada tabel.
        $params = $this->paramsExportExcel($kunci, ['order' => [['column' => 1, 'dir' => 'asc']]]);

        $this->actingAs($this->user)
            ->get('/laporan/desa-aktif?'.http_build_query($params))
            ->assertOk();

        Excel::assertDownloaded('Desa-Aktif-OpenSID.xlsx', function (DesaAktifExport $export) use ($kunci) {
            return $export->collection()->pluck(1)->all() === [$kunci.'_A', $kunci.'_B', $kunci.'_C'];
        });
    }

    public function test_rincian_hanya_offline_sama_dengan_kartu_dashboard()
    {
        $suffix = uniqid();

        // Offline (tanpa versi hosting), diakses lokal 10 hari lalu: masuk
        $offlineLokal = Desa::factory()->create([
            'nama_desa' => 'DesaOfflineLokal_'.$suffix,
            'versi_lokal' => '2612.0.0',
            'versi_hosting' => null,
            'tgl_akses_lokal' => now()->subDays(10),
            'tgl_akses_hosting' => null,
            'jenis' => 1,
        ]);

        // Offline, akses lokal 40 hari lalu tetapi akses hosting 3 hari lalu: tetap aktif, masuk
        $offlineHosting = Desa::factory()->create([
            'nama_desa' => 'DesaOfflineHosting_'.$suffix,
            'versi_lokal' => '2612.0.0',
            'versi_hosting' => null,
            'tgl_akses_lokal' => now()->subDays(40),
            'tgl_akses_hosting' => now()->subDays(3),
            'jenis' => 1,
        ]);

        // Offline, tidak diakses dalam 30 hari: tidak masuk
        $offlineLama = Desa::factory()->create([
            'nama_desa' => 'DesaOfflineLama_'.$suffix,
            'versi_lokal' => '2612.0.0',
            'versi_hosting' => null,
            'tgl_akses_lokal' => now()->subDays(40),
            'tgl_akses_hosting' => null,
            'jenis' => 1,
        ]);

        $kartu = (int) Desa::jumlahDesa()->first()->desa_offline;

        $response = $this->actingAs($this->user)
            ->get('/laporan/desa?status=2&akses=6&length=-1', [
                'X-Requested-With' => 'XMLHttpRequest',
            ]);

        $response->assertStatus(200);
        $this->assertSame($kartu, (int) $response->json('recordsFiltered'));

        $names = collect($response->json('data'))->pluck('nama_desa')->toArray();
        $this->assertContains($offlineLokal->nama_desa, $names);
        $this->assertContains($offlineHosting->nama_desa, $names);
        $this->assertNotContains($offlineLama->nama_desa, $names);
    }
    
    public function test_laporan_desa_aktif_ajax_bisa_diakses_dengan_method_post()
    {
        Desa::factory()->create([
            'nama_desa' => 'DesaPostAktif_'.uniqid(),
            'updated_at' => now(),
            'tgl_akses_lokal' => now()->subDays(3),
        ]);

        $response = $this->actingAs($this->user)
            ->post('/laporan/desa-aktif', ['draw' => 1, 'start' => 0, 'length' => 10, 'akses' => '4'], [
                'X-Requested-With' => 'XMLHttpRequest',
                'Accept' => 'application/json',
            ]);

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'draw',
            'recordsTotal',
            'recordsFiltered',
            'data',
        ]);
    }

    public function test_guest_tidak_bisa_mengakses_laporan_desa_aktif()
    {
        $response = $this->post('/laporan/desa-aktif', ['draw' => 1, 'start' => 0, 'length' => 10], [
            'X-Requested-With' => 'XMLHttpRequest',
            'Accept' => 'application/json',
        ]);

        $response->assertStatus(401);
    }
}
