<div class="row">
    <div class="col-12 table-responsive">
        <x-datatable id="dataTable" tableClass="table table-bordered user_datatable">
    <x-slot:thead>
                <tr>
                    <th width="1">No</th>
                    <th>NIM</th>
                    <th>Nama</th>
                    <th>Laporan</th>
                    <th>Nilai</th>
                </tr>
            </x-slot:thead>
</x-datatable>
    </div>
</div>

<x-button.export url="{{ route('pttugasakhir.export') }}" table="#dataTable" />

<script type="text/javascript">
  $(function () {
    var table = $('#dataTable').DataTable({
        searching: true,
        lengthChange: true,
        processing: true,
        serverSide: true,
        searchDelay: 500,
        ajax: "{{ route('pttugasakhir.listdataserver') }}",
        language: {
            search: "",
            searchPlaceholder: "Cari...",
            zeroRecords: "Tidak ada data yang tersedia",
            infoEmpty: "Tidak ada data yang ditemukan",
        },
        columns: [
            {data: 'DT_RowIndex', name: 'DT_RowIndex', className: 'text-center', orderable: false, searchable: false},
            {data: 'nim', name: 'nim', className: 'text-center'},
            {data: 'nama', name: 'nama'},
            {data: 'tugas_akhir', name: 'tugas_akhir', className: 'text-wrap text-break', orderable: false, searchable: false},
            {data: 'nilai_tugasakhir', name: 'nilai_tugasakhir', className: 'text-center', searchable: false, defaultContent: 'Belum dinilai'},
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
