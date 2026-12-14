<?php

namespace Tests\Feature;

use App\Models\Mahasiswa;
use App\Models\RealisasiKerja;
use App\Models\RencanaKerja;
use App\Models\Satuanpendidikan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DokumenKerjaLandingTest extends TestCase
{
    use RefreshDatabase;

    private Satuanpendidikan $pt;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(RencanaKerja::DISK);
        $this->pt = Satuanpendidikan::factory()->create(['nm_lemb' => 'Univ Dokumen']);
        Mahasiswa::factory()->create(['kodept' => $this->pt->npsn]);
    }

    private function dokumen(string $model, array $attributes = []): RencanaKerja|RealisasiKerja
    {
        $path = (str_contains($model, 'Rencana') ? 'rencana-kerja/' : 'realisasi-kerja/').Str::uuid().'.pdf';
        Storage::disk($model::DISK)->put($path, '%PDF-1.4 isi');
        $uploader = User::factory()->create(['name' => 'Pengunggah Rahasia']);

        return $model::factory()->forPt($this->pt->npsn)->create($attributes + ['file_path' => $path, 'uploaded_by' => $uploader->id]);
    }

    public function test_landing_shows_rencana_and_realisasi_columns_after_status(): void
    {
        $this->dokumen(RencanaKerja::class);
        $this->dokumen(RencanaKerja::class);

        $this->get(route('landing'))->assertOk()
            ->assertSeeInOrder(['Status Pelaksanaan KKN', 'Rencana Kerja', 'Realisasi Kerja'])
            ->assertSee('data-dokumen-url="'.route('login.dokumen-kerja').'"', false)
            ->assertSee('class="peserta-dokumen" data-kodept="'.$this->pt->npsn.'" data-jenis="rencana"', false)
            ->assertDontSee('data-jenis="realisasi"', false)
            ->assertSee('id="modalDokumenKerja"', false);
    }

    public function test_guest_gets_document_list_without_internal_fields(): void
    {
        $lama = $this->dokumen(RealisasiKerja::class, ['judul' => 'Realisasi Lama', 'keterangan' => '<b>Ket</b>']);
        $lama->forceFill(['created_at' => now()->subDays(3)])->save();
        $baru = $this->dokumen(RealisasiKerja::class, ['judul' => 'Realisasi Baru']);
        $this->dokumen(RencanaKerja::class, ['judul' => 'Bukan Realisasi']);
        RealisasiKerja::factory()->create(['judul' => 'PT Lain']);

        $res = $this->getJson(route('login.dokumen-kerja', ['kodept' => $this->pt->npsn, 'jenis' => 'realisasi']))
            ->assertOk()
            ->assertJsonPath('nama_pt', 'Univ Dokumen')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.judul', 'Realisasi Baru')
            ->assertJsonPath('data.1.keterangan', '<b>Ket</b>')
            ->assertJsonPath('data.0.url', route('login.dokumen-kerja.file', ['jenis' => 'realisasi', 'id' => $baru->id_realisasi_kerja]));

        $json = $res->getContent();
        $this->assertStringNotContainsString('realisasi-kerja/', $json);
        $this->assertStringNotContainsString('Pengunggah Rahasia', $json);
        $this->assertStringNotContainsString('PT Lain', $json);
        $this->assertStringNotContainsString('Bukan Realisasi', $json);
    }

    public function test_list_validates_params_and_unknown_pt(): void
    {
        $this->getJson(route('login.dokumen-kerja', ['kodept' => $this->pt->npsn, 'jenis' => 'tugasakhir']))->assertStatus(422)->assertJsonValidationErrors('jenis');
        $this->getJson(route('login.dokumen-kerja', ['kodept' => "x' or 1=1", 'jenis' => 'rencana']))->assertStatus(422)->assertJsonValidationErrors('kodept');
        // PT tanpa mahasiswa/DPL bukan peserta
        $bukanPeserta = Satuanpendidikan::factory()->create();
        $this->getJson(route('login.dokumen-kerja', ['kodept' => $bukanPeserta->npsn, 'jenis' => 'rencana']))->assertNotFound();
    }

    public function test_guest_can_view_pdf_inline(): void
    {
        $rencana = $this->dokumen(RencanaKerja::class, ['nama_file' => 'rencana.pdf']);

        $res = $this->get(route('login.dokumen-kerja.file', ['jenis' => 'rencana', 'id' => $rencana->id_rencana_kerja]))->assertOk();
        $this->assertSame('application/pdf', $res->headers->get('Content-Type'));
        $this->assertStringStartsWith('inline', (string) $res->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));
    }

    public function test_file_route_rejects_wrong_jenis_missing_file_and_non_pdf(): void
    {
        $rencana = $this->dokumen(RencanaKerja::class);

        // ID rencana dipakai di jenis realisasi
        $this->get(route('login.dokumen-kerja.file', ['jenis' => 'realisasi', 'id' => $rencana->id_rencana_kerja]))->assertNotFound();
        $this->get('login/dokumen-kerja/panduan/'.$rencana->id_rencana_kerja)->assertNotFound();
        $this->get('login/dokumen-kerja/rencana/bukan-uuid')->assertNotFound();

        Storage::disk(RencanaKerja::DISK)->delete($rencana->file_path);
        $this->get(route('login.dokumen-kerja.file', ['jenis' => 'rencana', 'id' => $rencana->id_rencana_kerja]))->assertNotFound();

        $bukanPdf = $this->dokumen(RencanaKerja::class, ['mime' => 'text/html']);
        $this->get(route('login.dokumen-kerja.file', ['jenis' => 'rencana', 'id' => $bukanPdf->id_rencana_kerja]))->assertNotFound();
        $data = $this->getJson(route('login.dokumen-kerja', ['kodept' => $this->pt->npsn, 'jenis' => 'rencana']))->json('data');
        $this->assertNull(collect($data)->firstWhere('judul', $bukanPdf->judul)['url']);
    }
}
