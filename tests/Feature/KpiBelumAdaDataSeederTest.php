<?php

namespace Tests\Feature;

use App\Services\PenguranganSampahService;
use Database\Seeders\KpiBelumAdaDataCleanupSeeder;
use Database\Seeders\KpiBelumAdaDataSeeder;
use Database\Seeders\WilayahSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class KpiBelumAdaDataSeederTest extends TestCase
{
    use RefreshDatabase;

    private function counts(): array
    {
        return collect(['lokasi_program', 'kecamatan', 'desa', 'pic_dlh', 'ref_satuanpendidikan', 'dpl', 'mahasiswa', 'mahasiswa_lokasi', 'pj_desa'])
            ->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
    }

    public function test_seeder_shows_every_empty_case_and_is_idempotent(): void
    {
        $this->seed(WilayahSeeder::class);
        $this->seed(KpiBelumAdaDataSeeder::class);
        $pertama = $this->counts();
        $this->seed(KpiBelumAdaDataSeeder::class);
        $this->assertSame($pertama, $this->counts());

        $data = app(PenguranganSampahService::class)->capaianKpiKelurahan(PenguranganSampahService::SEMUA_BULAN);
        $this->assertSame([['049904', 5, 1]], $data['tanpaLokasi']->pt->map(fn ($p) => [$p->kodept, $p->jumlah_mahasiswa, $p->jumlah_dpl])->all());
        $kel = $data['kelurahan'];
        $this->assertCount(17, $kel);
        $ringkas = fn (string $awalan) => ($r = $kel->first(fn ($k) => str_starts_with($k->desa, $awalan)))
            ? [$r->kab_kota, $r->pt->map(fn ($p) => [$p->kodept, $p->jumlah_mahasiswa, $p->jumlah_dpl, $p->ada_data])->all()] : null;

        $this->assertSame(['Kota Bandung', []], $ringkas('Sekeloa'));
        $this->assertSame(['Kota Bandung', [['049901', 4, 1, false]]], $ringkas('Sadang Serang'));
        $this->assertSame(['Kota Bandung', [['049902', 3, 1, false]]], $ringkas('Lebak Siliwangi'));
        $this->assertSame(['Kota Bandung', [['049903', 2, 1, false]]], $ringkas('Dago'));
        $this->assertSame(['Kota Bandung', []], $ringkas('Ciumbuleuit'));
        $this->assertSame([null, []], $ringkas('Kelurahan Contoh'));
    }

    public function test_cleanup_restores_previous_state(): void
    {
        $this->seed(WilayahSeeder::class);
        $awal = $this->counts();
        $this->seed(KpiBelumAdaDataSeeder::class);
        $this->assertNotSame($awal, $this->counts());
        $this->seed(KpiBelumAdaDataCleanupSeeder::class);
        $this->assertSame($awal, $this->counts());
    }

    public function test_seeder_is_rejected_outside_local_and_testing(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $this->expectException(RuntimeException::class);
        (new KpiBelumAdaDataSeeder)->run();
    }
}
