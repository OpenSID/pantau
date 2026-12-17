{{-- Isian dasar hukum / lampiran. Variabel: $wajibLampiran (bool) --}}
<hr>
<div class="row">
    <label class="control-label col-sm-12">Dasar Hukum <small class="text-muted">(untuk riwayat perubahan)</small></label>
    <div class="col-6 form-group">
        <label for="jenis_peraturan" class="small">Jenis Peraturan</label>
        <input id="jenis_peraturan" name="jenis_peraturan" class="form-control" maxlength="100"
            value="{{ old('jenis_peraturan') }}" placeholder="contoh: Permendagri / Perbup" />
    </div>
    <div class="col-6 form-group">
        <label for="nomor_peraturan" class="small">Nomor Peraturan</label>
        <input id="nomor_peraturan" name="nomor_peraturan" class="form-control" maxlength="100"
            value="{{ old('nomor_peraturan') }}" />
    </div>
    <div class="col-6 form-group">
        <label for="tanggal_peraturan" class="small">Tanggal Peraturan</label>
        <input id="tanggal_peraturan" name="tanggal_peraturan" type="date" class="form-control"
            value="{{ old('tanggal_peraturan') }}" />
    </div>
    <div class="col-12 form-group">
        <label for="keterangan_peraturan" class="small">Keterangan Peraturan</label>
        <textarea id="keterangan_peraturan" name="keterangan_peraturan" class="form-control" maxlength="1000" rows="3">{{ old('keterangan_peraturan') }}</textarea>
    </div>
    <div class="col-12 form-group">
        <label for="lampiran" class="small">
            Berkas Lampiran
            @if ($wajibLampiran)
                <span class="required">*</span> <small class="text-muted">wajib jika nama desa diubah</small>
            @else
                <small class="text-muted">(opsional)</small>
            @endif
        </label>
        <input id="lampiran" name="lampiran" type="file" class="form-control-file"
            accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" />
        <small class="form-text text-muted">PDF, JPG, atau PNG. Maksimal 5 MB.</small>
    </div>
</div>
