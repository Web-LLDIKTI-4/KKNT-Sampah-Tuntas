<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\DokumenKerjaPublikRequest;
use App\Models\RealisasiKerja;
use App\Models\RencanaKerja;
use App\Services\DataPesertaSummary;
use App\Support\FileSize;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Rencana & Realisasi Kerja PT di landing publik (tabel Perguruan Tinggi Peserta)
class DokumenKerjaPublikController extends Controller
{
    /** @var array<string, class-string<RencanaKerja|RealisasiKerja>> */
    public const MODELS = [
        'rencana' => RencanaKerja::class,
        'realisasi' => RealisasiKerja::class,
    ];

    // Hanya kolom aman: tanpa file_path & uploader
    public function index(DokumenKerjaPublikRequest $request, DataPesertaSummary $peserta): JsonResponse
    {
        $jenis = $request->validated('jenis');
        // Hanya PT peserta (sama dengan daftar di landing)
        $pt = $peserta->find($request->validated('kodept'));
        abort_if($pt === null, 404);

        $model = self::MODELS[$jenis];
        $rows = $model::query()
            ->where('kodept', $pt->kodept)
            ->latest('created_at')
            ->get([(new $model)->getKeyName(), 'judul', 'keterangan', 'nama_file', 'ukuran', 'mime', 'created_at']);

        return response()->json([
            'nama_pt' => $pt->nama_pt,
            'jenis' => $jenis,
            'data' => $rows->map(fn (Model $row) => [
                'judul' => (string) $row->judul,
                'keterangan' => (string) ($row->keterangan ?? ''),
                'tanggal' => $row->created_at?->translatedFormat('d F Y') ?? '-',
                'nama_file' => (string) $row->nama_file,
                'ukuran' => FileSize::format((int) $row->ukuran),
                'url' => $row->mime === 'application/pdf'
                    ? route('login.dokumen-kerja.file', ['jenis' => $jenis, 'id' => $row->getKey()])
                    : null,
            ])->values(),
        ]);
    }

    // PDF inline; tidak ada / bukan PDF / file hilang = 404 yang sama
    public function file(string $jenis, string $id): StreamedResponse
    {
        $model = self::MODELS[$jenis] ?? abort(404);
        $dokumen = $model::query()->findOrFail($id);
        $disk = Storage::disk($model::DISK);
        abort_unless($dokumen->mime === 'application/pdf' && $disk->exists($dokumen->file_path), 404);

        return $disk->response($dokumen->file_path, $dokumen->nama_file, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store',
        ], 'inline');
    }
}
