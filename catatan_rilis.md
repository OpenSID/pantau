Di rilis v2612.0.0 berisi perbaikan yang diminta Komunitas Open Desa.

#### Penambahan Fitur

1. [#250](https://github.com/OpenSID/pantau/issues/250) Sesuaikan pendataan desa di pantau berdasarkan kode desa, jika desa ganti domain maka catat sebagai riwayat.
2. [#782](https://github.com/OpenSID/pantau/issues/782) feat(wilayah): riwayat perubahan nama desa dan lampiran dasar hukum.

#### Perbaikan Bug

1. [#729](https://github.com/OpenSID/pantau/issues/729) Perbaikan informasi rilis OpenSID umum tidak sesuai aktual.
2. [#743](https://github.com/OpenSID/pantau/issues/743) Perbaikan filter wilayah dasbor publik (kecamatan selalu 0, daftar desa tidak terfilter).
3. [#744](https://github.com/OpenSID/pantau/issues/744) Perbaikan Klik kartu Desa Aktif di dasbor publik membuka filter 7 hari padahal angka 30 hari.
4. [#742](https://github.com/OpenSID/pantau/issues/742) Batasi /laporan/desa untuk login, pakai endpoint publik whitelist, dan tanggal Akses Terakhir dari tgl_akses.
5. [#745](https://github.com/OpenSID/pantau/issues/745) Fix: Menu Desa Aktif memakai definisi "Aktif Bulanan" (30 hari) seperti kartu dashboard admin.
6. [#747](https://github.com/OpenSID/pantau/issues/747) fix: perbaiki label dan filter premium pada statistik kabupaten.
7. [#761](https://github.com/OpenSID/pantau/issues/761) Perbaiki filter wilayah gagal 401 di halaman publik
8. [#748](https://github.com/OpenSID/pantau/issues/748) Fix: satukan definisi server Online dan Offline di semua laporan.
9. [#750](https://github.com/OpenSID/pantau/issues/750) Seragamkan sumber data dan validasi peta sebaran publik dan admin.
10. [#751](https://github.com/OpenSID/pantau/issues/751) Tetapkan Lestari sebagai Tema Pro dan samakan total tema bawaan dengan kartunya.
11. [#657](https://github.com/OpenSID/pantau/issues/657) fix(laporan): desa aktif memakai POST dan wajib login.
12. [#785](https://github.com/OpenSID/pantau/issues/785) fix(opendk): jumlah kabupaten ganda dan paging server-side.
13. [#784](https://github.com/OpenSID/pantau/issues/784) fix(desa-baru): filter default 7 hari terakhir.
14. [#783](https://github.com/OpenSID/pantau/issues/783) Fix: Rincian "Desa Aktif Hanya Offline" di dasbor sama dengan angka kartu.  
15. [#786](https://github.com/OpenSID/pantau/issues/786) Fix: rekap PBB per kabupaten jumlah berlebih dan nama salah.
16. [#795](https://github.com/OpenSID/pantau/issues/795) Feat: Tambah export Excel di halaman Desa Aktif (/laporan/desa-aktif).

#### Penyesuaian Teknis

1. [#734](https://github.com/OpenSID/pantau/issues/734) Too many connections di MySQL production akibat endpoint track desa.
2. [#780](https://github.com/OpenSID/pantau/issues/780) Fix: ganti Request::get() yang deprecated dengan query() dan post().
