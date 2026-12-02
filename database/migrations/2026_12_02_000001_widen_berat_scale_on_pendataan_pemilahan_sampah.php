<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const KOLOM = ['organik_kg', 'anorganik_kg', 'residu_kg'];

    // Berat sampah diisi sampai 3 desimal (gram)
    public function up(): void
    {
        $this->ubahSkala(3);
    }

    // Rollback membulatkan nilai ke 2 desimal
    public function down(): void
    {
        $this->ubahSkala(2);
    }

    private function ubahSkala(int $skala): void
    {
        Schema::table('pendataan_pemilahan_sampah', function (Blueprint $table) use ($skala) {
            foreach (self::KOLOM as $kolom) {
                $table->decimal($kolom, 10, $skala)->change();
            }
        });
    }
};
