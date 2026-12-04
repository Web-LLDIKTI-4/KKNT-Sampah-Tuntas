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
        return $this->unduh($sampah, [
            'bulan' => $request->validated('bulan') ?? PenguranganSampahService::SEMUA_BULAN,
            'klaster' => $request->validated('klaster'),
        ]);
    }

    public function publik(LaporanPublikRequest $request, PenguranganSampahService $sampah)
    {
        return $this->unduh($sampah, ['bulan' => $request->filter()['bulan'], 'klaster' => $request->validated('klaster')]);
    }

    // Admin & publik berbagi cache (isi sama, tanpa scope PT) agar unduhan berulang tidak query ulang
    private function unduh(PenguranganSampahService $sampah, array $filter)
    {
        $data = PenguranganSampah::rememberSampah('login.capaian-program.v6.'.md5(json_encode($filter)), fn () => $sampah->capaianProgram($filter));

        return Excel::download(new CapaianProgramSheet($data), 'capaian-program-'.($data['bulan'] ?? 'semua').'.xlsx');
    }
}
