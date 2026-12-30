<?php

namespace Tests\Feature\Dpl;

use App\Models\Dplmentoring;
use App\Models\KategoriKegiatan;
use App\Models\Logbulanan;
use App\Models\Logkegiatan;
use App\Models\Mahasiswa;
use App\Models\Tugasakhir;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ReadsXlsx;
use Tests\TestCase;

class ReportGradingTest extends TestCase
{
    use ReadsXlsx;
    use RefreshDatabase;

    private array $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

    private function bimbingan($dpl): Mahasiswa
    {
        $mhs = Mahasiswa::factory()->create();
        Dplmentoring::create(['email_mahasiswa' => $mhs->email, 'email_dpl' => $dpl->email]);

        return $mhs;
    }

    public function test_dpl_group_list_contains_only_mentees_with_counts(): void
    {
        $dpl = $this->loginAs('dpl');
        $mhs = $this->bimbingan($dpl);
        Logkegiatan::factory()->count(3)->create(['email' => $mhs->email]);
        Mahasiswa::factory()->create();

        $this->getJson('admlogkegiatan/listdatagrouping?draw=1&start=0&length=10', $this->ajax)
            ->assertOk()->assertJsonPath('recordsTotal', 1)->assertJsonPath('data.0.count_log', 3);
    }

    public function test_dpl_cannot_read_or_export_other_students_logs_by_email(): void
    {
        $this->loginAs('dpl');
        $lain = Mahasiswa::factory()->create();

        foreach (['admlogkegiatan', 'admlogbulanan', 'admlogkehadiran'] as $prefix) {
            $this->getJson("$prefix/listdataserver/{$lain->email}?draw=1&start=0&length=10", $this->ajax)->assertNotFound();
            $this->get("$prefix/export/{$lain->email}")->assertNotFound();
        }
    }

    public function test_admin_can_read_any_student_logs(): void
    {
        $this->loginAs('admin');
        $mhs = Mahasiswa::factory()->create();
        Logkegiatan::factory()->create(['email' => $mhs->email]);

        $this->getJson("admlogkegiatan/listdataserver/{$mhs->email}?draw=1&start=0&length=10", $this->ajax)
            ->assertOk()->assertJsonPath('recordsTotal', 1);
    }

    public function test_student_log_detail_and_export_use_daily_log_columns(): void
    {
        $this->loginAs('admin');
        $mhs = Mahasiswa::factory()->create();
        $kategori = KategoriKegiatan::factory()->create(['nama_kategori' => 'Pengelolaan Sampah']);
        $log = Logkegiatan::factory()->create([
            'email' => $mhs->email,
            'tanggal' => '2026-10-01',
            'nama_aktivitas' => 'Bersih desa',
            'deskripsi' => '<p>Membersihkan lingkungan</p>',
            'volume' => '2',
            'satuan' => 'kegiatan',
            'id_kategori' => $kategori->id_kategori,
            'tautan' => 'https://example.test/bukti',
        ]);

        $row = $this->getJson("admlogkegiatan/listdataserver/{$mhs->email}?draw=1&start=0&length=10", $this->ajax)
            ->assertOk()
            ->json('data.0');

        $this->assertSame('Membersihkan lingkungan', strip_tags($row['deskripsi']));
        $this->assertSame('2', (string) $row['volume']);
        $this->assertSame('kegiatan', $row['satuan']);
        $this->assertSame('Pengelolaan Sampah', $row['nama_kategori']);
        $this->assertSame('<a href="https://example.test/bukti" target="_blank" rel="noopener noreferrer">Lihat bukti</a>', $row['tautan']);

        $ws = $this->xlsxFromResponse($this->get("admlogkegiatan/export/{$mhs->email}"), '/filename=log_aktivitas_mahasiswa_.+\.xlsx/');
        $this->assertSame([
            'No.', 'Tanggal', 'Kategori Kegiatan', 'Nama Aktivitas', 'Deskripsi Kegiatan', 'Volume/Kuantitas Output', 'Satuan', 'Tautan Bukti',
        ], $this->headerRow($ws));
        $rows = $this->dataRows($ws);
        $this->assertCount(1, $rows);
        $this->assertEquals([
            1, '01-10-2026', 'Pengelolaan Sampah', 'Bersih desa', 'Membersihkan lingkungan', '2',
            'kegiatan', 'https://example.test/bukti',
        ], $rows[0]);
    }

    public function test_only_mentor_dpl_can_grade_log_bulanan(): void
    {
        $dpl = $this->loginAs('dpl');
        $milik = Logbulanan::factory()->create(['email' => $this->bimbingan($dpl)->email, 'nilai' => null]);
        $lain = Logbulanan::factory()->create(['email' => Mahasiswa::factory()->create()->email, 'nilai' => null]);

        $this->put('admlogbulanan/updatenilai', ['id_logbulanan' => $lain->id_logbulanan, 'nilai' => '80'])->assertForbidden();
        foreach (['', 'abc', '-1', '100.01', '101', '86.875', '1e1'] as $invalid) {
            $this->put('admlogbulanan/updatenilai', ['id_logbulanan' => $milik->id_logbulanan, 'nilai' => $invalid])
                ->assertJsonValidationErrors('nilai', 'errors');
        }
        $this->assertNull($milik->fresh()->nilai);
        $this->put('admlogbulanan/updatenilai', ['id_logbulanan' => $milik->id_logbulanan, 'nilai' => '80', 'hasil_verifikasi' => 'Baik'])
            ->assertJson(['success' => true]);

        $this->assertSame('80', $milik->fresh()->nilai);
        $this->assertNull($lain->fresh()->nilai);
    }

    public function test_log_bulanan_grade_accepts_decimals_between_0_and_100(): void
    {
        $dpl = $this->loginAs('dpl');
        $log = Logbulanan::factory()->create(['email' => $this->bimbingan($dpl)->email, 'nilai' => null]);

        $this->get('admlogbulanan/formpenilaian/'.$log->id_logbulanan)->assertOk()
            ->assertSee('type="number" name="nilai"', false)->assertDontSee('<select', false);

        foreach (['0' => '0', '-0' => '0', '86.87' => '86.87', '87.5' => '87.5', '087.50' => '87.5', '100.00' => '100'] as $input => $stored) {
            $this->put('admlogbulanan/updatenilai', ['id_logbulanan' => $log->id_logbulanan, 'nilai' => (string) $input])
                ->assertJson(['success' => true]);
            $this->assertSame($stored, $log->fresh()->nilai);
        }
    }

    public function test_verification_note_is_shown_escaped_in_detail_and_rekap(): void
    {
        $dpl = $this->loginAs('dpl');
        $email = $this->bimbingan($dpl)->email;
        Logbulanan::factory()->create(['email' => $email, 'nilai' => '86.87', 'hasil_verifikasi' => 'Bagus <script>x</script>']);
        $escaped = 'Bagus &lt;script&gt;x&lt;/script&gt;';

        $this->get('admlogbulanan/listdata/'.$email)->assertOk()->assertSee('Catatan Hasil Verifikasi');
        $this->getJson('admlogbulanan/listdataserver/'.$email.'?draw=1', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJsonPath('data.0.hasil_verifikasi', $escaped);
        $action = $this->getJson('admlogbulanan/listdataserver/'.$email.'?draw=1', ['X-Requested-With' => 'XMLHttpRequest'])->json('data.0.action');
        $this->assertStringStartsWith('86.87 ', $action);
        $this->assertStringContainsString('Edit', $action);
        $this->get('dplmentoring/rekapnilai/'.base64_encode($email))->assertOk()
            ->assertSee('Catatan Hasil Verifikasi')->assertSee('86.87')->assertSee($escaped, false);
    }

    public function test_mentor_dpl_can_edit_saved_grade_but_others_only_see_it(): void
    {
        $dpl = $this->loginAs('dpl');
        $mhs = $this->bimbingan($dpl);
        $mhs->update(['kodept' => '900001']);
        $log = Logbulanan::factory()->create(['email' => $mhs->email, 'nilai' => '8.75', 'hasil_verifikasi' => 'Lama']);

        $this->get('admlogbulanan/formpenilaian/'.$log->id_logbulanan)->assertOk()
            ->assertSee('value="8.75"', false)->assertSee('Lama')->assertSee('data-ajax-form', false);
        $this->put('admlogbulanan/updatenilai', ['id_logbulanan' => $log->id_logbulanan, 'nilai' => '87.5', 'hasil_verifikasi' => 'Baru'])
            ->assertJson(['success' => true]);
        $this->assertSame(['87.5', 'Baru'], [$log->fresh()->nilai, $log->fresh()->hasil_verifikasi]);

        // Role lain hanya melihat nilai, tanpa tombol
        $this->loginAs('pt', ['email' => $mhs->kodept]);
        $this->getJson('admlogbulanan/listdataserver/'.$mhs->email.'?draw=1', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJsonPath('data.0.action', '87.5');
        $this->put('admlogbulanan/updatenilai', ['id_logbulanan' => $log->id_logbulanan, 'nilai' => '10']);
        $this->loginAs('dpl');
        $this->put('admlogbulanan/updatenilai', ['id_logbulanan' => $log->id_logbulanan, 'nilai' => '10'])->assertForbidden();
        $this->assertSame('87.5', $log->fresh()->nilai);
    }

    public function test_tugas_akhir_grade_accepts_decimals_and_is_shown_everywhere(): void
    {
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $dpl = $this->loginAs('dpl');
        $mhs = $this->bimbingan($dpl);
        $mhs->update(['kodept' => '900001']);
        $ta = Tugasakhir::factory()->create(['email' => $mhs->email]);

        foreach (['', 'abc', '-1', '100.01', '86.875'] as $invalid) {
            $this->put('dpllaptugasakhir/nilai', ['id_tugasakhir' => $ta->id_tugasakhir, 'nilai_dpl' => $invalid])
                ->assertJsonValidationErrors('nilai_dpl', 'errors');
        }
        foreach (['0' => 0.0, '100' => 100.0, '87.5' => 87.5, '86.87' => 86.87] as $input => $stored) {
            $this->put('dpllaptugasakhir/nilai', ['id_tugasakhir' => $ta->id_tugasakhir, 'nilai_dpl' => (string) $input])
                ->assertJson(['success' => true]);
            $this->assertSame($stored, $ta->fresh()->nilai_dpl);
        }
        $this->assertStringContainsString('value="86.87"', $this->getJson('dpllaptugasakhir/listdataserver?draw=1', $ajax)->json('data.0.action'));

        $this->loginAs('pt', ['email' => $mhs->kodept]);
        $this->assertEquals(86.87, $this->getJson('pttugasakhir/listdataserver?draw=1', $ajax)->assertOk()->json('data.0.nilai_tugasakhir'));

        // Bilangan bulat tetap tampil tanpa ".00", termasuk lewat subquery
        $ta->update(['nilai_dpl' => 80]);
        $this->assertEquals('80', $this->getJson('pttugasakhir/listdataserver?draw=1', $ajax)->json('data.0.nilai_tugasakhir'));
        $nilai = Mahasiswa::whereKey($mhs->id_mahasiswa)->select(['n' => Tugasakhir::nilaiTerbaru('mahasiswa.email')])->value('n');
        $this->assertSame('80', (string) $nilai);
    }

    public function test_only_mentor_dpl_can_grade_tugas_akhir(): void
    {
        $dpl = $this->loginAs('dpl');
        $milik = Tugasakhir::factory()->create(['email' => $this->bimbingan($dpl)->email]);
        $lain = Tugasakhir::factory()->create(['email' => Mahasiswa::factory()->create()->email]);

        $this->put('dpllaptugasakhir/nilai', ['id_tugasakhir' => $lain->id_tugasakhir, 'nilai_dpl' => 90])->assertNotFound();
        $this->put('dpllaptugasakhir/nilai', ['id_tugasakhir' => $milik->id_tugasakhir, 'nilai_dpl' => 150])
            ->assertJsonValidationErrors('nilai_dpl', 'errors');
        $this->put('dpllaptugasakhir/nilai', ['id_tugasakhir' => $milik->id_tugasakhir, 'nilai_dpl' => 90])
            ->assertJson(['success' => true]);

        $this->assertSame(90.0, $milik->fresh()->nilai_dpl);
        $this->assertNull($lain->fresh()->nilai_dpl);
    }

    public function test_dpl_laporan_uses_shared_monthly_rules(): void
    {
        $this->loginAs('dpl');

        $this->put('dpllaporan/insert', ['bulan' => 3, 'tahun' => date('Y'), 'deskripsi' => 'terlalu pendek'])
            ->assertJsonPath('errors.deskripsi.0', 'Deskripsi minimal 200 kata!');
        $this->put('dpllaporan/insert', ['bulan' => 3, 'tahun' => date('Y'), 'deskripsi' => str_repeat('kata ', 200)])
            ->assertJson(['success' => true]);
    }
}
