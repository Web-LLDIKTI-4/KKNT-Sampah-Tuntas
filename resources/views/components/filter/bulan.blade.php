@props(['options' => [], 'target' => '#dataTable', 'id' => 'filterBulan'])
{{-- Filter bulan tabel; ikut terkirim ke ajax & export (datatables-global.js). Kosong = semua bulan --}}
<div class="col-12 col-md-4 col-lg-3">
    <label for="{{ $id }}" class="form-label small mb-1">Bulan</label>
    <select id="{{ $id }}" class="form-select form-select-sm" data-no-search
        data-table-filter="{{ \App\Support\BulanFilter::PARAM }}" data-table-target="{{ $target }}">
        <option value="">{{ \App\Support\BulanFilter::SEMUA_LABEL }}</option>
        @foreach ($options as $value => $label)
            <option value="{{ $value }}">{{ $label }}</option>
        @endforeach
    </select>
</div>
