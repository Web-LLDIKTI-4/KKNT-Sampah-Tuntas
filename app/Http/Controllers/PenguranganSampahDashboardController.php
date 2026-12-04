<?php

namespace App\Http\Controllers;

use App\Http\Requests\PenguranganSampahDashboardRequest;
use App\Models\PenguranganSampah;
use App\Services\RekapPenguranganSampahService;
use App\Services\PenguranganSampahService;
use App\Services\PetaSebaranService;
use Illuminate\Support\Facades\Cache;

class PenguranganSampahDashboardController extends Controller
{
    public function index(PenguranganSampahDashboardRequest $request, RekapPenguranganSampahService $rekap, PenguranganSampahService $sampah)
    {
        $filter = $this->filter($request);
        $laporan = $sampah->drilldownPublikCache($filter);

        // Navigasi laporan berjenjang (juga dari dashboard home) memuat ulang bagian laporan saja
        if ($request->ajax()) {
            return view('laporan._capaian_publik', $laporan);
        }

        // Rekap LLDIKTI ikut bulan laporan (default semua bulan)
        $filterRekap = ['bulan' => $laporan['params']['bulan'], 'kodept' => $filter['kodept']];

        // Versi peta ikut: ringkasan mahasiswa/DPL berubah saat penempatan disimpan
        $key = 'dashboard-sampah.v1.'.PenguranganSampah::cacheVersion().'.'.Cache::get(PetaSebaranService::VERSION_CACHE_KEY, 1).'.'.md5(json_encode($filterRekap));
        $data = PenguranganSampah::rememberLocked($key, fn () => [
            'summary' => $rekap->summary(['kodept' => $filter['kodept']]),
            'rekap' => $sampah->rekapLldikti($filterRekap),
            'total' => $sampah->total($filterRekap),
        ]);

        return view('pengurangansampah.index', $data + [
            'isPt' => $request->user()->role === 'pt',
            'laporan' => $laporan,
        ]);
    }

    // PT dikunci ke PT-nya sendiri, filter kodept dari input diabaikan
    private function filter(PenguranganSampahDashboardRequest $request): array
    {
        $user = $request->user();

        return [
            'kodept' => $user->role === 'pt' ? $user->email : $request->validated('kodept'),
            'bulan' => $request->validated('bulan') ?? PenguranganSampahService::SEMUA_BULAN,
            'id_kecamatan' => $request->validated('kecamatan'),
            'id_desa' => $request->validated('desa'),
            'klaster' => $request->validated('klaster'),
        ];
    }
}
