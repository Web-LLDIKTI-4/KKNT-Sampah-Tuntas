<?php  
namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesDataTablesOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Session;
use DataTables;
use App\Models\Mahasiswa;
use App\Models\Tugasakhir;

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
        if ($request->ajax()) {
            $this->sanitizeDataTablesInput();
            $query = Mahasiswa::visibleTo(Auth::user())
                // Laporan terbaru saja, agar tautan & nilai dari baris yang sama
                ->with(['tugasakhir' => fn ($q) => $q->without(['mahasiswa', 'dplmentoring'])
                    ->latest('tugasakhir.created_at')->orderByDesc('tugasakhir.id_tugasakhir')])
                ->when(! $this->hasClientOrder(['nim', 'nama', 'nilai_tugasakhir']), fn ($q) => $q->orderBy('created_at', 'desc'));

            return Datatables::eloquent($query)
                ->addIndexColumn()
                ->addColumn('tugas_akhir', function($row) {
                    return \App\Support\HtmlSanitizer::link($row->tugasakhir?->tautan) ?: '-';
                })
                ->addColumn('nilai_tugasakhir', fn ($row) => $row->tugasakhir?->nilai_dpl)
                ->orderColumn('nilai_tugasakhir', fn ($q, $order) => $q->orderBy(Tugasakhir::nilaiTerbaru('mahasiswa.email'), $order))
                ->rawColumns(['tugas_akhir'])
                ->make(true);
        }
    }

}