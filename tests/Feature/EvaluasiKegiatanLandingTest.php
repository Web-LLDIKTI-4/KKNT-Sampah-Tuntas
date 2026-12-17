<?php

namespace Tests\Feature;

use App\Models\Evaluasikegiatan;
use App\Models\Evaluasikegiatanjawaban;
use App\Models\Mahasiswa;
use App\Models\Satuanpendidikan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EvaluasiKegiatanLandingTest extends TestCase
{
    use RefreshDatabase;

    private Satuanpendidikan $pt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pt = Satuanpendidikan::factory()->create(['nm_lemb' => 'Univ Evaluasi']);
        Mahasiswa::factory()->create(['kodept' => $this->pt->npsn]);
    }

    private function jawab(Evaluasikegiatan $evaluasi, ?string $jawaban, string $kodept, int $tahun = 2026): void
    {
        Evaluasikegiatanjawaban::create([
            'id_evaluasi' => $evaluasi->id_evaluasi,
            'jawaban' => $jawaban,
            'tahun' => $tahun,
            'kodept' => $kodept,
            'user' => $kodept,
        ]);
    }

    public function test_landing_shows_evaluasi_column_button_only_when_answered(): void
    {
        $kosong = Satuanpendidikan::factory()->create();
        Mahasiswa::factory()->create(['kodept' => $kosong->npsn]);
        $this->jawab(Evaluasikegiatan::factory()->create(), 'Berjalan baik', $this->pt->npsn);
        $this->jawab(Evaluasikegiatan::factory()->create(), null, $kosong->npsn);

        $this->get(route('landing'))->assertOk()
            ->assertSeeInOrder(['Rencana Kerja', 'Realisasi Kerja', 'Evaluasi Kegiatan'])
            ->assertSee('data-evaluasi-url="'.route('login.evaluasi-kegiatan').'"', false)
            ->assertSee('peserta-evaluasi" data-kodept="'.$this->pt->npsn.'"', false)
            ->assertDontSee('peserta-evaluasi" data-kodept="'.$kosong->npsn.'"', false)
            ->assertSee('id="modalEvaluasiKegiatan"', false);
    }

    public function test_guest_gets_answers_of_that_pt_only_with_sanitized_question(): void
    {
        $lama = Evaluasikegiatan::factory()->create(['pertanyaan' => '<p onclick="x()">Kendala?</p><script>alert(1)</script>']);
        $baru = Evaluasikegiatan::factory()->create(['pertanyaan' => 'Saran?']);
        $this->jawab($lama, 'Jawaban 2025', $this->pt->npsn, 2025);
        $this->jawab($baru, "Baris 1\n<b>Baris 2</b>", $this->pt->npsn);
        $this->jawab($lama, null, $this->pt->npsn);
        $this->jawab($lama, 'Jawaban PT Lain', 'LAIN01');

        $res = $this->getJson(route('login.evaluasi-kegiatan', ['kodept' => $this->pt->npsn]))
            ->assertOk()
            ->assertJsonPath('nama_pt', 'Univ Evaluasi')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.tahun', '2026')
            ->assertJsonPath('data.0.jawaban', "Baris 1\n<b>Baris 2</b>")
            ->assertJsonPath('data.1.tahun', '2025')
            ->assertJsonPath('data.1.pertanyaan', '<p>Kendala?</p>');

        $json = $res->getContent();
        $this->assertStringNotContainsString('Jawaban PT Lain', $json);
        $this->assertStringNotContainsString('onclick', $json);
        $this->assertStringNotContainsString('alert', $json);
        $this->assertStringNotContainsString('"user"', $json);
    }

    public function test_validates_kodept_and_unknown_pt(): void
    {
        $this->getJson(route('login.evaluasi-kegiatan'))->assertStatus(422)->assertJsonValidationErrors('kodept');
        $this->getJson(route('login.evaluasi-kegiatan', ['kodept' => "x' or 1=1"]))->assertStatus(422)->assertJsonValidationErrors('kodept');
        $bukanPeserta = Satuanpendidikan::factory()->create();
        $this->getJson(route('login.evaluasi-kegiatan', ['kodept' => $bukanPeserta->npsn]))->assertNotFound();
    }
}
