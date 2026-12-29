<?php

namespace Tests\Feature;

use App\Models\Dpl;
use App\Models\Dpllaporan;
use App\Models\Satuanpendidikan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PtLogBulananDplTest extends TestCase
{
    use RefreshDatabase;

    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

    private Dpl $own;

    private Dpl $foreign;

    protected function setUp(): void
    {
        parent::setUp();

        $ptA = Satuanpendidikan::factory()->create();
        $ptB = Satuanpendidikan::factory()->create();
        $this->own = $this->dpl('Andi Dosen', $ptA->npsn, 'laporan-pt-a');
        $this->foreign = $this->dpl('Budi Dosen', $ptB->npsn, 'laporan-pt-b');
        $this->dpl('Citra Dosen', null, 'laporan-tanpa-pt');

        $this->loginAs('pt', ['email' => $ptA->npsn]);
    }

    private function dpl(string $name, ?string $kodept, string $deskripsi): Dpl
    {
        $user = User::factory()->role('dpl')->create(['name' => $name]);
        $dpl = Dpl::factory()->create(['email' => $user->email, 'kodept' => $kodept]);
        Dpllaporan::factory()->create(['email' => $dpl->email, 'deskripsi' => $deskripsi]);

        return $dpl;
    }

    public function test_menu_hanya_tampil_untuk_admin_dan_pt(): void
    {
        $link = 'href="'.url('admlaporandpl').'"';

        $this->get('home')->assertOk()->assertSee($link, false)->assertSee('Log Bulanan DPL');
        $this->get('admlaporandpl')->assertOk();
        $this->get('admlaporandpl/listdatagroup')->assertOk();

        foreach (['kepala', 'pemda', 'dpl', 'mahasiswa'] as $role) {
            $this->loginAs($role);
            $this->get('home')->assertDontSee($link, false);
            $this->get('admlaporandpl')->assertRedirect(route('home'));
        }
    }

    public function test_daftar_hanya_berisi_dpl_milik_pt(): void
    {
        $res = $this->getJson('admlaporandpl/listdatagrouping?draw=1&start=0&length=10', self::AJAX)
            ->assertOk()->assertJsonPath('recordsTotal', 1);

        $this->assertSame(['Andi Dosen'], array_column($res->json('data'), 'nama_dpl'));
        $this->assertSame(1, (int) $res->json('data.0.count_log'));
    }

    public function test_detail_dan_export_dpl_milik_pt(): void
    {
        $email = rawurlencode($this->own->email);

        $this->get("admlaporandpl/listdata/$email")->assertOk();
        $res = $this->getJson("admlaporandpl/listdataserver/$email?draw=1&start=0&length=10", self::AJAX)
            ->assertOk()->assertJsonPath('recordsTotal', 1);
        $this->assertStringContainsString('laporan-pt-a', $res->json('data.0.deskripsi'));
        $this->get("admlaporandpl/export/$email")->assertOk();
    }

    public function test_detail_dan_export_dpl_pt_lain_404(): void
    {
        foreach ([$this->foreign->email, 'tidakada@uji.test'] as $email) {
            $email = rawurlencode($email);

            $this->get("admlaporandpl/listdata/$email")->assertNotFound();
            $this->getJson("admlaporandpl/listdataserver/$email?draw=1", self::AJAX)->assertNotFound();
            $this->get("admlaporandpl/export/$email")->assertNotFound();
        }
    }
}
