@extends('layouts.index')

@section('title', 'Riwayat Data Desa')

@section('content_header')
    <h1>Desa<small class="font-weight-light ml-1 text-md">Riwayat Perubahan</small></h1>
@stop

@section('content')
    <div class="row">
        <div class="col-lg-12">
            <div class="card card-outline card-primary">
                <div class="card-header">
                    <div class="float-left">
                        <a href="{{ route('desa.index') }}" class="btn btn-sm btn-secondary"><i class="fas fa-arrow-circle-left"></i>
                            Kembali Ke Daftar Desa</a>
                    </div>
                </div>
                <div class="card-body">
                    <dl class="row mb-3">
                        <dt class="col-sm-3">Kode Desa</dt>
                        <dd class="col-sm-9"><code>{{ $desa->kode_desa }}</code></dd>
                        <dt class="col-sm-3">Nama Desa Saat Ini</dt>
                        <dd class="col-sm-9">{{ $desa->nama_desa_baru ?? $desa->nama_desa }}</dd>
                        <dt class="col-sm-3">Kecamatan / Kabupaten</dt>
                        <dd class="col-sm-9">{{ $desa->nama_kecamatan }} / {{ $desa->nama_kabupaten }}</dd>
                    </dl>

                    <div class="table-responsive">
                        <table class="table table-bordered table-striped">
                            <thead>
                                <tr>
                                    <th style="width: 40px">No</th>
                                    <th>Aksi</th>
                                    <th>Nama Lama</th>
                                    <th>Nama Baru</th>
                                    <th>Kode Desa</th>
                                    <th>Pengubah</th>
                                    <th>Waktu</th>
                                    <th>Dasar Hukum</th>
                                    <th>Lampiran</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($riwayat as $item)
                                    <tr>
                                        <td>{{ $loop->iteration }}</td>
                                        <td>{{ $item->aksi === 'tambah' ? 'Tambah' : 'Ubah' }}</td>
                                        <td>{{ $item->nama_lama ?? '-' }}</td>
                                        <td>{{ $item->nama_baru }}</td>
                                        <td><code>{{ $item->kode_desa_baru }}</code>
                                            @if ($item->kode_desa_lama && $item->kode_desa_lama !== $item->kode_desa_baru)
                                                <br><small class="text-muted">dari <code>{{ $item->kode_desa_lama }}</code></small>
                                            @endif
                                        </td>
                                        <td>{{ $item->creator?->name ?? '-' }}</td>
                                        <td>{{ $item->created_at?->format('d-m-Y H:i') ?? '-' }}</td>
                                        <td>
                                            {{ trim(implode(' ', array_filter([$item->jenis_peraturan, $item->nomor_peraturan]))) ?: '-' }}
                                            @if ($item->tanggal_peraturan)
                                                <br><small class="text-muted">{{ $item->tanggal_peraturan->format('d-m-Y') }}</small>
                                            @endif
                                            @if ($item->keterangan_peraturan)
                                                <br><small>{{ $item->keterangan_peraturan }}</small>
                                            @endif
                                        </td>
                                        <td>
                                            @if ($item->berkas_path)
                                                <a href="{{ route('desa.riwayat.berkas', [$desa->id, $item->id]) }}" class="btn btn-sm btn-outline-primary">
                                                    <i class="fas fa-download"></i> {{ $item->berkas_nama_asli }}
                                                </a>
                                            @else
                                                <span class="text-muted">-</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="9" class="text-center text-muted">Belum ada riwayat perubahan untuk desa ini.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
