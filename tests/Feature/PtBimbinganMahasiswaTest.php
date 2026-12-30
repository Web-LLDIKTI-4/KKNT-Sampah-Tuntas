<?php

namespace Tests\Feature;

use App\Models\Dpl;
use App\Models\Dplmentoring;
use App\Models\Logbulanan;
use App\Models\Mahasiswa;
use App\Models\Satuanpendidikan;
use App\Models\Tugasakhir;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// PT melihat rekap DPL & mahasiswa bimbingannya (read-only, hanya PT sendiri)
class PtBimbinganMahasiswaTest extends TestCase
{
    use RefreshDatabase;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    private const LIST = 'admmentoring/listdataserver?draw=1&start=0&length=10';

    private Dpl $own;

    private Dpl $foreign;

    private Mahasiswa $ownMhs;

    private Dplmentoring $ownRow;

    protected function setUp(): void
    {
        parent::setUp();

        $ptA = Satuanpendidikan::factory()->create();
        $ptB = Satuanpendidikan::factory()->create();
        $this->own = Dpl::factory()->create(['nama' => 'Andi Dosen', 'kodept' => $ptA->npsn]);
        $this->foreign = Dpl::factory()->create(['nama' => 'Budi Dosen', 'kodept' => $ptB->npsn]);
        $this->ownMhs = Mahasiswa::factory()->create(['nama' => 'Mhs Alfa', 'kodept' => $ptA->npsn]);
        $this->ownRow = $this->assign($this->ownMhs, $this->own);
        $this->assign(Mahasiswa::factory()->create(['nama' => 'Mhs Beta', 'kodept' => $ptB->npsn]), $this->foreign);

        $this->loginAs('pt', ['email' => $ptA->npsn]);
    }

    private function assign(Mahasiswa $mhs, Dpl $dpl): Dplmentoring
    {
        return Dplmentoring::create(['email_mahasiswa' => $mhs->email, 'email_dpl' => $dpl->email]);
    }

    private function names(string $query = ''): array
    {
        return array_column($this->getJson(self::LIST.$query, self::AJAX)->assertOk()->json('data'), 'nama');
    }

    public function test_menu_dan_halaman_tampil_tanpa_aksi_kelola(): void
    {
        $this->get('home')->assertOk()
            ->assertSee('href="'.route('admmentoring.index').'"', false)->assertSee('Bimbingan Mahasiswa');
        $this->get('admmentoring')->assertOk()->assertDontSee(route('admmentoring.tambah'), false);
        $this->get('admmentoring/listdata')->assertOk()
            ->assertSee('Andi Dosen')->assertDontSee('Budi Dosen')
            ->assertDontSee('filterPt')->assertDontSee("data: 'action'", false);
    }

    public function test_daftar_hanya_mahasiswa_milik_pt(): void
    {
        $row = $this->getJson(self::LIST, self::AJAX)->assertOk()
            ->assertJsonPath('recordsTotal', 1)->json('data.0');

        $this->assertSame(['Mhs Alfa', 'Andi Dosen', ''], [$row['nama'], $row['nama_dpl'], $row['action']]);
    }

    public function test_filter_tidak_bisa_membuka_data_pt_lain(): void
    {
        $this->assertSame(['Mhs Alfa'], $this->names('&email_dpl='.urlencode($this->own->email)));
        $this->assertSame([], $this->names('&email_dpl='.urlencode($this->foreign->email)));
        $this->assertSame([], $this->names('&kodept='.$this->foreign->kodept));
    }

    public function test_email_mahasiswa_kembar_tidak_membawa_data_pt_lain(): void
    {
        Mahasiswa::factory()->create(['nama' => 'Kembar', 'email' => $this->ownMhs->email, 'kodept' => $this->foreign->kodept]);

        $this->assertSame(['Mhs Alfa'], $this->names());
    }

    private function nilai(Mahasiswa $mhs, array $bulanan, array $akhir): void
    {
        foreach ($bulanan as $bulan => $nilai) {
            Logbulanan::factory()->create(['email' => $mhs->email, 'bulan' => $bulan, 'nilai' => $nilai]);
        }
        foreach ($akhir as $i => $nilai) {
            Tugasakhir::factory()->create(['email' => $mhs->email, 'nilai_dpl' => $nilai, 'created_at' => now()->addMinutes($i)]);
        }
    }

    public function test_nilai_tampil_untuk_pt(): void
    {
        $this->get('admmentoring/listdata')->assertSee('Rata-rata Nilai Log Bulanan')->assertSee('Nilai Laporan Akhir');

        $row = $this->getJson(self::LIST, self::AJAX)->assertOk()->json('data.0');
        $this->assertNull($row['avg_nilai_bulanan']);
        $this->assertNull($row['nilai_tugasakhir']);

        // Bulan belum dinilai diabaikan; laporan akhir memakai yang terbaru
        $this->nilai($this->ownMhs, [1 => '80', 2 => '90', 3 => '90', 4 => null], [60, 75]);

        $row = $this->getJson(self::LIST, self::AJAX)->assertOk()->json('data.0');
        $this->assertEquals(86.67, $row['avg_nilai_bulanan']);
        $this->assertEquals(75, $row['nilai_tugasakhir']);
    }

    public function test_nilai_bisa_diurutkan(): void
    {
        $lain = Mahasiswa::factory()->create(['nama' => 'Mhs Gama', 'kodept' => $this->own->kodept]);
        $this->assign($lain, $this->own);
        $this->nilai($this->ownMhs, [1 => '100'], [50]);
        $this->nilai($lain, [1 => '90'], [95]);

        foreach (['avg_nilai_bulanan' => ['Mhs Gama', 'Mhs Alfa'], 'nilai_tugasakhir' => ['Mhs Alfa', 'Mhs Gama']] as $kolom => $urut) {
            $query = fn (string $dir) => '&'.http_build_query([
                'columns' => [
                    ['data' => $kolom, 'name' => $kolom, 'searchable' => 'false', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']],
                ],
                'order' => [['column' => 0, 'dir' => $dir]],
            ]);
            $this->assertSame($urut, $this->names($query('asc')), $kolom);
            $this->assertSame(array_reverse($urut), $this->names($query('desc')), $kolom);
        }
    }

    // [halaman, endpoint, kolom nilai]
    private const TABEL_LAIN = [
        ['pttugasakhir/listdata', 'pttugasakhir/listdataserver', 'nilai_tugasakhir'],
        ['admlogbulanan/listdatagroup', 'admlogbulanan/listdatagrouping', 'avg_nilai_bulanan'],
    ];

    public function test_nilai_tampil_dan_bisa_diurutkan_di_laporan_akhir_dan_log_bulanan(): void
    {
        $lain = Mahasiswa::factory()->create(['nama' => 'Mhs Gama', 'kodept' => $this->own->kodept]);
        Mahasiswa::factory()->create(['nama' => 'Mhs Kosong', 'kodept' => $this->own->kodept]);
        $this->nilai($this->ownMhs, [1 => '80', 2 => '90', 3 => '90', 4 => null], [60, 75]);
        $this->nilai($lain, [1 => '100'], [95]);
        $harapan = [
            'nilai_tugasakhir' => ['Mhs Alfa' => 75, 'Mhs Gama' => 95, 'Mhs Kosong' => null],
            'avg_nilai_bulanan' => ['Mhs Alfa' => 86.67, 'Mhs Gama' => 100, 'Mhs Kosong' => null],
        ];

        foreach (self::TABEL_LAIN as [$halaman, $endpoint, $kolom]) {
            $this->get($halaman)->assertOk()->assertSee("data: '$kolom'", false);
            foreach (['asc' => ['Mhs Kosong', 'Mhs Alfa', 'Mhs Gama'], 'desc' => ['Mhs Gama', 'Mhs Alfa', 'Mhs Kosong']] as $dir => $urut) {
                $rows = $this->getJson($endpoint.'?'.http_build_query([
                    'draw' => 1, 'start' => 0, 'length' => 10,
                    'columns' => [['data' => $kolom, 'name' => $kolom, 'searchable' => 'false', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']]],
                    'order' => [['column' => 0, 'dir' => $dir]],
                ]), self::AJAX)->assertOk()->assertJsonMissingPath('error')->json('data');
                $this->assertSame($urut, array_column($rows, 'nama'), "$kolom $dir");
                $this->assertEquals($harapan[$kolom], array_column($rows, $kolom, 'nama'));
            }
        }
    }

    public function test_nilai_log_bulanan_tidak_ada_untuk_role_lain(): void
    {
        $this->loginAs('admin');

        $this->get('admlogbulanan/listdatagroup')->assertOk()->assertDontSee('avg_nilai_bulanan');
        $row = $this->getJson('admlogbulanan/listdatagrouping?draw=1&start=0&length=10', self::AJAX)->assertOk()->json('data.0');
        $this->assertArrayNotHasKey('avg_nilai_bulanan', $row);
    }

    public function test_kolom_nilai_tidak_ada_untuk_admin(): void
    {
        $this->loginAs('admin');

        $this->get('admmentoring/listdata')->assertOk()->assertDontSee('Nilai Laporan Akhir');
        $this->assertArrayNotHasKey('nilai_tugasakhir', $this->getJson(self::LIST, self::AJAX)->assertOk()->json('data.0'));
    }

    public function test_pt_tidak_bisa_mengelola_penugasan(): void
    {
        $baru = Mahasiswa::factory()->create(['kodept' => $this->own->kodept]);

        $this->get('admmentoring/tambah')->assertForbidden();
        $this->get('admmentoring/kandidat/'.$this->own->id_dpl)->assertForbidden();
        $this->put('admmentoring/insert', ['id_dpl' => $this->own->id_dpl, 'createuser' => $baru->email])->assertForbidden();
        $this->put('admmentoring/destroy', ['id_mentoring' => $this->ownRow->id_mentoring])->assertForbidden();

        $this->assertDatabaseCount('dpl_mentoring', 2);
    }

    public function test_tombol_aksi_data_dpl_hanya_untuk_pt(): void
    {
        $url = 'ptdpl/listdataserver?draw=1&start=0&length=10';
        $this->get('ptdpl/listdata')->assertOk()->assertSee('Aksi');
        $rows = $this->getJson($url, self::AJAX)->assertOk()->json('data');
        $this->assertCount(1, $rows);
        $this->assertStringContainsString('data-src="'.route('admmentoring.mahasiswa', $this->own->id_dpl).'"', $rows[0]['action']);

        foreach (['kepala', 'pemda'] as $role) {
            $this->loginAs($role);
            $this->get('ptdpl/listdata')->assertOk()->assertDontSee('Aksi');
            $this->assertArrayNotHasKey('action', $this->getJson($url, self::AJAX)->assertOk()->json('data.0'));
            $this->get(route('admmentoring.mahasiswa', $this->own->id_dpl))->assertForbidden();
        }
    }

    public function test_daftar_mahasiswa_per_dpl(): void
    {
        $url = route('admmentoring.mahasiswa', $this->own->id_dpl);
        $this->nilai($this->ownMhs, [1 => '80', 2 => '90', 3 => '90'], [75]);
        // DPL lain di PT yang sama, dan mahasiswa PT lain pada DPL ini, tidak ikut tampil
        $dplLain = Dpl::factory()->create(['kodept' => $this->own->kodept]);
        $this->assign(Mahasiswa::factory()->create(['nama' => 'Mhs Gama', 'kodept' => $this->own->kodept]), $dplLain);
        $this->assign(Mahasiswa::factory()->create(['nama' => 'Mhs Delta', 'kodept' => $this->foreign->kodept]), $this->own);

        $this->get($url)->assertOk()
            ->assertSee(['Andi Dosen', '1 mahasiswa', $this->ownMhs->nim, 'Mhs Alfa', '86.67', '75'])
            ->assertDontSee('Mhs Beta')->assertDontSee('Mhs Gama')->assertDontSee('Mhs Delta');

        $kosong = Dpl::factory()->create(['kodept' => $this->own->kodept]);
        $this->get(route('admmentoring.mahasiswa', $kosong->id_dpl))->assertOk()->assertSee('belum memiliki mahasiswa bimbingan');
    }

    public function test_daftar_mahasiswa_dpl_pt_lain_tidak_bisa_dibuka(): void
    {
        $this->get(route('admmentoring.mahasiswa', $this->foreign->id_dpl))->assertNotFound();
        $this->get('admmentoring/mahasiswa/bukan-uuid')->assertNotFound();

        foreach (['dpl', 'mahasiswa'] as $role) {
            $this->loginAs($role);
            $this->get(route('admmentoring.mahasiswa', $this->own->id_dpl))->assertForbidden();
        }
    }
}
