<?php

namespace App\Http\Controllers;

use App\Exports\Sheets\CapaianProgramSheet;
use App\Http\Requests\Auth\LaporanPublikRequest;
use App\Http\Requests\PenguranganSampahDashboardRequest;
use App\Models\PenguranganSampah;
use App\Services\PenguranganSampahService;
use Maatwebsite\Excel\Facades\Excel;

// Export "Capaian Program": dashboard admin (__invoke) & halaman login (publik); isi hanya agregat persen/klaster
class CapaianProgramExportController extends Controller
{
    public function __invoke(PenguranganSampahDashboardRequest $request, PenguranganSampahService $sampah)
    {
        return $this->unduh($sampah->capaianProgram([
            'bulan' => $request->validated('bulan') ?? PenguranganSampahService::SEMUA_BULAN,
            'klaster' => $request->validated('klaster'),
        ]));
    }

    // Publik: di-cache per versi data (direset hook PenguranganSampah/CapaianKegiatan) agar unduhan berulang tidak query ulang
    public function publik(LaporanPublikRequest $request, PenguranganSampahService $sampah)
    {
        $filter = ['bulan' => $request->filter()['bulan'], 'klaster' => $request->validated('klaster')];
        $key = 'login.capaian-program.v5.'.PenguranganSampah::cacheVersion().'.'.md5(json_encode($filter));

        return $this->unduh(PenguranganSampah::rememberLocked($key, fn () => $sampah->capaianProgram($filter)));
    }

    private function unduh(array $data)
    {
        return Excel::download(new CapaianProgramSheet($data), 'capaian-program-'.($data['bulan'] ?? 'semua').'.xlsx');
    }
}
