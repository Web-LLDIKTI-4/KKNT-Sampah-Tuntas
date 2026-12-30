<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <div class="fw-semibold">{{ $dpl->nama }}</div>
        <small class="text-muted">{{ $dpl->email }}</small>
    </div>
    <span class="badge bg-primary">{{ $data->count() }} mahasiswa</span>
</div>

@if ($data->isEmpty())
    <div class="alert alert-info mb-0" role="alert">DPL ini belum memiliki mahasiswa bimbingan.</div>
@else
    <div class="table-responsive">
        <table class="table table-bordered table-sm" id="tabelMahasiswaDpl">
            <thead>
                <tr>
                    <th class="text-center">No</th>
                    <th class="text-center">Nim</th>
                    <th class="text-center">Nama</th>
                    <th class="text-center">Prodi</th>
                    <th class="text-center">Lokasi Program KKN</th>
                    <th class="text-center">Rata-rata Nilai Log Bulanan</th>
                    <th class="text-center">Nilai Laporan Akhir</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data as $row)
                    <tr>
                        <td class="text-center">{{ $loop->iteration }}</td>
                        <td class="text-center">{{ $row->mahasiswa->nim ?? '-' }}</td>
                        <td>{{ $row->mahasiswa->nama ?? '-' }}</td>
                        <td>{{ $row->mahasiswa->prodi ?? '-' }}</td>
                        <td class="text-center">{{ $row->mahasiswa->locationProgram->nama_lokasi ?? 'Belum Terdata' }}</td>
                        <td class="text-center" data-order="{{ $row->avg_nilai_bulanan ?? -1 }}">{{ $row->avg_nilai_bulanan ?? 'Belum dinilai' }}</td>
                        <td class="text-center" data-order="{{ $row->nilai_tugasakhir ?? -1 }}">{{ $row->nilai_tugasakhir ?? 'Belum dinilai' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <script>
    $(function () {
        $('#tabelMahasiswaDpl').DataTable({
            serverSide: false,
            autoWidth: false,
            language: {
                search: "",
                searchPlaceholder: "Cari nim, nama, prodi...",
                zeroRecords: "Tidak ada data yang ditemukan",
            },
        });
    });
    </script>
@endif
