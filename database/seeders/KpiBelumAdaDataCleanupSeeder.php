<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Hapus data contoh KpiBelumAdaDataSeeder.
 * Jalankan: php artisan db:seed --class=KpiBelumAdaDataCleanupSeeder
 */
class KpiBelumAdaDataCleanupSeeder extends Seeder
{
    public function run(): void
    {
        PetaSebaranDemoSeeder::guard();

        DB::transaction(fn () => KpiBelumAdaDataSeeder::cleanup(fn (string $m) => $this->command?->warn($m)));
        PetaSebaranDemoSeeder::flushCaches();
    }
}
