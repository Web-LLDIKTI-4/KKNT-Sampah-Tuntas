@extends('layouts.app')
@section('title','Laporan Akhir')
@section('container')
<x-page-header /> 

<div class="card">
    <div class="card-header d-flex flex-wrap gap-2">
        <x-button modal="{{ url('tugasakhir/tambah') }}" title="Tambah Data" icon="ri-add-fill">Tambah Data
        </x-button>
        <x-button :href="asset('templates/template-laporan-akhir.docx')" variant="success" icon="ri-file-word-2-line" download="Template Laporan Akhir.docx">Format Laporan Akhir Dapat Diunduh Disini</x-button>
    </div>
    <div class="card-body">
        <p id="resultcontent">loading data...</p>
    </div>
</div>
<script>
    $(function(){
        $('#modalku').on('show.bs.modal', function (e) {
            $(".modal-dialog").addClass('modal-lg');
        })
        loadPartial('#resultcontent', "{{ url('tugasakhir/listdata') }}");
    })
</script>
@stop 