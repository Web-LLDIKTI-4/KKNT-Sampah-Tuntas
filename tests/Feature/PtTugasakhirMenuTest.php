<?php

namespace Tests\Feature;

use App\Models\Mahasiswa;
use App\Models\Satuanpendidikan;
use App\Models\Tugasakhir;
use App\Support\XlsxStreamer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class PtTugasakhirMenuTest extends TestCase
{
    use RefreshDatabase;

    private function menuLink(): string
    {
        return 'href="'.url('pttugasakhir').'"';
    }

    public function test_pt_sees_laporan_akhir_menu(): void
    {
        $this->loginAs('pt', ['email' => Satuanpendidikan::factory()->create()->npsn]);

        $this->get('home')->assertOk()->assertSee($this->menuLink(), false)->assertSee('Laporan Akhir');
        $this->get('pttugasakhir')->assertOk();
    }

    public function test_other_roles_do_not_see_laporan_akhir_menu(): void
    {
        foreach (['admin', 'kepala', 'pemda', 'dpl', 'mahasiswa'] as $role) {
            $this->loginAs($role);

            $this->get('home')->assertDontSee($this->menuLink(), false);
            $this->get('pttugasakhir')->assertRedirect(route('home'));
        }
    }

    public function test_pttugasakhir_lists_only_own_pt_students(): void
    {
        $ptA = Satuanpendidikan::factory()->create();
        $ptB = Satuanpendidikan::factory()->create();
        $own = Mahasiswa::factory()->count(2)->create(['kodept' => $ptA->npsn]);
        $foreign = Mahasiswa::factory()->create(['kodept' => $ptB->npsn]);
        Tugasakhir::factory()->create(['email' => $own[0]->email, 'tautan' => 'https://contoh.test/ta-a']);
        Tugasakhir::factory()->create(['email' => $foreign->email, 'tautan' => 'https://contoh.test/ta-b']);
        $this->loginAs('pt', ['email' => $ptA->npsn]);

        $response = $this->getJson('pttugasakhir/listdataserver?draw=1&start=0&length=10', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJsonPath('recordsTotal', 2);

        $emails = collect($response->json('data'))->pluck('email');
        $this->assertEqualsCanonicalizing($own->pluck('email')->all(), $emails->all());
        $this->assertStringNotContainsString('ta-b', $response->getContent());
    }

    // Same params the export button sends (all table columns + search/order)
    private function tableQuery(string $search = '', int $orderColumn = 1, string $dir = 'asc'): string
    {
        $columns = [];
        foreach (['DT_RowIndex' => false, 'nim' => true, 'nama' => true, 'tugas_akhir' => false, 'nilai_tugasakhir' => true] as $name => $orderable) {
            $columns[] = [
                'data' => $name, 'name' => $name,
                'searchable' => in_array($name, ['nim', 'nama'], true) ? 'true' : 'false',
                'orderable' => $orderable ? 'true' : 'false',
            ];
        }

        return http_build_query([
            'columns' => $columns,
            'search' => ['value' => $search],
            'order' => [['column' => $orderColumn, 'dir' => $dir]],
        ]);
    }

    // Header row + data rows (title & info rows skipped)
    private function exportRows(string $url): array
    {
        $path = tempnam(sys_get_temp_dir(), 'pttugasakhir');
        try {
            file_put_contents($path, $this->get($url)->assertOk()->streamedContent());
            $reader = new Reader;
            $reader->open($path);
            $rows = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $i => $row) {
                    if ($i >= XlsxStreamer::HEADER_ROW) {
                        $rows[] = array_map(fn ($cell) => $cell->getValue(), $row->getCells());
                    }
                }
            }
            $reader->close();
        } finally {
            unlink($path);
        }

        return $rows;
    }

    public function test_pt_and_dpl_pages_show_export_button(): void
    {
        $this->loginAs('pt', ['email' => Satuanpendidikan::factory()->create()->npsn]);
        $this->get('pttugasakhir/listdata')->assertOk()->assertSee('href="'.route('pttugasakhir.export').'"', false);

        $this->loginAs('dpl');
        $this->get('dpllaptugasakhir/listdata')->assertOk()->assertSee('href="'.url('dpllaptugasakhir/export').'"', false);
    }

    public function test_pt_export_matches_table_scope_search_and_order(): void
    {
        $ptA = Satuanpendidikan::factory()->create();
        $ptB = Satuanpendidikan::factory()->create();
        $budi = Mahasiswa::factory()->create(['nim' => '1001', 'nama' => 'Budi', 'kodept' => $ptA->npsn]);
        $citra = Mahasiswa::factory()->create(['nim' => '1002', 'nama' => 'Citra', 'kodept' => $ptA->npsn]);
        Mahasiswa::factory()->create(['nim' => '1003', 'nama' => 'Dewi', 'kodept' => $ptA->npsn]);
        $foreign = Mahasiswa::factory()->create(['nim' => '2001', 'nama' => 'Budi Luar', 'kodept' => $ptB->npsn]);
        // Only the latest report is exported
        Tugasakhir::factory()->create(['email' => $budi->email, 'tautan' => 'https://contoh.test/lama', 'nilai_dpl' => 10, 'created_at' => now()->subDay()]);
        Tugasakhir::factory()->create(['email' => $budi->email, 'tautan' => 'https://contoh.test/baru', 'nilai_dpl' => 80, 'created_at' => now()]);
        Tugasakhir::factory()->create(['email' => $citra->email, 'tautan' => 'javascript:alert(1)', 'nilai_dpl' => 90]);
        Tugasakhir::factory()->create(['email' => $foreign->email, 'tautan' => 'https://contoh.test/luar', 'nilai_dpl' => 70]);
        $this->loginAs('pt', ['email' => $ptA->npsn]);

        $this->assertEquals([
            ['No.', 'NIM', 'Nama', 'Tautan', 'Nilai'],
            [1, '1001', 'Budi', 'https://contoh.test/baru', 80],
            [2, '1002', 'Citra', '-', 90],
            [3, '1003', 'Dewi', '-', '-'],
        ], $this->exportRows('pttugasakhir/export?'.$this->tableQuery()));

        $this->assertSame(['1001'], array_column(array_slice($this->exportRows('pttugasakhir/export?'.$this->tableQuery('Budi')), 1), 1));

        $sorted = $this->tableQuery('', 4, 'desc');
        $exported = array_column(array_slice($this->exportRows('pttugasakhir/export?'.$sorted), 1), 1);
        $this->assertSame(['1002', '1001', '1003'], $exported);
        $listed = $this->getJson('pttugasakhir/listdataserver?draw=1&start=0&length=10&'.$sorted, ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->json('data');
        $this->assertSame($exported, array_column($listed, 'nim'));
    }

    public function test_only_pt_can_use_pt_export(): void
    {
        foreach (['admin', 'kepala', 'pemda', 'dpl', 'mahasiswa'] as $role) {
            $this->loginAs($role);
            $this->get('pttugasakhir/export')->assertRedirect(route('home'));
        }
    }
}
