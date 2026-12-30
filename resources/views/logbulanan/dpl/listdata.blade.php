@extends('layouts.app')
@section('title', 'Log Bulanan Mahasiswa')
@section('container')
<x-page-header title="Log Bulanan Mahasiswa" subtitle="Data {{ request()->route('email') }}" />

<div class="card">
    <div class="card-body">
        <div class="row">
            <div class="col-12 table-responsive">
                <x-datatable id="dataTable">
                    <x-slot:thead>
                        <tr>
                            <th width="1" class="text-center">No</th>
                            <th class="text-center">Bulan</th>
                            <th class="text-center">Deskripsi</th>
                            <th class="text-center">Nilai</th>
                            <th class="text-center">Catatan Hasil Verifikasi</th>
                        </tr>
                    </x-slot:thead>
                </x-datatable>
            </div>
            <hr>
        </div>
        <x-button.export url="{{ url('admlogbulanan/export/' . request()->route('email')) }}" />
    </div>
</div>

<script type="text/javascript">
  $(function () {
    // Form penilaian di modal: tutup setelah tersimpan (tabel dimuat ulang oleh crud.js)
    $(document).on('ajax-form:saved', '#form-simpan', function () {
        $('#modalku').modal('hide');
    });
    var table = $('#dataTable').DataTable({
        searching: true,
        lengthChange: true,
        processing: true,
        serverSide: true,
        searchDelay: 500,
        ajax: "{{ route('admlogbulanan.listdataserver', request()->route('email')) }}",
        language: {
            search: "",
            searchPlaceholder: "Cari...",
            zeroRecords: "Tidak ada data yang tersedia",
            infoEmpty: "Tidak ada data yang ditemukan",
        },
        columns: [
            {data: 'DT_RowIndex', name: 'DT_RowIndex', className: 'text-center', orderable: false, searchable: false},
            {data: 'nama_bulan', name: 'nama_bulan', className: 'text-center'},
            {
                data: 'deskripsi',
                name: 'deskripsi',
                className: 'text-wrap',
                render: function (data, type, row) {
                    // Ambil teks lewat DOMParser (inert), lalu escape ulang saat dirender
                    var strippedText = new DOMParser().parseFromString(data || '', 'text/html').body.textContent || '';
                    return $('<div></div>').text(strippedText).html();
                }
            },
            {data: 'action', name: 'action', className: 'text-center', orderable: false, searchable: false},
            {data: 'hasil_verifikasi', name: 'hasil_verifikasi', className: 'text-wrap text-break', defaultContent: '-'},
        ],
        layout: {
            top1: {
                searchPanes: {
                    viewTotal: true
                }
            }
        }
    });
  });
</script>
@stop