<?php

namespace App\Models;

use App\Models\Concerns\OwnedByEmail;
use Closure;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PenguranganSampah extends Model
{
    use HasUuids, OwnedByEmail;

    protected $table = 'pengurangan_sampah';
    protected $primaryKey = 'id_sampah';
    protected $guarded = ['id_sampah'];

    protected $casts = [
        'bulan' => 'date',
        'persen_ketaatan' => 'float',
        'timbulan' => 'float',
        'organik_sumber' => 'float',
        'organik_dlh' => 'float',
        'anorganik_sumber' => 'float',
        'pengurangan' => 'float',
        'belum_terkelola' => 'float',
        'persen_pengurangan' => 'float',
    ];

    // Cache halaman publik (login); di-reset hook model & seeder agar UUID/bulan di HTML tidak basi
    public const PUBLIC_BULAN_CACHE_KEY = 'login.bulanList';

    public const PUBLIC_VERSION_CACHE_KEY = 'login.capaian.ver';

    protected static function booted(): void
    {
        static::saved(fn () => self::forgetPublicCache());
        static::deleted(fn () => self::forgetPublicCache());
    }

    // Versi yang sedang dipakai key cache: ['ver' => versi, 'at' => timestamp mulai dipakai]
    public const ACTIVE_VERSION_CACHE_KEY = 'login.capaian.ver.aktif';

    // Jeda minimal (detik) antar pergantian versi aktif: banyak simpan beruntun = 1x hitung ulang
    public const VERSION_DEBOUNCE = 30;

    // Generasi salinan stale rememberSampah(); diganti saat reset segera
    public const STALE_EPOCH_CACHE_KEY = 'login.capaian.stale';

    // Key capaian berisi md5 filter, jadi diganti versinya (entry lama kedaluwarsa sendiri).
    // $segera = false: simpan berfrekuensi tinggi (pendataan/capaian) ikut debounce cacheVersion()
    public static function forgetPublicCache(bool $segera = true): void
    {
        Cache::forget(self::PUBLIC_BULAN_CACHE_KEY);
        Cache::forever(self::PUBLIC_VERSION_CACHE_KEY, (string) Str::ulid());
        if ($segera) {
            // Salinan stale juga tidak dipakai lagi (mis. data orang yang dihapus tidak boleh tampil)
            Cache::forget(self::ACTIVE_VERSION_CACHE_KEY);
            Cache::forever(self::STALE_EPOCH_CACHE_KEY, (string) Str::ulid());
        }
    }

    /**
     * Versi data sampah untuk key cache. Ribuan mahasiswa menyimpan pendataan tiap menit; bila key ikut
     * setiap simpan, cache tak pernah kena. Versi terbaru diadopsi paling cepat tiap VERSION_DEBOUNCE detik
     * (data publik/rekap tertinggal maksimal ±30 detik).
     */
    public static function cacheVersion(): string
    {
        $terbaru = (string) Cache::get(self::PUBLIC_VERSION_CACHE_KEY, '0');
        $aktif = Cache::get(self::ACTIVE_VERSION_CACHE_KEY);
        $sekarang = now()->getTimestamp();

        if (is_array($aktif) && ($aktif['ver'] === $terbaru || $sekarang - $aktif['at'] < self::VERSION_DEBOUNCE)) {
            return $aktif['ver'];
        }

        Cache::forever(self::ACTIVE_VERSION_CACHE_KEY, ['ver' => $terbaru, 'at' => $sekarang]);

        return $terbaru;
    }

    // Batas waktu (detik) satu query hitung cache di DB: query tidak terus jalan setelah PHP menyerah
    public const BATAS_QUERY_DETIK = 50;

    // Maksimal hitungan rekap berat bersamaan di seluruh server (CPU & RAM DB terkendali: SLOT × TMP_TABLE_BYTES)
    public const SLOT_HITUNG = 3;

    // Lama maksimal menunggu (detik) saat belum ada salinan: menunggu key yang sama, lalu menunggu slot
    public const TUNGGU_DETIK = 10;

    /**
     * Cache data sampah per versi (cacheVersion) tanpa stampede:
     * - lock per key: key yang sama tidak pernah dihitung dua kali bersamaan;
     * - slot global (SLOT_HITUNG): hitungan berat dibatasi di seluruh server;
     * - ada salinan lama (stale): request yang tidak dapat lock/slot langsung memakainya, tanpa menunggu;
     * - belum ada salinan (cold start): tunggu maks. TUNGGU_DETIK per tahap lalu 503 (klien mencoba lagi),
     *   TIDAK ikut menghitung di luar slot.
     * $key tanpa versi data sampah (ditambahkan di sini).
     */
    public static function rememberSampah(string $key, Closure $callback): mixed
    {
        $versi = self::cacheVersion();
        $hit = Cache::get($key.'@'.$versi);
        if ($hit !== null) {
            return $hit;
        }

        $staleKey = $key.'@stale.'.Cache::get(self::STALE_EPOCH_CACHE_KEY, '0');
        $stale = Cache::get($staleKey);
        $kunci = Cache::lock('lock.'.$key, self::BATAS_QUERY_DETIK + 10);

        try {
            if ($stale !== null) {
                if (! $kunci->get()) {
                    return $stale;
                }
            } else {
                $kunci->block(self::TUNGGU_DETIK);
                // Request lain baru selesai menghitung key ini
                $hit = Cache::get($key.'@'.$versi);
                if ($hit !== null) {
                    $kunci->release();

                    return $hit;
                }
            }
        } catch (LockTimeoutException) {
            self::sedangDisiapkan();
        }

        try {
            $slot = self::ambilSlot($stale !== null ? 0 : self::TUNGGU_DETIK);
            if ($slot === null) {
                return $stale ?? self::sedangDisiapkan();
            }
            try {
                $nilai = self::denganBatasWaktuQuery($callback);
            } finally {
                $slot->release();
            }
            Cache::put($key.'@'.$versi, $nilai, now()->addMinutes(10));
            Cache::put($staleKey, $nilai, now()->addDay());

            return $nilai;
        } finally {
            $kunci->release();
        }
    }

    // Salah satu dari SLOT_HITUNG lock global; null bila semua terpakai sampai batas tunggu
    private static function ambilSlot(int $tunggu): ?Lock
    {
        $batas = microtime(true) + $tunggu;
        do {
            for ($i = 1; $i <= self::SLOT_HITUNG; $i++) {
                $slot = Cache::lock(self::SLOT_LOCK_PREFIX.$i, self::BATAS_QUERY_DETIK + 10);
                if ($slot->get()) {
                    return $slot;
                }
            }
            if (microtime(true) >= $batas) {
                return null;
            }
            usleep(250000);
        } while (true);
    }

    public const SLOT_LOCK_PREFIX = 'lock.rekap-sampah.slot';

    private static function sedangDisiapkan(): never
    {
        abort(503, 'Data sedang disiapkan, silakan muat ulang sebentar lagi.', ['Retry-After' => 5]);
    }

    // Tabel sementara GROUP BY/DISTINCT rekap di memori (bawaan server 16 MB → jatuh ke disk, ±25x lebih lambat).
    // Hanya selama hitung rekap & maks. SLOT_HITUNG hitungan sekaligus agar RAM server tetap aman
    public const TMP_TABLE_BYTES = 134217728;

    /**
     * Setelan sesi DB selama $callback, lalu dipulihkan: batas lama query (MariaDB max_statement_time detik,
     * MySQL max_execution_time ms) dan batas tabel sementara di memori.
     */
    private static function denganBatasWaktuQuery(Closure $callback): mixed
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return $callback();
        }

        $maria = stripos((string) DB::connection()->getPdo()->getAttribute(\PDO::ATTR_SERVER_VERSION), 'mariadb') !== false;
        [$variabel, $nilai] = $maria ? ['max_statement_time', self::BATAS_QUERY_DETIK] : ['max_execution_time', self::BATAS_QUERY_DETIK * 1000];
        $tmp = self::TMP_TABLE_BYTES;
        DB::statement("SET @rekap_waktu = @@SESSION.{$variabel}, @rekap_tmp = @@SESSION.tmp_table_size, @rekap_heap = @@SESSION.max_heap_table_size,"
            ." SESSION {$variabel} = {$nilai}, SESSION tmp_table_size = {$tmp}, SESSION max_heap_table_size = {$tmp}");

        try {
            return $callback();
        } finally {
            DB::statement("SET SESSION {$variabel} = @rekap_waktu, SESSION tmp_table_size = @rekap_tmp, SESSION max_heap_table_size = @rekap_heap");
        }
    }

    // Target pengurangan sampah terpenuhi bila persentase pengurangan sampah per bulan minimal 20%
    public const TARGET_PENGURANGAN = 20.0;

    public static function terpenuhi($persen): ?bool
    {
        return $persen === null ? null : (float) $persen >= self::TARGET_PENGURANGAN;
    }

    // Klaster PT/wilayah berdasarkan persentase pengurangan sampah: hijau >= 20, kuning 0 – < 20, merah < 0
    public const BATAS_KUNING = 0.0;

    public const KLASTER = [
        'hijau' => ['label' => 'Hijau', 'ket' => '≥ 20%', 'sel' => 'table-success', 'badge' => 'bg-success', 'rgb' => 'C6EFCE'],
        'kuning' => ['label' => 'Kuning', 'ket' => '0% s.d. < 20%', 'sel' => 'table-warning', 'badge' => 'bg-warning', 'rgb' => 'FFEB9C'],
        'merah' => ['label' => 'Merah', 'ket' => '< 0%', 'sel' => 'table-danger', 'badge' => 'bg-danger', 'rgb' => 'FFC7CE'],
    ];

    public static function klaster($persen): ?string
    {
        return match (true) {
            $persen === null => null,
            (float) $persen >= self::TARGET_PENGURANGAN => 'hijau',
            (float) $persen >= self::BATAS_KUNING => 'kuning',
            default => 'merah',
        };
    }

    // Kelas warna sel tabel sesuai klaster; '' bila belum ada data
    public static function warnaSel($persen): string
    {
        return self::KLASTER[static::klaster($persen)]['sel'] ?? '';
    }

    // Capaian pengurangan sampah: min(100, persen / 20 × 100); 100% bila persen >= 20%
    public static function capaian($persen): ?float
    {
        if ($persen === null) {
            return null;
        }

        return min(100.0, round((float) $persen / self::TARGET_PENGURANGAN * 100, 2));
    }

    // bagian / total × 100; null bila total 0
    public static function persen($bagian, $total): ?float
    {
        return (float) $total > 0 ? round((float) $bagian / (float) $total * 100, 2) : null;
    }

    public static function formatAngka($value, int $desimal = 0): string
    {
        return $value === null ? '-' : number_format((float) $value, $desimal, ',', '.');
    }

    public static function formatPersen(?float $value): string
    {
        return $value === null ? '-' : number_format($value, 2, ',', '.').'%';
    }

    // '%' (or null) -> "12,50%", 'kg' -> "1.250,00 kg", null value -> "-".
    public static function formatBaseline(?float $nilai, ?string $satuan): string
    {
        if ($nilai === null) {
            return '-';
        }

        return $satuan === 'kg'
            ? number_format($nilai, 2, ',', '.').' kg'
            : self::formatPersen($nilai);
    }

    public function desa()
    {
        return $this->belongsTo(Desa::class, 'id_desa', 'id_desa');
    }

    public function pjdesa()
    {
        return $this->belongsTo(Pjdesa::class, 'id_pjdesa', 'id_pjdesa');
    }
}
