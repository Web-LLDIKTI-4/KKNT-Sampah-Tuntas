<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\EvaluasiKegiatanPublikRequest;
use App\Services\DataPesertaSummary;
use App\Support\HtmlSanitizer;
use Illuminate\Http\JsonResponse;

// Jawaban Evaluasi Kegiatan PT di landing publik (tabel Perguruan Tinggi Peserta)
class EvaluasiKegiatanPublikController extends Controller
{
    // Hanya tahun, pertanyaan & jawaban: tanpa id/akun pengisi
    public function index(EvaluasiKegiatanPublikRequest $request, DataPesertaSummary $peserta): JsonResponse
    {
        $pt = $peserta->find($request->validated('kodept'));
        abort_if($pt === null, 404);

        $rows = $peserta->evaluasiBase()
            ->where('j.kodept', $pt->kodept)
            ->orderByDesc('j.tahun')
            ->orderBy('e.created_at')
            ->get(['j.tahun', 'e.pertanyaan', 'j.jawaban']);

        return response()->json([
            'nama_pt' => $pt->nama_pt,
            'data' => $rows->map(fn (object $row) => [
                'tahun' => $row->tahun !== null ? (string) $row->tahun : '-',
                // Pertanyaan dari editor admin: HTML disanitasi (allowlist tag, tanpa atribut)
                'pertanyaan' => (string) HtmlSanitizer::clean($row->pertanyaan),
                'jawaban' => (string) $row->jawaban,
            ])->values(),
        ]);
    }
}
