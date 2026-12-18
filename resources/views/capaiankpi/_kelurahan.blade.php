{{-- Baris Kecamatan → Kelurahan (bernomor mulai $no) → PTS (a, b, …) untuk $daftar; dipakai tabel utama & modal Belum Diatur.
     $detailCollapse = nama route detail: detail PTS dibuka sebagai baris collapse (drilldown.js); null = modal #modalku --}}
@php
    use App\Models\PenguranganSampah;
    $jumlahKolom = 10;
    $persen = fn ($v) => PenguranganSampah::formatPersen($v === null ? null : (float) $v);
    $klasterOf = fn ($k) => PenguranganSampah::KLASTER[$k] ?? null;
    // Label PTS: 0 → a, 25 → z, 26 → aa
    $huruf = function (int $i) {
        for ($s = '', $i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(97 + ($i - 1) % 26).$s;
        }

        return $s;
    };
@endphp
@foreach ($daftar->groupBy(fn ($r) => $r->kecamatan ?? '') as $kecamatan => $perKec)
    <tr>
        <td colspan="{{ $jumlahKolom }}" class="fw-semibold"><span class="text-muted fw-normal">Kecamatan</span> {{ $kecamatan ?: '-' }}</td>
    </tr>
    @foreach ($perKec as $kel)
        <tr class="table-light">
            <td class="text-center fw-medium">{{ $no++ }}</td>
            <td class="fw-medium">{{ $kel->desa }}</td>
            <td class="text-center">{{ $persen($kel->persen_ketaatan) }}</td>
            <td class="text-center">{{ $persen($kel->persen_pengelolaan) }}</td>
            <td class="text-center">{{ $persen($kel->persen) }}</td>
            <td class="text-center text-nowrap">{{ PenguranganSampah::formatBaseline($kel->baseline, $kel->satuan_baseline) }}</td>
            <td></td>
            <td></td>
            <td class="text-center">@if ($k = $klasterOf($kel->klaster))<span class="badge {{ $k['badge'] }}">{{ $k['label'] }}</span>@else - @endif</td>
            <td></td>
        </tr>
        @forelse ($kel->pt as $pt)
            <tr>
                <td></td>
                <td>{{ $huruf($loop->index) }}. {{ $pt->nama_pt }}@unless ($pt->ada_data) <span class="badge bg-label-danger" title="Belum pernah mengisi pendataan sampah di kelurahan/desa ini">Belum ada data</span>@endunless</td>
                <td class="text-center">{{ $persen($pt->persen_ketaatan) }}</td>
                <td class="text-center">{{ $persen($pt->persen_pengelolaan) }}</td>
                <td class="text-center">{{ $persen($pt->persen) }}</td>
                <td></td>
                <td class="text-center">{{ PenguranganSampah::formatAngka($pt->jumlah_mahasiswa) }}</td>
                <td class="text-center">{{ PenguranganSampah::formatAngka($pt->jumlah_dpl) }}</td>
                <td class="text-center">@if ($k = $klasterOf($pt->klaster))<span class="badge {{ $k['badge'] }}">{{ $k['label'] }}</span>@else - @endif</td>
                <td class="text-center">
                    @if ($detailCollapse)
                        @php $detailId = 'kpi-detail-'.$kel->id_desa.'-'.$pt->kodept; @endphp
                        <button type="button" class="btn btn-sm btn-icon btn-primary" data-detail-toggle="{{ $detailId }}"
                            aria-controls="{{ $detailId }}" aria-expanded="false"
                            title="Detail {{ $pt->nama_pt }} - {{ $kel->desa }}" aria-label="Detail {{ $pt->nama_pt }}">
                            <i class="ri-eye-line" aria-hidden="true"></i>
                        </button>
                    @else
                        <x-button.icon action="view" :modal="route('capaian-kpi.detail', ['desa' => $kel->id_desa, 'kodept' => $pt->kodept, 'bulan' => $bulan])"
                            :title="'Detail '.$pt->nama_pt.' - '.$kel->desa" :aria-label="'Detail '.$pt->nama_pt" />
                    @endif
                </td>
            </tr>
            @if ($detailCollapse)
                {{-- Evaluasi pendataan sampah PTS: dimuat sekali saat baris dibuka --}}
                <tr id="{{ $detailId }}" class="d-none"
                    data-detail-src="{{ route($detailCollapse, ['desa' => $kel->id_desa, 'kodept' => $pt->kodept, 'bulan' => $bulan]) }}">
                    <td colspan="{{ $jumlahKolom }}" class="bg-lighter text-start kpi-detail-cell" data-detail-body aria-live="polite">
                        <span class="text-muted small">Memuat evaluasi…</span>
                    </td>
                </tr>
            @endif
        @empty
            <tr>
                <td></td>
                <td colspan="{{ $jumlahKolom - 1 }}" class="text-muted small">Belum ada perguruan tinggi yang ditempatkan</td>
            </tr>
        @endforelse
    @endforeach
@endforeach
