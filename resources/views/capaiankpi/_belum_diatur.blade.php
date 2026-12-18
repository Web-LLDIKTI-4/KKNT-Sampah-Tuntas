{{-- Isi modal Belum Diatur: kelurahan tanpa kab/kota + PTS bermahasiswa yang belum memilih kelurahan --}}
@php
    use App\Http\Requests\CapaianKpiRequest;
    use App\Models\PenguranganSampah;
@endphp
@if ($kelurahan->isEmpty() && $tanpaLokasi->pt->isEmpty())
    <p class="text-muted mb-0">Tidak ada data yang belum diatur.</p>
@endif
@if ($kelurahan->isNotEmpty())
    <h6 class="mb-1">Kabupaten/Kota belum diatur ({{ PenguranganSampah::formatAngka($kelurahan->count()) }} kelurahan/desa)</h6>
    <p class="text-muted small mb-2">Agar masuk ke tabel utama, isi lokasi program pada PIC DLH kecamatannya.</p>
    <div class="table-responsive mb-4">
        <table class="table table-bordered table-sm align-middle mb-0">
            <thead>
                <tr>
                    <th class="text-center" width="1">No</th>
                    @foreach (CapaianKpiRequest::SORT as $label)
                        <th class="text-center">{{ $label }}</th>
                    @endforeach
                    <th class="text-center" width="1">Detail</th>
                </tr>
            </thead>
            <tbody>
                {{-- Collapse: modal ini sudah memakai #modalku --}}
                @include('capaiankpi._kelurahan', ['daftar' => $kelurahan, 'no' => 1, 'detailCollapse' => 'capaian-kpi.detail'])
            </tbody>
        </table>
    </div>
@endif
@if ($tanpaLokasi->pt->isNotEmpty())
    <h6 class="mb-1">{{ $tanpaLokasi->desa }} ({{ PenguranganSampah::formatAngka($tanpaLokasi->pt->count()) }} PTS)</h6>
    <p class="text-muted small mb-2">Belum ada mahasiswa PTS ini yang memilih kelurahan/desa tahun ini.</p>
    <div class="table-responsive">
        <table class="table table-bordered table-sm align-middle mb-0">
            <thead>
                <tr>
                    <th class="text-center" width="1">No</th>
                    <th class="text-center">PTS</th>
                    <th class="text-center">Mahasiswa</th>
                    <th class="text-center">DPL</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($tanpaLokasi->pt as $pt)
                    <tr>
                        <td class="text-center">{{ $loop->iteration }}</td>
                        <td>{{ $pt->nama_pt }}</td>
                        <td class="text-center">{{ PenguranganSampah::formatAngka($pt->jumlah_mahasiswa) }}</td>
                        <td class="text-center">{{ PenguranganSampah::formatAngka($pt->jumlah_dpl) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
