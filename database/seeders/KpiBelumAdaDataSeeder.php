<?php

namespace Database\Seeders;

use App\Models\Satuanpendidikan;
use Database\Seeders\Concerns\SeedsDummyData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/**
 * Contoh kelurahan & PTS yang belum punya pendataan sampah, untuk melihat tampilan Capaian KPI Kelurahan/Desa.
 * Jalankan: php artisan db:seed --class=KpiBelumAdaDataSeeder (aman diulang: data contoh dibuat ulang)
 * Hapus:    php artisan db:seed --class=KpiBelumAdaDataCleanupSeeder
 * Prasyarat: WilayahSeeder
 */
class KpiBelumAdaDataSeeder extends Seeder
{
    use SeedsDummyData;

    // Domain sendiri: seeder lain mengambil ketua @kknt.test untuk diisi data
    public const EMAIL_DOMAIN = '@kpi-kosong.test';

    // Namespace tetap untuk UUID5 data contoh; jangan diubah
    private const UUID_NAMESPACE = '3d9a7c14-52be-5f08-8e61-a7b0c9d2e4f6';

    private const KEC_PIC = 'Cidadap (Contoh: kab/kota dari PIC DLH)';

    private const KEC_TANPA_KOTA = 'Contoh tanpa kab/kota';

    // Kelurahan contoh => kecamatan (Coblong = kecamatan asli WilayahSeeder)
    private const DESA = [
        'Sekeloa (Contoh: belum ada PTS)' => 'Coblong',
        'Sadang Serang (Contoh: PTS belum ada data)' => 'Coblong',
        'Lebak Siliwangi (Contoh: mahasiswa tanpa ketua)' => 'Coblong',
        'Ciumbuleuit (Contoh: belum ada PTS)' => self::KEC_PIC,
        'Kelurahan Contoh (belum ada PTS)' => self::KEC_TANPA_KOTA,
    ];

    // NPSN => nama PT
    private const PT = [
        '049901' => 'Universitas Contoh Belum Ada Data Simulasi',
        '049902' => 'Institut Contoh Tanpa Ketua Simulasi',
        '049903' => 'Politeknik Contoh Belum Ada Data Simulasi',
        '049904' => 'Akademi Contoh Belum Set Lokasi Simulasi',
    ];

    // [NPSN, kelurahan, jumlah mahasiswa, punya ketua]; Dago = kelurahan asli yang sudah punya data PT lain,
    // null = belum memilih kelurahan sama sekali
    private const PENEMPATAN = [
        ['049901', 'Sadang Serang (Contoh: PTS belum ada data)', 4, true],
        ['049902', 'Lebak Siliwangi (Contoh: mahasiswa tanpa ketua)', 3, false],
        ['049903', 'Dago', 2, true],
        ['049904', null, 5, false],
    ];

    // Tabel yang merujuk desa; desa contoh yang dipakai data lain tidak dihapus
    private const DESA_REFERENCES = ['mahasiswa_lokasi', 'desa_profile', 'pj_desa', 'pengurangan_sampah'];

    public function run(): void
    {
        PetaSebaranDemoSeeder::guard();
        $lokasi = DB::table('lokasi_program')->where('nama_lokasi', 'Kota Bandung')->value('id');
        $coblong = DB::table('kecamatan')->where('kecamatan', 'Coblong')->value('id_kecamatan');
        $dago = DB::table('desa')->where('id_kecamatan', $coblong)->where('desa', 'Dago')->value('id_desa');
        $this->requireData($lokasi && $coblong && $dago, 'WilayahSeeder');

        DB::transaction(function () use ($lokasi, $coblong, $dago) {
            self::cleanup(fn (string $m) => $this->command?->warn($m));
            $this->wilayah($lokasi, $coblong);
            $this->penempatanPt($lokasi, $dago);
        });
        PetaSebaranDemoSeeder::flushCaches();
    }

    private function wilayah(string $lokasi, string $coblong): void
    {
        $waktu = ['created_at' => now(), 'updated_at' => now()];
        foreach ([self::KEC_PIC, self::KEC_TANPA_KOTA] as $nama) {
            DB::table('kecamatan')->updateOrInsert(['id_kecamatan' => self::id($nama)], ['kecamatan' => $nama] + $waktu);
        }
        foreach (self::DESA as $nama => $kecamatan) {
            DB::table('desa')->updateOrInsert(['id_desa' => self::id($nama)], [
                'id_kecamatan' => $kecamatan === 'Coblong' ? $coblong : self::id($kecamatan),
                'desa' => $nama,
                // Sebagian berbaseline: baseline tetap tampil walau belum ada data
                'baseline' => $kecamatan === 'Coblong' ? 10 : null,
                'satuan_baseline' => '%',
            ] + $waktu);
        }
        DB::table('pic_dlh')->insert([
            'id_pic_dlh' => self::id('pic'), 'id_kecamatan' => self::id(self::KEC_PIC), 'location_program' => $lokasi,
            'nama' => 'PIC Contoh', 'kontak' => '080000000000', 'keterangan' => 'ketua',
        ] + $waktu);
    }

    private function penempatanPt(string $lokasi, string $dago): void
    {
        $waktu = ['created_at' => now(), 'updated_at' => now()];
        foreach (self::PT as $npsn => $nama) {
            if (! Satuanpendidikan::where('npsn', $npsn)->exists()) {
                Satuanpendidikan::factory()->create(['npsn' => $npsn, 'nm_lemb' => $nama]);
            }
            DB::table('dpl')->insert([
                'id_dpl' => self::id('dpl:'.$npsn), 'nidn' => '00'.$npsn, 'nama' => 'DPL '.$nama, 'email' => 'dpl.'.$npsn.self::EMAIL_DOMAIN,
                'location_program' => $lokasi, 'kodept' => $npsn,
            ] + $waktu);
        }

        foreach (self::PENEMPATAN as [$npsn, $desa, $jumlah, $punyaKetua]) {
            $idDesa = match ($desa) {
                null => null,
                'Dago' => $dago,
                default => self::id($desa),
            };
            for ($i = 1; $i <= $jumlah; $i++) {
                $email = "mhs{$i}.{$npsn}".self::EMAIL_DOMAIN;
                DB::table('mahasiswa')->insert([
                    'id_mahasiswa' => self::id($email), 'nim' => $npsn.sprintf('%03d', $i), 'tahun_masuk' => now()->year - 3,
                    'nama' => "Mahasiswa Contoh {$i}", 'email' => $email, 'phone' => '080000000000', 'prodi' => 'Teknik Lingkungan',
                    'kodept' => $npsn, 'location_program' => $lokasi,
                ] + $waktu);
                if ($idDesa === null) {
                    continue;
                }
                DB::table('mahasiswa_lokasi')->insert([
                    'id_lokasi' => self::id('lokasi:'.$email), 'tahun' => now()->year, 'id_mahasiswa' => self::id($email),
                    'id_desa' => $idDesa, 'user_in_up' => $email,
                ] + $waktu);
                if ($punyaKetua && $i === 1) {
                    DB::table('pj_desa')->insert(['id_pjdesa' => self::id('pj:'.$email), 'email' => $email, 'id_desa' => $idDesa] + $waktu);
                }
            }
        }
    }

    private static function id(string $kunci): string
    {
        return Uuid::uuid5(self::UUID_NAMESPACE, $kunci)->toString();
    }

    /**
     * Hapus hanya baris contoh (UUID5 tetap / domain email contoh); wilayah & PT yang dipakai data lain dilewati.
     *
     * @param  callable(string): void|null  $warn
     */
    public static function cleanup(?callable $warn = null): void
    {
        $email = '%'.self::EMAIL_DOMAIN;
        $mahasiswa = DB::table('mahasiswa')->where('email', 'like', $email)->pluck('id_mahasiswa');
        DB::table('mahasiswa_lokasi')->whereIn('id_mahasiswa', $mahasiswa)->delete();
        foreach (['pendataan_pemilahan_sampah', 'capaian_kegiatan', 'pj_desa', 'dpl', 'mahasiswa'] as $tabel) {
            DB::table($tabel)->where('email', 'like', $email)->delete();
        }
        DB::table('pic_dlh')->where('id_pic_dlh', self::id('pic'))->delete();

        $desa = array_map(self::id(...), array_keys(self::DESA));
        $dipakai = collect(self::DESA_REFERENCES)->flatMap(fn ($t) => DB::table($t)->whereIn('id_desa', $desa)->pluck('id_desa'))->unique()->all();
        if ($dipakai && $warn) {
            $warn('Kelurahan contoh dilewati karena dipakai data lain: '.implode(', ', $dipakai));
        }
        DB::table('desa')->whereIn('id_desa', array_diff($desa, $dipakai))->delete();

        foreach ([self::KEC_PIC, self::KEC_TANPA_KOTA] as $nama) {
            $id = self::id($nama);
            if (! DB::table('desa')->where('id_kecamatan', $id)->exists() && ! DB::table('pic_dlh')->where('id_kecamatan', $id)->exists()) {
                DB::table('kecamatan')->where('id_kecamatan', $id)->delete();
            }
        }
        foreach (self::PT as $npsn => $nama) {
            if (! DB::table('mahasiswa')->where('kodept', $npsn)->exists() && ! DB::table('dpl')->where('kodept', $npsn)->exists()) {
                DB::table('ref_satuanpendidikan')->where('npsn', $npsn)->where('nm_lemb', $nama)->delete();
            }
        }
    }
}
