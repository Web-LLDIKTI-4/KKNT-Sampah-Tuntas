<?php

namespace Tests\Feature\Mahasiswa;

use App\Models\Dplmentoring;
use App\Models\Logkegiatan;
use App\Models\Mahasiswa;
use App\Models\PelaksanaanKkn;
use App\Models\PendataanPemilahanSampah;
use App\Models\Satuanpendidikan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Tests\Concerns\ReadsXlsx;
use App\Services\LogHarianService;
use Tests\TestCase;

class PendataanPemilahanSampahTest extends TestCase
{
    use ReadsXlsx;
    use RefreshDatabase;

    private array $ajax = ['X-Requested-With' => 'XMLHttpRequest'];

    private function payload(array $override = []): array
    {
        return $override + [
            'tanggal' => today()->toDateString(),
            'nama_kepala_keluarga' => 'Budi Santoso',
            'jumlah_anggota_keluarga' => 4,
            'alamat_rumah' => 'Jl. Melati No. 5',
            'rt' => '003',
            'rw' => '007',
            'memilah' => '1',
            'organik_kg' => 2.5,
            'anorganik_kg' => 1.25,
            'residu_kg' => 0,
        ];
    }

    public function test_mahasiswa_can_add_edit_and_delete_population_waste_data(): void
    {
        $user = $this->loginAs('mahasiswa');
        $this->get('pendataanpemilahan')->assertOk()->assertSee('Pendataan Sampah Penduduk');

        // Create hanya lewat Log Harian
        $this->get('pendataanpemilahan/tambah')->assertNotFound();
        $this->put('pendataanpemilahan/insert', $this->payload())->assertNotFound();
        $this->put('logkegiatan/insert', $this->payload(['mode' => 'pendataan']))->assertJson(['success' => true]);
        $data = PendataanPemilahanSampah::where('email', $user->email)->firstOrFail();
        $this->assertTrue(Str::isUuid($data->id_pendataan));
        $this->assertSame('Budi Santoso', $data->nama_kepala_keluarga);
        $this->assertSame(4, $data->jumlah_anggota_keluarga);
        $this->assertSame(2.5, $data->organik_kg);

        $this->put('pendataanpemilahan/update', $this->payload([
            'id_pendataan' => $data->id_pendataan,
            'memilah' => '0',
            'rt' => '009',
        ]))->assertJson(['success' => true]);
        $this->assertFalse($data->fresh()->memilah);
        $this->assertSame('009', $data->fresh()->rt);

        $this->put('pendataanpemilahan/destroy', ['id_pendataan' => $data->id_pendataan])->assertJson(['success' => true]);
        $this->assertDatabaseMissing('pendataan_pemilahan_sampah', ['id_pendataan' => $data->id_pendataan]);
    }

    public function test_form_requires_all_survey_fields_and_rejects_invalid_input(): void
    {
        $this->loginAs('mahasiswa');

        $this->put('logkegiatan/insert', [])->assertJsonValidationErrors(['tanggal', 'mode'], 'errors');
        $this->put('logkegiatan/insert', ['mode' => 'pendataan'])
            ->assertJsonValidationErrors([
                'tanggal', 'nama_kepala_keluarga', 'jumlah_anggota_keluarga', 'alamat_rumah', 'rt', 'rw',
                'memilah', 'organik_kg', 'anorganik_kg', 'residu_kg',
            ], 'errors');
        $this->put('logkegiatan/insert', $this->payload([
            'mode' => 'pendataan',
            'tanggal' => today()->addDay()->toDateString(),
            'rt' => '1/2',
            'memilah' => 'mungkin',
            'organik_kg' => -1,
            'jumlah_anggota_keluarga' => 1.5,
        ]))->assertJsonValidationErrors(['tanggal', 'rt', 'memilah', 'organik_kg', 'jumlah_anggota_keluarga'], 'errors');
        $this->put('logkegiatan/insert', $this->payload(['mode' => 'pendataan', 'jumlah_anggota_keluarga' => 0]))
            ->assertJsonValidationErrors(['jumlah_anggota_keluarga' => 'Minimal 1 orang.'], 'errors');
    }

    public function test_migration_copies_existing_household_data_out_of_daily_logs(): void
    {
        $migration = require database_path('migrations/2026_10_07_000001_create_pendataan_pemilahan_sampah_table.php');
        $migration->down();

        // Kolom legacy logkegiatan tidak punya jumlah_anggota_keluarga
        $dailyLog = Logkegiatan::forceCreate(Arr::except($this->payload(), 'jumlah_anggota_keluarga') + ['email' => 'mahasiswa@pps.test']);
        $migration->up();

        $this->assertDatabaseHas('pendataan_pemilahan_sampah', [
            'id_pendataan' => $dailyLog->id_log,
            'email' => 'mahasiswa@pps.test',
            'nama_kepala_keluarga' => 'Budi Santoso',
            'organik_kg' => 2.5,
        ]);
        $this->assertNull($dailyLog->fresh()->deskripsi);
    }

    public function test_student_only_sees_and_changes_own_population_records(): void
    {
        $user = $this->loginAs('mahasiswa');
        PendataanPemilahanSampah::factory()->create(['email' => $user->email]);
        $other = PendataanPemilahanSampah::factory()->create(['email' => 'lain@pps.test']);

        $this->getJson('pendataanpemilahan/listdataserver?draw=1&start=0&length=10', $this->ajax)
            ->assertOk()
            ->assertJsonPath('recordsTotal', 1)
            ->assertJsonStructure(['data' => [['action']]]);
        $this->get('pendataanpemilahan/edit/'.$other->id_pendataan)->assertNotFound();
        $this->put('pendataanpemilahan/update', $this->payload(['id_pendataan' => $other->id_pendataan]))->assertNotFound();
        $this->put('pendataanpemilahan/destroy', ['id_pendataan' => $other->id_pendataan])->assertNotFound();
    }

    public function test_all_roles_can_open_the_read_only_population_data_menu(): void
    {
        foreach (['admin', 'dpl', 'pt', 'kepala', 'pemda', 'mahasiswa'] as $role) {
            $this->loginAs($role);
            $this->get('pendataanpemilahan')->assertOk()
                ->assertSee('Pendataan Sampah Penduduk')
                ->assertSee(url('pendataanpemilahan'));
        }
    }

    public function test_non_students_are_view_only_with_view_action_in_group(): void
    {
        $this->loginAs('admin');
        $student = Mahasiswa::factory()->create(['email' => 'student@pps.test']);
        PendataanPemilahanSampah::factory()->count(3)->create(['email' => $student->email]);

        $this->get('pendataanpemilahan/listdata/'.rawurlencode($student->email))
            ->assertOk()
            ->assertSee('Nama Kepala Keluarga')
            ->assertDontSee('Aksi')
            ->assertDontSee('urlEdit');
        $this->getJson('pendataanpemilahan/listdataserver/'.rawurlencode($student->email).'?draw=1&start=0&length=10', $this->ajax)
            ->assertOk()
            ->assertJsonMissingPath('data.0.action');
        $grouped = $this->getJson('pendataanpemilahan/listdatagrouping?draw=1&start=0&length=10', $this->ajax)
            ->assertOk()
            ->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('data.0.count_log', 3);
        $action = (string) $grouped->json('data.0.action');
        $this->assertStringContainsString('/pendataanpemilahan/listdata/student%40pps.test', $action);
        $this->assertStringContainsString('Lihat Data', $action);
        $this->assertStringNotContainsString('Ubah Data', $action);
        $this->assertStringNotContainsString('btn-delete', $action);
        $this->assertStringNotContainsString('<a', (string) $grouped->json('data.0.nama_mahasiswa'));
        $this->get('pendataanpemilahan/listdatagroup')->assertOk()->assertSee('Aksi')->assertSee("data: 'action'", false);
        $this->get('pendataanpemilahan/tambah')->assertNotFound();
    }

    public function test_dpl_and_pt_grouped_counts_only_include_students_in_their_scope(): void
    {
        $dpl = $this->loginAs('dpl');
        $dplStudent = Mahasiswa::factory()->create(['email' => 'dpl-student@pps.test']);
        $outsideDplStudent = Mahasiswa::factory()->create(['email' => 'outside-dpl@pps.test']);
        Dplmentoring::create(['email_mahasiswa' => $dplStudent->email, 'email_dpl' => $dpl->email]);
        PendataanPemilahanSampah::factory()->count(2)->create(['email' => $dplStudent->email]);
        PendataanPemilahanSampah::factory()->count(4)->create(['email' => $outsideDplStudent->email]);

        $this->getJson('pendataanpemilahan/listdatagrouping?draw=1&start=0&length=10', $this->ajax)
            ->assertOk()
            ->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('data.0.email', $dplStudent->email)
            ->assertJsonPath('data.0.count_log', 2);

        $pt = $this->loginAs('pt', ['email' => '041111']);
        $ptStudent = Mahasiswa::factory()->create(['email' => 'pt-student@pps.test', 'kodept' => $pt->email]);
        $outsidePtStudent = Mahasiswa::factory()->create(['email' => 'outside-pt@pps.test', 'kodept' => '041112']);
        PendataanPemilahanSampah::factory()->count(5)->create(['email' => $ptStudent->email]);
        PendataanPemilahanSampah::factory()->create(['email' => $outsidePtStudent->email]);

        $this->getJson('pendataanpemilahan/listdatagrouping?draw=1&start=0&length=10', $this->ajax)
            ->assertOk()
            ->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('data.0.email', $ptStudent->email)
            ->assertJsonPath('data.0.count_log', 5);
    }

    public function test_kepala_and_pemda_can_see_grouped_population_counts(): void
    {
        $student = Mahasiswa::factory()->create(['email' => 'visible@pps.test']);
        PendataanPemilahanSampah::factory()->count(2)->create(['email' => $student->email]);

        foreach (['kepala', 'pemda'] as $role) {
            $this->loginAs($role);
            $this->getJson('pendataanpemilahan/listdatagrouping?draw=1&start=0&length=10', $this->ajax)
                ->assertOk()
                ->assertJsonPath('recordsTotal', 1)
                ->assertJsonPath('data.0.count_log', 2);
        }
    }

    public function test_student_export_filters_population_data_by_month(): void
    {
        $user = $this->loginAs('mahasiswa');
        PendataanPemilahanSampah::factory()->create(['email' => $user->email, 'tanggal' => '2026-05-12', 'jumlah_anggota_keluarga' => 5]);
        PendataanPemilahanSampah::factory()->create(['email' => $user->email, 'tanggal' => '2026-06-12', 'jumlah_anggota_keluarga' => null]);

        $ws = $this->xlsxFromResponse($this->get('pendataanpemilahan/export?bulan=2026-05'), '/pendataan_pemilahan_.+_2026-05_.+\.xlsx/');
        $this->assertCount(1, $this->dataRows($ws));
        $this->assertSame('Anggota Keluarga', $this->headerRow($ws)[3]);
        $this->assertSame('12-05-2026', $this->cellText($ws, 'B4'));
        $this->assertEquals(5, $ws->getCell('D4')->getValue());

        // Data lama tanpa nilai diekspor sebagai "-"
        $ws = $this->xlsxFromResponse($this->get('pendataanpemilahan/export?bulan=2026-06'), '/pendataan_pemilahan_.+_2026-06_.+\.xlsx/');
        $this->assertCount(1, $this->dataRows($ws));
        $this->assertSame('-', $this->cellText($ws, 'D4'));
    }

    public function test_reviewer_export_is_limited_to_students_they_can_view(): void
    {
        $this->loginAs('admin');
        $student = Mahasiswa::factory()->create(['email' => 'student@pps.test']);
        PendataanPemilahanSampah::factory()->create(['email' => $student->email, 'tanggal' => '2026-05-12']);
        PendataanPemilahanSampah::factory()->create(['email' => $student->email, 'tanggal' => '2026-06-12']);
        PendataanPemilahanSampah::factory()->create(['email' => Mahasiswa::factory()->create()->email, 'tanggal' => '2026-05-13']);

        $ws = $this->xlsxFromResponse(
            $this->get('pendataanpemilahan/export/'.rawurlencode($student->email).'?bulan=2026-05'),
            '/pendataan_pemilahan_.+_2026-05_.+\.xlsx/'
        );
        $this->assertCount(1, $this->dataRows($ws));
        $this->assertSame('12-05-2026', $this->cellText($ws, 'B4'));
    }

    private function dtColumns(array $names): array
    {
        return collect($names)->map(fn ($c) => [
            'data' => $c, 'name' => $c,
            'searchable' => $c === 'DT_RowIndex' ? 'false' : 'true',
            'orderable' => $c === 'DT_RowIndex' ? 'false' : 'true',
            'search' => ['value' => '', 'regex' => 'false'],
        ])->all();
    }

    public function test_reviewer_detail_search_memilah_and_tanggal(): void
    {
        $this->loginAs('admin');
        $m = Mahasiswa::factory()->create(['email' => 'det@pps.test']);
        PendataanPemilahanSampah::factory()->create(['email' => $m->email, 'memilah' => true, 'tanggal' => '2026-09-30']);
        PendataanPemilahanSampah::factory()->create(['email' => $m->email, 'memilah' => false, 'tanggal' => '2026-10-01']);
        $cols = $this->dtColumns(['DT_RowIndex', 'tanggal', 'nama_kepala_keluarga', 'alamat_rumah', 'rt', 'rw', 'memilah']);
        $url = 'pendataanpemilahan/listdataserver/'.rawurlencode($m->email).'?';

        foreach (['Tidak' => '01-10-2026', '30-09-2026' => '30-09-2026'] as $keyword => $tanggal) {
            $this->getJson($url.http_build_query(['draw' => 1, 'start' => 0, 'length' => 10, 'columns' => $cols,
                'search' => ['value' => $keyword, 'regex' => 'false']]), $this->ajax)
                ->assertOk()->assertJsonPath('recordsFiltered', 1)->assertJsonPath('data.0.tanggal', $tanggal);
        }
    }

    public function test_sort_tanggal_is_chronological_for_student_and_reviewer(): void
    {
        $user = $this->loginAs('mahasiswa');
        PendataanPemilahanSampah::factory()->create(['email' => $user->email, 'tanggal' => '2026-09-30']);
        PendataanPemilahanSampah::factory()->create(['email' => $user->email, 'tanggal' => '2026-10-01']);
        $params = ['draw' => 1, 'start' => 0, 'length' => 10,
            'columns' => $this->dtColumns(['DT_RowIndex', 'tanggal']), 'order' => [['column' => 1, 'dir' => 'desc']]];

        $this->getJson('pendataanpemilahan/listdataserver?'.http_build_query($params), $this->ajax)
            ->assertOk()->assertJsonPath('data.0.tanggal', '01-10-2026');

        $this->loginAs('admin');
        $this->getJson('pendataanpemilahan/listdataserver/'.rawurlencode($user->email).'?'.http_build_query($params), $this->ajax)
            ->assertOk()->assertJsonPath('data.0.tanggal', '01-10-2026');
        $params['order'][0]['dir'] = 'asc';
        $this->getJson('pendataanpemilahan/listdataserver/'.rawurlencode($user->email).'?'.http_build_query($params), $this->ajax)
            ->assertOk()->assertJsonPath('data.0.tanggal', '30-09-2026');
    }

    public function test_student_cannot_view_other_student_detail_or_export(): void
    {
        $this->loginAs('mahasiswa');
        $other = Mahasiswa::factory()->create(['email' => 'lain@pps.test']);
        PendataanPemilahanSampah::factory()->create(['email' => $other->email]);

        $this->get('pendataanpemilahan/listdata/'.rawurlencode($other->email))->assertNotFound();
        $this->getJson('pendataanpemilahan/listdataserver/'.rawurlencode($other->email).'?draw=1&start=0&length=10', $this->ajax)->assertNotFound();
        $this->get('pendataanpemilahan/export/'.rawurlencode($other->email))->assertNotFound();
        $this->getJson('pendataanpemilahan/listdatagrouping?draw=1&start=0&length=10', $this->ajax)->assertJsonPath('recordsTotal', 0);
    }

    public function test_dpl_cannot_edit_or_delete_student_records(): void
    {
        $dpl = $this->loginAs('dpl');
        $m = Mahasiswa::factory()->create(['email' => 'bimb@pps.test']);
        Dplmentoring::create(['email_mahasiswa' => $m->email, 'email_dpl' => $dpl->email]);
        $row = PendataanPemilahanSampah::factory()->create(['email' => $m->email]);

        $this->get('pendataanpemilahan/edit/'.$row->id_pendataan)->assertRedirect();
        $this->put('pendataanpemilahan/update', $this->payload(['id_pendataan' => $row->id_pendataan, 'rt' => '999']))->assertRedirect();
        $this->put('pendataanpemilahan/destroy', ['id_pendataan' => $row->id_pendataan])->assertRedirect();
        $this->assertDatabaseHas('pendataan_pemilahan_sampah', ['id_pendataan' => $row->id_pendataan, 'rt' => $row->rt]);
    }

    public function test_rt_rw_must_be_exactly_three_digits_on_update(): void
    {
        $user = $this->loginAs('mahasiswa');
        $data = PendataanPemilahanSampah::factory()->create(['email' => $user->email, 'tanggal' => today()->toDateString(), 'rt' => '003', 'rw' => '007']);

        foreach (['1', '12', '0001', 'ab1', '01a'] as $invalid) {
            $this->put('pendataanpemilahan/update', $this->payload(['id_pendataan' => $data->id_pendataan, 'rt' => $invalid, 'rw' => $invalid]))
                ->assertJsonValidationErrors([
                    'rt' => 'RT harus 3 digit angka, contoh 001.',
                    'rw' => 'RW harus 3 digit angka, contoh 012.',
                ], 'errors');
        }
        $this->assertSame('003', $data->fresh()->rt);

        $this->put('pendataanpemilahan/update', $this->payload(['id_pendataan' => $data->id_pendataan, 'rt' => '001', 'rw' => '012']))
            ->assertJson(['success' => true]);
        $this->assertSame('001', $data->fresh()->rt);
        $this->assertSame('012', $data->fresh()->rw);
    }

    public function test_edit_to_date_already_filled_by_own_record_is_allowed(): void
    {
        $user = $this->loginAs('mahasiswa');
        $own = PendataanPemilahanSampah::factory()->create(['email' => $user->email, 'tanggal' => today()->subDay()->toDateString()]);
        PendataanPemilahanSampah::factory()->create(['email' => $user->email, 'tanggal' => today()->subDays(2)->toDateString()]);

        $this->put('pendataanpemilahan/update', $this->payload(['id_pendataan' => $own->id_pendataan, 'tanggal' => today()->subDay()->toDateString(), 'nama_kepala_keluarga' => 'Diperbarui']))
            ->assertJson(['success' => true]);
        $this->assertSame('Diperbarui', $own->fresh()->nama_kepala_keluarga);

        $this->put('pendataanpemilahan/update', $this->payload(['id_pendataan' => $own->id_pendataan, 'tanggal' => today()->subDays(2)->toDateString()]))
            ->assertJson(['success' => true])->assertJsonMissingPath('errors');
        $this->assertSame(2, PendataanPemilahanSampah::where('email', $user->email)->whereDate('tanggal', today()->subDays(2))->count());
    }

    public function test_edit_with_datetime_date_is_normalized_to_date(): void
    {
        $user = $this->loginAs('mahasiswa');
        $own = PendataanPemilahanSampah::factory()->create(['email' => $user->email, 'tanggal' => today()->subDay()->toDateString()]);
        PendataanPemilahanSampah::factory()->create(['email' => $user->email, 'tanggal' => today()->subDays(2)->toDateString()]);

        $this->put('pendataanpemilahan/update', $this->payload([
            'id_pendataan' => $own->id_pendataan,
            'tanggal' => today()->subDays(2)->toDateString().' 10:30:00',
        ]))->assertJson(['success' => true]);
        $this->assertSame(today()->subDays(2)->toDateString(), substr((string) $own->fresh()->tanggal, 0, 10));
        $this->assertSame(2, PendataanPemilahanSampah::where('email', $user->email)->whereDate('tanggal', today()->subDays(2))->count());
    }

    public function test_cannot_edit_other_students_record_even_to_free_date(): void
    {
        $this->loginAs('mahasiswa');
        $other = PendataanPemilahanSampah::factory()->create(['email' => 'lain@pps.test', 'tanggal' => today()->subDay()->toDateString()]);

        $this->put('pendataanpemilahan/update', $this->payload(['id_pendataan' => $other->id_pendataan, 'tanggal' => today()->subDays(5)->toDateString()]))
            ->assertNotFound();
        $this->assertDatabaseHas('pendataan_pemilahan_sampah', ['id_pendataan' => $other->id_pendataan, 'tanggal' => today()->subDay()->toDateString()]);
    }

    public function test_update_with_array_id_pendataan_returns_validation_error_not_500(): void
    {
        $this->loginAs('mahasiswa');

        $this->put('pendataanpemilahan/update', $this->payload(['id_pendataan' => [(string) Str::uuid()]]))
            ->assertOk()->assertJsonValidationErrors(['id_pendataan'], 'errors');
    }

    public function test_weight_max_is_inclusive_on_update(): void
    {
        $user = $this->loginAs('mahasiswa');
        $data = PendataanPemilahanSampah::factory()->create(['email' => $user->email, 'tanggal' => today()->toDateString(), 'organik_kg' => 1]);
        $max = LogHarianService::MAX_BERAT_KG;

        $this->put('pendataanpemilahan/update', $this->payload(['id_pendataan' => $data->id_pendataan, 'organik_kg' => $max, 'anorganik_kg' => $max, 'residu_kg' => $max]))
            ->assertJson(['success' => true]);
        $this->assertEquals($max, $data->fresh()->organik_kg);

        foreach (['organik_kg', 'anorganik_kg', 'residu_kg'] as $field) {
            $this->put('pendataanpemilahan/update', $this->payload(['id_pendataan' => $data->id_pendataan, $field => '1000.01']))
                ->assertJsonValidationErrors([$field => 'Berat maksimal '.$max.' kg.'], 'errors');
        }
        $this->assertEquals($max, $data->fresh()->residu_kg);
    }

    public function test_weight_accepts_three_decimals_and_rejects_four(): void
    {
        $user = $this->loginAs('mahasiswa');
        $data = PendataanPemilahanSampah::factory()->create(['email' => $user->email, 'tanggal' => today()->toDateString()]);

        $this->put('pendataanpemilahan/update', $this->payload(['id_pendataan' => $data->id_pendataan, 'organik_kg' => '0.321', 'anorganik_kg' => '0.322', 'residu_kg' => '0.323']))
            ->assertJson(['success' => true]);
        $fresh = $data->fresh();
        $this->assertSame([0.321, 0.322, 0.323], [$fresh->organik_kg, $fresh->anorganik_kg, $fresh->residu_kg]);

        foreach (['organik_kg', 'anorganik_kg', 'residu_kg'] as $field) {
            $this->put('pendataanpemilahan/update', $this->payload(['id_pendataan' => $data->id_pendataan, $field => '0.3214']))
                ->assertJsonValidationErrors([$field => 'Maksimal 3 angka di belakang koma.'], 'errors');
        }
        $this->assertSame(0.323, $data->fresh()->residu_kg);
    }

    // Koma Indonesia harus tersimpan sebagai desimal, bukan hilang (0,439 ≠ 439)
    public function test_weight_accepts_comma_as_decimal_separator(): void
    {
        $user = $this->loginAs('mahasiswa');
        $data = PendataanPemilahanSampah::factory()->create(['email' => $user->email, 'tanggal' => today()->toDateString()]);
        $payload = fn (array $berat) => $this->payload(['id_pendataan' => $data->id_pendataan] + $berat);

        $this->put('pendataanpemilahan/update', $payload(['organik_kg' => '2,34', 'anorganik_kg' => '0,750', 'residu_kg' => '0,439']))
            ->assertJson(['success' => true]);
        $fresh = $data->fresh();
        $this->assertSame([2.34, 0.75, 0.439], [$fresh->organik_kg, $fresh->anorganik_kg, $fresh->residu_kg]);

        $this->put('pendataanpemilahan/update', $payload(['organik_kg' => '1.000,5']))->assertJsonValidationErrors(['organik_kg'], 'errors');

        $this->assertInputDesimal($this->get('pendataanpemilahan/edit/'.$data->id_pendataan), 'residu_kg', '0.439');
    }

    public function test_update_is_not_throttled(): void
    {
        $user = $this->loginAs('mahasiswa');
        $data = PendataanPemilahanSampah::factory()->create(['email' => $user->email, 'tanggal' => today()->toDateString()]);

        for ($i = 1; $i <= 35; $i++) {
            $this->put('pendataanpemilahan/update', $this->payload(['id_pendataan' => $data->id_pendataan, 'nama_kepala_keluarga' => 'KK '.$i]))
                ->assertOk();
        }
        $this->assertSame('KK 35', $data->fresh()->nama_kepala_keluarga);

        // Validasi & kepemilikan tetap berlaku setelah hit berulang
        $this->put('pendataanpemilahan/update', $this->payload(['id_pendataan' => $data->id_pendataan, 'rt' => '1']))
            ->assertJsonValidationErrors('rt', 'errors');
        $other = PendataanPemilahanSampah::factory()->create(['email' => 'lain@pps.test', 'tanggal' => today()->toDateString()]);
        $this->put('pendataanpemilahan/update', $this->payload(['id_pendataan' => $other->id_pendataan]))->assertNotFound();
    }

    private function loginMahasiswaWithPelaksanaan(int $mulaiHariLalu): \App\Models\User
    {
        $user = $this->loginAs('mahasiswa');
        $pt = Satuanpendidikan::factory()->create();
        $user->mahasiswa->update(['kodept' => $pt->npsn]);
        PelaksanaanKkn::factory()->forPt($pt->npsn)->create([
            'tanggal_mulai' => today()->subDays($mulaiHariLalu)->toDateString(),
            'tanggal_selesai' => today()->addDays(30)->toDateString(),
        ]);

        return $user;
    }

    public function test_tanggal_must_be_between_pelaksanaan_start_and_today(): void
    {
        $user = $this->loginMahasiswaWithPelaksanaan(5);
        $sebelumMulai = today()->subDays(6)->toDateString();

        $this->put('logkegiatan/insert', $this->payload(['mode' => 'pendataan', 'tanggal' => $sebelumMulai]))
            ->assertJsonValidationErrors(['tanggal' => 'Tanggal paling awal 1 Oktober 2026 dan tidak boleh sebelum mulai pelaksanaan KKN.'], 'errors');
        $this->put('logkegiatan/insert', $this->payload(['mode' => 'pendataan', 'tanggal' => today()->addDay()->toDateString()]))
            ->assertJsonValidationErrors(['tanggal' => 'Tanggal tidak boleh melebihi hari ini.'], 'errors');
        $this->put('logkegiatan/insert', $this->payload(['mode' => 'pendataan', 'tanggal' => today()->subDays(5)->toDateString()]))
            ->assertJson(['success' => true]);

        $data = PendataanPemilahanSampah::where('email', $user->email)->firstOrFail();
        $this->put('pendataanpemilahan/update', $this->payload(['id_pendataan' => $data->id_pendataan, 'tanggal' => $sebelumMulai]))
            ->assertJsonValidationErrors('tanggal', 'errors');
        $this->assertSame(today()->subDays(5)->toDateString(), substr((string) $data->fresh()->tanggal, 0, 10));

        // Batas mulai pelaksanaan hanya untuk mode pendataan, bukan log kegiatan
        $this->put('logkegiatan/insert', ['mode' => 'kegiatan', 'tanggal' => $sebelumMulai])
            ->assertJsonMissingValidationErrors('tanggal', 'errors');

        // Atribut min tampil di form tambah & edit
        $min = 'min="'.today()->subDays(5)->toDateString().'"';
        $this->get('logkegiatan/tambah')->assertOk()->assertSee('data-min-pendataan="'.today()->subDays(5)->toDateString().'"', false);
        $this->get('pendataanpemilahan/edit/'.$data->id_pendataan)->assertOk()->assertSee($min, false);
    }

    public function test_tanggal_before_october_2026_is_rejected(): void
    {
        $this->travelTo('2026-12-15 10:00:00');
        // PT mulai 1 Agustus 2026: batas Oktober tetap berlaku
        $user = $this->loginMahasiswaWithPelaksanaan(136);

        foreach (['2026-08-31', '2026-09-30'] as $tanggal) {
            $this->put('logkegiatan/insert', $this->payload(['mode' => 'pendataan', 'tanggal' => $tanggal]))
                ->assertJsonValidationErrors('tanggal', 'errors');
        }
        $this->assertSame(0, PendataanPemilahanSampah::count());

        $this->put('logkegiatan/insert', $this->payload(['mode' => 'pendataan', 'tanggal' => '2026-10-01']))
            ->assertJson(['success' => true]);

        $data = PendataanPemilahanSampah::where('email', $user->email)->firstOrFail();
        $this->put('pendataanpemilahan/update', $this->payload(['id_pendataan' => $data->id_pendataan, 'tanggal' => '2026-09-30']))
            ->assertJsonValidationErrors('tanggal', 'errors');
        $this->assertSame('2026-10-01', substr((string) $data->fresh()->tanggal, 0, 10));

        // Log kegiatan tidak ikut dibatasi
        $this->put('logkegiatan/insert', ['mode' => 'kegiatan', 'tanggal' => '2026-09-30'])
            ->assertJsonMissingValidationErrors('tanggal', 'errors');

        $this->get('logkegiatan/tambah')->assertOk()->assertSee('data-min-pendataan="2026-10-01"', false);
        $this->get('pendataanpemilahan/edit/'.$data->id_pendataan)->assertOk()->assertSee('min="2026-10-01"', false);
    }

    public function test_typo_year_is_rejected_even_without_pelaksanaan(): void
    {
        $this->loginAs('mahasiswa');

        foreach (['0026-01-15', '2019-12-31', '2026-09-30'] as $tanggal) {
            $this->put('logkegiatan/insert', $this->payload(['mode' => 'pendataan', 'tanggal' => $tanggal]))
                ->assertJsonValidationErrors('tanggal', 'errors');
        }
        $this->assertSame(0, PendataanPemilahanSampah::count());
    }
}
