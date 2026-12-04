<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kunci alamat rumah (lowercase alfanumerik) disimpan sebagai kolom generated STORED,
 * agar rekap sampah tidak menjalankan REGEXP_REPLACE di setiap baris setiap query.
 * Catatan: ALTER membangun ulang tabel; jalankan saat trafik rendah.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ekspresi = $this->ekspresi($this->supportsRegexpReplace());

        Schema::table('pendataan_pemilahan_sampah', function (Blueprint $table) use ($ekspresi) {
            $table->string('alamat_key')->nullable()->storedAs($ekspresi)->after('alamat_rumah');
        });
    }

    public function down(): void
    {
        Schema::table('pendataan_pemilahan_sampah', function (Blueprint $table) {
            $table->dropColumn('alamat_key');
        });
    }

    // Publik agar kesetaraan fallback bisa diuji
    public function ekspresi(bool $regexp): string
    {
        if ($regexp) {
            return "REGEXP_REPLACE(LOWER(alamat_rumah), '[^a-z0-9]', '')";
        }

        // Fallback DB tanpa REGEXP_REPLACE: buang spasi & tanda baca umum
        $text = 'LOWER(alamat_rumah)';
        foreach (["' '", "'.'", "','", "'-'", "'/'", "''''", "'\"'", "'('", "')'", "':'", "';'", "'#'", "'_'", "'&'", 'CHAR(9)'] as $char) {
            $text = "REPLACE({$text}, {$char}, '')";
        }

        return $text;
    }

    // REGEXP_REPLACE tersedia di MySQL >= 8.0.4 dan MariaDB >= 10.0.5
    private function supportsRegexpReplace(): bool
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return false;
        }
        $raw = preg_replace('/^5\.5\.5-/', '', (string) DB::connection()->getPdo()->getAttribute(\PDO::ATTR_SERVER_VERSION));
        if (! preg_match('/\d+\.\d+\.\d+/', $raw, $m)) {
            return false;
        }

        return version_compare($m[0], stripos($raw, 'mariadb') !== false ? '10.0.5' : '8.0.4', '>=');
    }
};
