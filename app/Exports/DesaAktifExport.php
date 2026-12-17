<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;

class DesaAktifExport implements FromCollection, ShouldAutoSize, WithHeadings, WithStrictNullComparison
{
    protected $data;

    public function __construct(Collection $data)
    {
        $this->data = $data;
    }

    public function collection(): Collection
    {
        // Kolom disusun sama dengan tabel Desa Aktif di laporan/desa_aktif.blade.php.
        return $this->data->values()->map(function ($item, $index) {
            return [
                $index + 1,
                $item->nama_desa,
                $item->akses_count,
                $item->akses_count,
                $item->jml_surat_tte,
                $item->jml_mandiri,
                $item->jml_artikel,
                '-', // Sama dengan tabel: kolom mutasi penduduk tidak tersedia di query
                $item->jml_dokumen,
                $item->tgl_akses ?? '-',
            ];
        });
    }

    public function headings(): array
    {
        return [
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
    }
}
