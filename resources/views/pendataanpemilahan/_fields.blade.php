@php
    $data ??= null;
    $minTanggal ??= null;
    $nilai = fn (string $kolom) => $data ? $data->$kolom : '';
    $wajib = '<span class="text-danger">*</span>';
@endphp
@if($withTanggal ?? true)
<div class="form-group form-floating form-floating-outline mb-6">
    <input type="date" name="tanggal" class="form-control form-control-sm" required @if($minTanggal) min="{{ $minTanggal }}" @endif max="{{ date('Y-m-d') }}" value="{{ $nilai('tanggal') }}">
    <label>Tanggal {!! $wajib !!}</label>
    <span id="tanggal_error" class="text-danger"></span>
</div>
@endif
<h6 class="mb-4">Data Rumah Tangga</h6>
<div class="form-group form-floating form-floating-outline mb-6">
    <input type="text" name="nama_kepala_keluarga" class="form-control form-control-sm" required maxlength="150" value="{{ $nilai('nama_kepala_keluarga') }}">
    <label>Nama Kepala Keluarga {!! $wajib !!}</label>
    <span id="nama_kepala_keluarga_error" class="text-danger"></span>
</div>
<div class="form-group form-floating form-floating-outline mb-6">
    <input type="number" name="jumlah_anggota_keluarga" class="form-control form-control-sm" required min="1" step="1" inputmode="numeric" value="{{ $nilai('jumlah_anggota_keluarga') }}">
    <label>Jumlah Anggota Keluarga {!! $wajib !!}</label>
    <span id="jumlah_anggota_keluarga_error" class="text-danger"></span>
</div>
<div class="form-group form-floating form-floating-outline mb-6">
    <input type="text" name="alamat_rumah" class="form-control form-control-sm" required maxlength="255" value="{{ $nilai('alamat_rumah') }}">
    <label>Alamat Rumah {!! $wajib !!}</label>
    <span id="alamat_rumah_error" class="text-danger"></span>
</div>
<div class="row">
    <div class="form-group form-floating form-floating-outline mb-6 col">
        <input type="text" name="rt" class="form-control form-control-sm" required inputmode="numeric" maxlength="3" minlength="3" pattern="\d{3}" placeholder="001" title="3 digit angka, contoh 001" value="{{ $nilai('rt') }}">
        <label>RT {!! $wajib !!}</label>
        <span id="rt_error" class="text-danger"></span>
    </div>
    <div class="form-group form-floating form-floating-outline mb-6 col">
        <input type="text" name="rw" class="form-control form-control-sm" required inputmode="numeric" maxlength="3" minlength="3" pattern="\d{3}" placeholder="001" title="3 digit angka, contoh 001" value="{{ $nilai('rw') }}">
        <label>RW {!! $wajib !!}</label>
        <span id="rw_error" class="text-danger"></span>
    </div>
</div>
<fieldset class="mb-6">
    <legend class="form-label fs-6 mb-2">Apakah rumah sudah menerapkan pemilahan sampah? {!! $wajib !!}</legend>
    @php($memilah = $data ? (int) $data->memilah : null)
    <div class="form-check form-check-inline">
        <input class="form-check-input" type="radio" name="memilah" id="memilah-ya" value="1" required @checked($memilah === 1)>
        <label class="form-check-label" for="memilah-ya">Ya</label>
    </div>
    <div class="form-check form-check-inline">
        <input class="form-check-input" type="radio" name="memilah" id="memilah-tidak" value="0" @checked($memilah === 0)>
        <label class="form-check-label" for="memilah-tidak">Tidak</label>
    </div>
    <div><span id="memilah_error" class="text-danger"></span></div>
</fieldset>
<h6 class="mb-4">Timbulan Sampah (kg)</h6>
<div class="alert alert-warning text-body mb-6" role="note">
    <strong>Isi dalam kilogram (kg), bukan gram.</strong>
    Contoh: 750 gram ditulis <strong>0,75</strong> dan 439 gram ditulis <strong>0,439</strong>.
</div>
<div class="mb-6">
    <div class="form-group form-floating form-floating-outline">
        <x-input-desimal name="organik_kg" id="sampah-organik" :desimal="\App\Services\LogHarianService::DESIMAL_BERAT" required maxlength="8" value="{{ $nilai('organik_kg') }}" />
        <label for="sampah-organik">Organik Terkelola (kg) {!! $wajib !!}</label>
    </div>
    <span id="organik_kg_error" class="text-danger"></span>
    <span>Dikomposkan (loseda, dikubur langsung ke tanah, bata terawang, komposter, biopori, dll), Maggot BSF, Digunakan sebagai pakan ternak/ikan, Diserahkan ke fasilitas pengolahan sampah (TPS 3R, TPST, POO, dll)</span>
</div>
<div class="mb-6">
    <div class="form-group form-floating form-floating-outline">
        <x-input-desimal name="anorganik_kg" id="sampah-anorganik" :desimal="\App\Services\LogHarianService::DESIMAL_BERAT" required maxlength="8" value="{{ $nilai('anorganik_kg') }}" />
        <label for="sampah-anorganik">Anorganik Terkelola (kg) {!! $wajib !!}</label>
    </div>
    <span id="anorganik_kg_error" class="text-danger"></span>
    <span>Ditabung ke bank sampah Dijual/Diambil ke pengepul/pemulung, Disedekahkan ke pemulung, Didaur ulang secara mandiri, dan/atau Diserahkan ke fasilitas pengolahan sampah (TPS 3R, TPST, Pusat Daur Ulang, Insinerator, Motah, Nawasena, dll.)</span>
</div>
<div class="mb-6">
    <div class="form-group form-floating form-floating-outline">
        <x-input-desimal name="residu_kg" id="sampah-residu" :desimal="\App\Services\LogHarianService::DESIMAL_BERAT" required maxlength="8" value="{{ $nilai('residu_kg') }}" />
        <label for="sampah-residu">Residu (kg) {!! $wajib !!}</label>
    </div>
    <span id="residu_kg_error" class="text-danger"></span>
    <span>Diangkut oleh petugas tanpa pemilihan, Diangkut ke TPS, Dibakar secara terbuka; Dibuang ke sungai, Dibuang ke jalan, lahan kosong, kuburan, dll.</span>
</div>
