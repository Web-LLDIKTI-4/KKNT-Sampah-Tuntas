<?php

namespace App\Models;

use App\Models\Concerns\OwnedByEmail;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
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

    // Key capaian berisi md5 filter, jadi diganti versinya (entry lama kedaluwarsa sendiri).
    // $segera = false: simpan berfrekuensi tinggi (pendataan/capaian) ikut debounce cacheVersion()
    public static function forgetPublicCache(bool $segera = true): void
    {
        Cache::forget(self::PUBLIC_BULAN_CACHE_KEY);
        Cache::forever(self::PUBLIC_VERSION_CACHE_KEY, (string) Str::ulid());
        if ($segera) {
            Cache::forget(self::ACTIVE_VERSION_CACHE_KEY);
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

    /**
     * Cache::remember 10 menit tanpa stampede: saat key kosong hanya 1 request yang menghitung,
     * request lain menunggu hasilnya. Lock gagal didapat → hitung langsung (tetap benar, hanya lebih berat).
     */
    public static function rememberLocked(string $key, Closure $callback): mixed
    {
        $hit = Cache::get($key);
        if ($hit !== null) {
            return $hit;
        }

        $remember = fn () => Cache::remember($key, now()->addMinutes(10), $callback);

        try {
            return Cache::lock('lock.'.$key, 120)->block(20, $remember);
        } catch (LockTimeoutException) {
            return $remember();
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
