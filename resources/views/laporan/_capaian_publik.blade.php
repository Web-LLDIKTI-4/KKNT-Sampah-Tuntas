{{-- Capaian Program publik (halaman login): kota/kab -> kecamatan -> kelurahan -> PTS. Navigasi lewat public/js/drilldown.js --}}
@php
    use App\Models\PenguranganSampah;
    use App\Services\PenguranganSampahService;
    use Illuminate\Support\Carbon;
    use Illuminate\Support\Facades\Route;
    $num = fn ($v) => number_format($v, 0, ',', '.');
    $klasterOf = fn ($k) => PenguranganSampah::KLASTER[$k] ?? null;
    $persen = fn ($p) => PenguranganSampah::formatPersen($p === null ? null : (float) $p);
    $isDefault = ! $params['kecamatan'] && ! $params['desa'] && ! $params['klaster'];
    // Export Excel menggantikan PNG: landing publik ($publik) & admin (dashboard); kepala, pemda & pt tetap PNG
    $exportRoute = match (true) {
        $publik ?? false => 'login.laporan.export',
        auth()->guest() => null,
        auth()->user()->role === 'admin' => 'dashboard-pengurangan-sampah.export-capaian',
        default => null,
    };
    $exportCapaian = $exportRoute && Route::has($exportRoute);
@endphp
<div class="capaian-publik" data-drilldown-root data-params='@json($params)'>
    <div class="capaian-toolbar d-flex flex-wrap align-items-end justify-content-end gap-2 mb-3">
        @if ($publik ?? false)
            {{-- Modal #modalCapaianKpi ada di landing.blade.php --}}
            <button type="button" class="btn btn-sm btn-primary btn-filter capaian-action me-auto" data-bs-toggle="modal" data-bs-target="#modalCapaianKpi">
                <i class="ri-bar-chart-box-line me-1" aria-hidden="true"></i> Melihat Capaian Per Kelurahan/PTS
            </button>
        @endif
        <div class="capaian-field">
            <label class="form-label small mb-1" for="capaianBulan">Bulan</label>
            <select name="bulan" id="capaianBulan" class="form-select form-select-sm">
                {{-- "Semua Bulan" (default) hanya di landing publik; LaporanPublikRequest menerima 'semua' --}}
                @if (($publik ?? false) && $bulanList->isNotEmpty())
                    <option value="{{ PenguranganSampahService::SEMUA_BULAN }}" @selected($params['bulan'] === PenguranganSampahService::SEMUA_BULAN)>Semua Bulan</option>
                @endif
                @forelse ($bulanList as $bulan)
                    <option value="{{ $bulan }}" @selected($bulan === $params['bulan'])>{{ Carbon::parse($bulan.'-01')->translatedFormat('F Y') }}</option>
                @empty
                    <option value="">Belum ada data</option>
                @endforelse
            </select>
        </div>
        <div class="capaian-field">
            <label class="form-label small mb-1" for="capaianKlaster">Klaster</label>
            <select name="klaster" id="capaianKlaster" class="form-select form-select-sm">
                <option value="">Semua Klaster</option>
                @foreach (PenguranganSampah::KLASTER as $kode => $k)
                    <option value="{{ $kode }}" @selected($kode === $params['klaster'])>{{ $k['label'] }}</option>
                @endforeach
            </select>
        </div>
        @if ($isDefault && $exportCapaian)
            <a href="{{ route($exportRoute, array_filter(['bulan' => $params['bulan'], 'klaster' => $params['klaster']])) }}"
                class="btn btn-sm btn-success btn-filter capaian-action" title="Export Excel capaian program">
                <i class="ri-file-excel-2-line me-1" aria-hidden="true"></i> Export
            </a>
        @elseif ($isDefault)
            <button type="button" class="btn btn-sm btn-primary btn-filter capaian-action" data-png-download title="Unduh PNG"
                data-png-lib="{{ asset('assets/vendor/libs/html-to-image/html-to-image.js') }}">
                <i class="ri-download-2-line me-1" aria-hidden="true"></i> PNG
            </button>
        @else
            <button type="button" class="btn btn-sm btn-outline-secondary btn-filter capaian-action" data-drill-reset title="Reset filter">
                <i class="ri-refresh-line me-1" aria-hidden="true"></i> Reset
            </button>
        @endif
    </div>

    <div data-png-target>
        <p class="small text-muted mb-3">
            <span class="badge bg-success">Hijau</span> &ge; 20%;
            <span class="badge bg-warning">Kuning</span> 0% s.d. &lt; 20%;
            <span class="badge bg-danger">Merah</span> &lt; 0%.
            <em class="d-block mt-1">Target Pengurangan Sampah terpenuhi atau 100% jika setiap kelurahan/desa &ge; 20%</em>
        </p>

        <div class="table-responsive scroll-box mb-5">
            <table class="table table-sm table-bordered mb-0" data-sortable>
                <colgroup>
                    <col style="width: 8%">
                    <col style="width: 52%">
                    <col style="width: 25%">
                    <col style="width: 15%">
                </colgroup>
                <thead>
                    <tr>
                        <th class="text-center">No</th>
                        <th class="text-center"><x-button.sort>Kecamatan</x-button.sort></th>
                        <th class="text-center"><x-button.sort type="num">Penurunan Timbulan Sampah (%)</x-button.sort></th>
                        <th class="text-center"><x-button.sort type="num">Klaster</x-button.sort></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($kecamatan as $lokasi)
                        <tr class="capaian-lokasi" data-sort-fixed>
                            <th colspan="2" scope="rowgroup">{{ $lokasi->nama_lokasi }}</th>
                            <th class="text-center">{{ $persen($lokasi->persen) }}</th>
                            <th class="text-center">{{ $klasterOf($lokasi->klaster)['label'] ?? '-' }}</th>
                        </tr>
                        @foreach ($lokasi->kecamatan as $kec)
                            <tr>
                                <td class="text-center" data-sort-no>{{ $loop->iteration }}</td>
                                <td @class(['fw-bold' => $kec->id_kecamatan === $params['kecamatan']])>
                                    <a href="#" data-drill='@json(['kecamatan' => $kec->id_kecamatan, 'desa' => null])'>{{ $kec->kecamatan }}</a>
                                </td>
                                <td class="text-center" data-sort-value="{{ $kec->persen }}">{{ $persen($kec->persen) }}</td>
                                <td class="text-center" data-sort-value="{{ $kec->persen }}">@if ($k = $klasterOf($kec->klaster))<span class="badge {{ $k['badge'] }}">{{ $k['label'] }}</span>@else - @endif</td>
                            </tr>
                        @endforeach
                    @empty
                        <tr data-sort-fixed><td colspan="4" class="text-center text-muted">{{ $params['klaster'] ? 'Tidak ada kecamatan pada klaster ini' : 'Belum ada kelompok yang ditempatkan' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($params['kecamatan'])
        <h6 class="mb-2">Sebaran Lokasi (Kelurahan/Desa) - Kecamatan {{ $namaKecamatan }}</h6>
        <div class="table-responsive scroll-box mb-5">
            {{-- min-width: 7 kolom tetap terbaca di HP, scroll horizontal lewat .table-responsive --}}
            <table class="table table-sm table-bordered mb-0" style="min-width: 640px" data-sortable>
                <colgroup>
                    <col style="width: 6%">
                    <col style="width: 22%">
                    <col style="width: 12%">
                    <col style="width: 16%">
                    <col style="width: 16%">
                    <col style="width: 16%">
                    <col style="width: 12%">
                </colgroup>
                <thead>
                    <tr>
                        <th class="text-center">No</th>
                        <th class="text-center"><x-button.sort>Kelurahan/Desa</x-button.sort></th>
                        <th class="text-center">Baseline</th>
                        <th class="text-center"><x-button.sort type="num">Ketaatan Pemilahan (%)</x-button.sort></th>
                        <th class="text-center"><x-button.sort type="num">Pengelolaan Sampah (%)</x-button.sort></th>
                        <th class="text-center"><x-button.sort type="num">Penurunan Timbulan Sampah (%)</x-button.sort></th>
                        <th class="text-center"><x-button.sort type="num">Klaster</x-button.sort></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($kelurahan as $kel)
                        <tr>
                            <td class="text-center" data-sort-no>{{ $loop->iteration }}</td>
                            <td @class(['fw-bold' => $kel->id_desa === $params['desa']])>
                                <a href="#" data-drill='@json(['desa' => $kel->id_desa])'>{{ $kel->desa }}</a>
                            </td>
                            <td class="text-center text-nowrap">{{ PenguranganSampah::formatBaseline(isset($kel->baseline) ? (float) $kel->baseline : null, $kel->satuan_baseline ?? '%') }}</td>
                            <td class="text-center" data-sort-value="{{ $kel->persen_ketaatan ?? '' }}">{{ $persen($kel->persen_ketaatan ?? null) }}</td>
                            <td class="text-center" data-sort-value="{{ $kel->persen_pengelolaan ?? '' }}">{{ $persen($kel->persen_pengelolaan ?? null) }}</td>
                            <td class="text-center" data-sort-value="{{ $kel->persen }}">{{ $persen($kel->persen) }}</td>
                            <td class="text-center" data-sort-value="{{ $kel->persen }}">@if ($k = $klasterOf($kel->klaster))<span class="badge {{ $k['badge'] }}">{{ $k['label'] }}</span>@else - @endif</td>
                        </tr>
                    @empty
                        <tr data-sort-fixed><td colspan="7" class="text-center text-muted">{{ $params['klaster'] ? 'Tidak ada kelurahan/desa pada klaster ini' : 'Belum ada kelurahan/desa' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    @if ($params['desa'])
        <h6 class="mb-2">Pelaksana (PTS) di Kelurahan/Desa {{ $namaDesa }}</h6>
        <div class="table-responsive scroll-box">
            <table class="table table-sm table-bordered mb-0 table-pts" data-sortable>
                <thead>
                    <tr>
                        <th class="text-center" width="1">No</th>
                        <th class="text-center"><x-button.sort>PTS</x-button.sort></th>
                        <th class="text-center"><x-button.sort>Lokasi</x-button.sort></th>
                        <th class="text-center"><x-button.sort type="num">Mahasiswa</x-button.sort></th>
                        <th class="text-center"><x-button.sort type="num">DPL</x-button.sort></th>
                        <th class="text-center"><x-button.sort type="num">Penurunan Timbulan Sampah (%)</x-button.sort></th>
                        <th class="text-center"><x-button.sort type="num">Klaster</x-button.sort></th>
                        <th class="text-center">Detail</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($kelompok as $row)
                        <tr>
                            <td class="text-center" data-sort-no>{{ $loop->iteration }}</td>
                            <td>{{ $row->nama_pt }}</td>
                            <td>{{ $row->lokasi }}</td>
                            <td class="text-center" data-sort-value="{{ (int) $row->jumlah_mahasiswa }}">{{ $num($row->jumlah_mahasiswa) }}</td>
                            <td class="text-center" data-sort-value="{{ (int) $row->jumlah_dpl }}">{{ $num($row->jumlah_dpl) }}</td>
                            <td class="text-center" data-sort-value="{{ $row->persen_pt }}">{{ $persen($row->persen_pt) }}</td>
                            <td class="text-center" data-sort-value="{{ $row->persen_pt }}">@if ($k = $klasterOf($row->klaster_pt))<span class="badge {{ $k['badge'] }}">{{ $k['label'] }}</span>@else - @endif</td>
                            <td class="text-center">
                                <button type="button" class="btn btn-sm btn-icon btn-primary" data-detail-toggle="detail-{{ $row->kodept }}"
                                    title="Detail" aria-label="Detail {{ $row->nama_pt }}">
                                    <i class="ri-eye-line" aria-hidden="true"></i>
                                </button>
                            </td>
                        </tr>
                        <tr id="detail-{{ $row->kodept }}" class="d-none" data-sort-follow>
                            <td colspan="8" class="bg-lighter text-start">
                                <table class="table table-sm table-bordered mb-0 bg-white table-pts">
                                    <thead>
                                        <tr>
                                            <th class="text-center">Permasalahan</th>
                                            <th class="text-center">Solusi</th>
                                            <th class="text-center">Kebutuhan Dukungan</th>
                                            <th class="text-center">Tindak Lanjut</th>
                                            <th class="text-center">Ketua Kelompok</th>
                                            <th class="text-center">No. Kontak</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($row->detail as $isian)
                                            <tr>
                                                <td>{!! $isian->permasalahan ? nl2br(e($isian->permasalahan)) : '-' !!}</td>
                                                <td>{!! $isian->solusi ? nl2br(e($isian->solusi)) : '-' !!}</td>
                                                <td>{!! $isian->kendala ? nl2br(e($isian->kendala)) : '-' !!}</td>
                                                <td>{!! $isian->status_capaian ? \App\Models\CapaianKegiatan::statusBadge($isian->status_capaian) : '-' !!}</td>
                                                <td>{{ $isian->nama_ketua ?: '-' }}</td>
                                                <td class="text-center text-nowrap">{{ $isian->phone ?: '-' }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="6" class="text-muted">Belum mengisi capaian</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </td>
                        </tr>
                    @empty
                        <tr data-sort-fixed><td colspan="8" class="text-center text-muted">Belum ada PTS di kelurahan/desa ini</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
</div>
