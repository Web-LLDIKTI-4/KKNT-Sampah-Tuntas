<?php

namespace Tests;

use App\Models\Desa;
use App\Models\LokasiProgram;
use App\Models\Mahasiswa;
use App\Models\Mahasiswa_lokasi;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected const FAKED_DISKS = ['local', 'public'];

    protected function setUp(): void
    {
        parent::setUp();

        // .env lokal bisa belum punya APP_KEY; pakai key sementara khusus test
        if (empty(config('app.key'))) {
            config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        }

        // Test & seeder (mis. PanduanSeeder) tidak boleh menghapus/menulis file storage dev;
        // DB test di-rollback tetapi operasi file tidak, jadi semua disk lokal dipalsukan
        foreach (self::FAKED_DISKS as $disk) {
            Storage::fake($disk);
        }
    }

    // authenticateSessions(): hash sandi user sebelumnya di session me-logout user baru; login asli selalu sesi baru
    public function be(Authenticatable $user, $guard = null)
    {
        if ($this->app->bound('session')) {
            $this->app['session']->forget('password_hash_'.($guard ?? config('auth.defaults.guard')));
        }

        return parent::be($user, $guard);
    }

    // type=number membuang koma di browser berbahasa Inggris; field desimal wajib type=text dan nilainya lolos pattern
    protected function assertInputDesimal(TestResponse $response, string $name, string $value = ''): void
    {
        $response->assertOk();
        $this->assertSame(1, preg_match('/<input[^>]*name="'.$name.'"[^>]*>/', $response->getContent(), $tag), $name);
        $this->assertStringContainsString('type="text"', $tag[0]);
        $this->assertSame(1, preg_match('/pattern="([^"]+)"/', $tag[0], $pattern));
        foreach (array_filter(['0,5', '0.5', '12', $value]) as $angka) {
            $this->assertMatchesRegularExpression('/^(?:'.$pattern[1].')$/', $angka);
        }
        if ($value !== '') {
            $this->assertMatchesRegularExpression('/value="'.preg_quote($value, '/').'0*"/', $tag[0]);
        }
    }

    protected function loginAs(string $role, array $attributes = []): User
    {
        $lokasi = LokasiProgram::factory()->create();
        $user = User::factory()->role($role)->create($attributes + ['location_program' => $lokasi->id]);

        if ($role === 'mahasiswa') {
            $mahasiswa = Mahasiswa::factory()->create([
                'email' => $user->email,
                'location_program' => $lokasi->id,
            ]);
            Mahasiswa_lokasi::create([
                'tahun' => (int) date('Y'),
                'id_mahasiswa' => $mahasiswa->id_mahasiswa,
                'id_desa' => Desa::factory()->create()->id_desa,
                'user_in_up' => $user->email,
            ]);
        }

        $this->actingAs($user);

        return $user;
    }
}
