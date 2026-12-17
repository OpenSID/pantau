<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/**
 * Hanya membaca isi berkas impor wilayah (tanpa menyimpan) untuk memeriksa kode-kodenya
 * sebelum RegionImport dijalankan.
 */
class RegionKodeCek implements ToArray, WithHeadingRow
{
    public function array(array $array)
    {
        //
    }
}
