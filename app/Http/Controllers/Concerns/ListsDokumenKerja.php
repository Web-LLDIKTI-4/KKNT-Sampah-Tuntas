<?php

namespace App\Http\Controllers\Concerns;

use App\Models\RealisasiKerja;
use App\Models\RencanaKerja;
use App\Support\BulanFilter;
use App\Support\FileSize;
use App\Support\XlsxStreamer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\EloquentDataTable;
use Yajra\DataTables\Facades\DataTables;

/**
 * Tabel, filter bulan unggah, dan export admin untuk Rencana Kerja / Realisasi Kerja.
 * Pemakai wajib memakai HandlesDataTablesOrder.
 */
trait ListsDokumenKerja
{
    /** @return class-string<RencanaKerja|RealisasiKerja> */
    abstract protected function dokumenModel(): string;

    // Judul export, mis. 'Rencana Kerja'
    abstract protected function dokumenJudul(): string;

    // Nama route view PDF, mis. 'rencanakerja.view'
    abstract protected function dokumenViewRoute(): string;

    // Hanya kolom tampil yang boleh dicari/diurutkan (cegah blind search ke uploader.*, file_path)
    protected function dokumenWhitelist(): array
    {
        return ['pt.nm_lemb', 'judul', 'nama_file', 'created_at'];
    }

    protected function dokumenScope(Request $request): Builder
    {
        return $this->dokumenModel()::visibleTo($request->user());
    }

    protected function dokumenBulanOptions(Request $request): array
    {
        return BulanFilter::options($this->dokumenScope($request), $this->dokumenTable().'.created_at');
    }

    // Call after sanitizeDataTablesInput(); scope, filter bulan, search & order sama untuk list dan export
    protected function dokumenDataTable(Request $request): EloquentDataTable
    {
        $table = $this->dokumenTable();
        $query = $this->dokumenScope($request)
            ->with(['pt:npsn,nm_lemb', 'uploader:id,name'])
            ->select($table.'.*');
        BulanFilter::apply($query, $table.'.created_at', BulanFilter::fromRequest());

        return DataTables::eloquent($query)->whitelist($this->dokumenWhitelist());
    }

    // Export hanya admin (route juga dibatasi role:admin)
    public function export(Request $request): StreamedResponse
    {
        abort_unless($request->user()->role === 'admin', 403);
        Gate::authorize('viewAny', $this->dokumenModel());
        $this->sanitizeDataTablesInput();

        $model = new ($this->dokumenModel());
        $query = $this->dataTablesExportQuery($this->dokumenDataTable($request), $model->qualifyColumn($model->getKeyName()));
        $viewRoute = $this->dokumenViewRoute();

        return (new XlsxStreamer('Data '.$this->dokumenJudul(), [
            XlsxStreamer::column('Kode PT', 'kodept', 12),
            XlsxStreamer::column('Nama Perguruan Tinggi', fn ($row) => $row->pt?->nm_lemb ?? $row->kodept, 36),
            XlsxStreamer::column('Judul', 'judul', 40),
            XlsxStreamer::column('Keterangan', 'keterangan', 50),
            XlsxStreamer::column('Nama File', 'nama_file', 30),
            XlsxStreamer::column('Ukuran', fn ($row) => FileSize::format($row->ukuran), 12),
            XlsxStreamer::column('Tanggal Unggah', 'created_at', 18, 'datetime'),
            XlsxStreamer::column('Diunggah Oleh', fn ($row) => $row->uploader?->name, 24),
            XlsxStreamer::column('Tautan Dokumen', fn ($row) => route($viewRoute, $row->getKey()), 50),
        ]))
            ->info(['Bulan' => BulanFilter::label(BulanFilter::fromRequest()), 'Kata kunci' => $request->input('search.value')])
            ->download(str($this->dokumenJudul())->snake()->append('_'.date('Y-m-d_H-i-s').'.xlsx')->toString(), $query->lazy(self::EXPORT_CHUNK));
    }

    private function dokumenTable(): string
    {
        return (new ($this->dokumenModel()))->getTable();
    }
}
