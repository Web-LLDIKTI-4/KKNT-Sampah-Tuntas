<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesDataTablesOrder;
use App\Models\Mahasiswa;
use App\Models\Tugasakhir;
use App\Models\User;
use App\Support\HtmlSanitizer;
use App\Support\XlsxStreamer;
use Illuminate\Http\Request;
use Yajra\DataTables\EloquentDataTable;
use Yajra\DataTables\Facades\DataTables;

class PttugasakhirController extends Controller
{
    use HandlesDataTablesOrder;

    public function index()
    {
        return view('laptugasakhir.pt.index');
    }

    public function listdata()
    {
        return view('laptugasakhir.pt.listdata');
    }

    public function listdataserver(Request $request)
    {
        abort_unless($request->ajax(), 404);
        $this->sanitizeDataTablesInput();

        return $this->makeWithTieBreaker($this->table($request->user())
            ->addIndexColumn()
            ->addColumn('tugas_akhir', fn ($row) => HtmlSanitizer::link($row->tugasakhir?->tautan) ?: '-')
            ->addColumn('nilai_tugasakhir', fn ($row) => $row->tugasakhir?->nilai_dpl)
            ->rawColumns(['tugas_akhir']), 'mahasiswa.id_mahasiswa');
    }

    // Same scope, search & order as the table
    public function export(Request $request)
    {
        $this->sanitizeDataTablesInput();
        $rows = $this->dataTablesExportQuery($this->table($request->user()), 'mahasiswa.id_mahasiswa')
            ->lazy(self::EXPORT_CHUNK);

        return (new XlsxStreamer('Laporan Tugas Akhir', [
            XlsxStreamer::column('NIM', 'nim', 15),
            XlsxStreamer::column('Nama', 'nama', 30),
            XlsxStreamer::column('Tautan', fn ($row) => HtmlSanitizer::safeUrl($row->tugasakhir?->tautan), 45),
            XlsxStreamer::column('Nilai', 'tugasakhir.nilai_dpl', 8, 'number'),
        ]))
            ->info(['Kata kunci' => $request->input('search.value')])
            ->download('laporan_akhir_'.date('Y-m-d_H-i-s').'.xlsx', $rows);
    }

    // Shared by list and export; call after sanitizeDataTablesInput()
    private function table(User $user): EloquentDataTable
    {
        $query = Mahasiswa::visibleTo($user)
            // Laporan terbaru saja, agar tautan & nilai dari baris yang sama
            ->with(['tugasakhir' => fn ($q) => $q->without(['mahasiswa', 'dplmentoring'])
                ->latest('tugasakhir.created_at')->orderByDesc('tugasakhir.id_tugasakhir')])
            ->when(! $this->hasClientOrder(['nim', 'nama', 'nilai_tugasakhir']), fn ($q) => $q->latest('mahasiswa.created_at'));

        return DataTables::eloquent($query)
            ->whitelist(['nim', 'nama'])
            ->orderColumn('nilai_tugasakhir', fn ($q, $order) => $q->orderBy(Tugasakhir::nilaiTerbaru('mahasiswa.email'), $order));
    }
}
