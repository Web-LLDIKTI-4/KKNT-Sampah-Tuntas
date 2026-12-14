<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\HandlesDataTablesOrder;
use App\Http\Requests\Admin\KodeptRequest;
use App\Models\Satuanpendidikan;
use App\Services\PddiktiService;
use App\Services\PetaSebaranService;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

class PerguruantinggiController extends Controller
{
    use HandlesDataTablesOrder;

    public function __construct(private PddiktiService $pddikti) {}

    public function index()
    {
        return view('perguruantinggi.index');
    }

    public function listdata()
    {
        return view('perguruantinggi.listdata');
    }

    public function listdataserver(Request $request)
    {
        abort_unless($request->ajax(), 404);
        $this->sanitizeDataTablesInput();

        return DataTables::of(Satuanpendidikan::query())
            ->addIndexColumn()
            ->addColumn('action', '')
            ->make(true);
    }

    public function getdata()
    {
        $rows = $this->pddikti->allLldikti4();
        if ($rows === null) {
            return response()->json(['success' => false, 'messages' => 'Koneksi ke PDDIKTI error!', 'errors' => 'Koneksi ke PDDIKTI error!']);
        }

        $count = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'failed' => 0];
        foreach ($rows as $row) {
            $count[$this->pddikti->upsert((array) $row)]++;
        }

        // Nama PT di peta/landing dibaca dari cache
        if ($count['created'] + $count['updated'] > 0) {
            PetaSebaranService::flushCache();
        }

        $pesan = $count['created'].' data baru, '.$count['updated'].' data diperbarui, '.$count['unchanged'].' data tidak berubah.';
        if ($count['failed'] > 0) {
            $pesan .= ' '.$count['failed'].' data gagal disinkronkan (detail di log).';
        }

        return response()->json(['success' => true, 'messages' => $pesan]);
    }

    public function tambah()
    {
        return view('perguruantinggi.tambah');
    }

    public function insert(KodeptRequest $request)
    {
        $result = $this->pddikti->findByKodept($request->validated('kodept'));
        if (! $result) {
            return response()->json(['success' => false, 'messages' => 'Koneksi ke PDDIKTI error']);
        }

        // API bisa mengembalikan satu objek atau daftar
        $row = array_is_list($result) ? ($result[0] ?? []) : $result;
        $status = $this->pddikti->upsert((array) $row);

        return match ($status) {
            'created' => response()->json(['success' => true, 'messages' => 'Data perguruan tinggi berhasil dimasukkan']),
            'updated', 'unchanged' => response()->json(['success' => true, 'messages' => 'Data perguruan tinggi berhasil diupdate']),
            'failed' => response()->json(['success' => false, 'messages' => 'Data perguruan tinggi gagal disimpan, silakan coba lagi']),
            default => response()->json(['success' => false, 'messages' => 'Data perguruan tinggi tidak ditemukan di PDDIKTI']),
        };
    }
}
