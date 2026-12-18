<?php

namespace App\Services;

use App\Models\CapaianKegiatan;
use App\Models\PenguranganSampah;
use App\Models\Pjdesa;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Rekap sampah dari Pendataan Sampah Penduduk, per bulan + kelurahan.
 * Kelurahan log = lokasi mahasiswa (mahasiswa_lokasi) tahun terbaru.
 * Persentase dihitung dari total: ketaatan = memilah/rumah, penurunan = terkelola/dihasilkan,
 * penurunan timbulan (= capaian/persen_pengurangan) = 1 - ΣN / Σ(koef × jiwa).
 *
 * Filter: bulan (Y-m), tahun, id_kecamatan, id_desa, kodept, lokasi, kodept_in, bulan_terakhir_desa (bool).
 */
class PenguranganSampahService
{
    // Nilai filter bulan untuk "Semua Bulan"
    public const SEMUA_BULAN = 'semua';

    // Filter bulan untuk query: 'semua' = tanpa filter bulan
    public static function bulanQuery(?string $bulan): ?string
    {
        return $bulan === self::SEMUA_BULAN ? null : $bulan;
    }

    // Memo penempatanData() per kodept
    private array $penempatanData = [];

    public function desaKetua(string $email): ?string
    {
        $pj = Pjdesa::with('mahasiswa')->where('email', $email)->first();
        if (! $pj) {
            return null;
        }

        $pilihan = $pj->mahasiswa
            ? DB::table('mahasiswa_lokasi')
                ->where('id_mahasiswa', $pj->mahasiswa->id_mahasiswa)
                ->where('tahun', now()->year)
                ->value('id_desa')
            : null;

        return $pilihan ?? $pj->id_desa;
    }

    // Persentase & pengurangan selalu dihitung server, nilai dari klien diabaikan
    public static function hitung(array $data): array
    {
        $data['pengurangan'] = round((float) $data['organik_sumber'] + (float) $data['organik_dlh'] + (float) $data['anorganik_sumber'], 2);
        $data['belum_terkelola'] = round((float) $data['timbulan'] - $data['pengurangan'], 2);
        $data['persen_ketaatan'] = PenguranganSampah::persen($data['jml_rumah_memilah'], $data['jml_rumah']);
        $data['persen_pengurangan'] = PenguranganSampah::persen($data['pengurangan'], $data['timbulan']);

        return $data;
    }

    // 1 baris per (bulan, kelurahan, PT): angka dijumlah, persentase dihitung ulang dari total.
    // Kelurahan mahasiswa = mahasiswa_lokasi tahun terbaru (sama dengan sumber pendataan pemilahan)
    public function desaMahasiswa(string $email): ?string
    {
        return DB::table('mahasiswa_lokasi as ml')
            ->join('mahasiswa as m', 'm.id_mahasiswa', '=', 'ml.id_mahasiswa')
            ->where('m.email', $email)
            ->whereNotNull('ml.id_desa')
            ->orderByDesc('ml.tahun')
            ->value('ml.id_desa');
    }

    /**
     * Format LLDIKTI: bulan -> kecamatan -> kelurahan (baris A–L), urut bulan terbaru.
     */
    public function rekapLldikti(array $filter): Collection
    {
        return $this->withJumlah($this->query($filter))
            ->groupBy('s.bulan', 's.id_desa', 'd.desa', 'kc.id_kecamatan', 'kc.kecamatan')
            ->orderByDesc('s.bulan')->orderBy('kc.kecamatan')->orderBy('d.desa')
            ->selectRaw('s.bulan, s.id_desa, d.desa, kc.id_kecamatan, kc.kecamatan')
            ->get()
            ->map(fn ($row) => $this->isiPersen($row))
            ->groupBy('bulan')
            ->map(fn (Collection $perBulan, $bulan) => (object) [
                'bulan' => substr($bulan, 0, 7),
                'nama_bulan' => Carbon::parse($bulan)->translatedFormat('F Y'),
                'kecamatan' => $perBulan->groupBy(fn ($r) => (string) $r->id_kecamatan)
                    ->map(fn (Collection $rows) => (object) [
                        'id_kecamatan' => $rows->first()->id_kecamatan,
                        'kecamatan' => $rows->first()->kecamatan,
                        'desa' => $rows->values(),
                    ])->values(),
            ])
            ->values();
    }

    /**
     * Total & persentase per kecamatan atau per kelurahan, dikunci id-nya.
     */
    public function totalPer(string $kolom, array $filter): Collection
    {
        // desa_pt: kunci gabungan "id_desa|kodept"
        $kolom = (array) [
            'kecamatan' => 'd.id_kecamatan', 'desa' => 's.id_desa', 'kodept' => 's.kodept', 'lokasi' => 's.location_program',
            'desa_pt' => ['s.id_desa', 's.kodept'],
        ][$kolom];

        $query = $this->withPenurunan($this->withJumlah($this->query($filter)))->groupBy($kolom);
        foreach ($kolom as $i => $k) {
            $query->whereNotNull($k)->selectRaw("$k as kunci$i");
        }

        return $query->get()
            ->keyBy(fn ($row) => implode('|', array_map(fn ($i) => $row->{'kunci'.$i}, array_keys($kolom))))
            ->map(fn ($row) => $this->isiPenurunan($this->isiPersen($row)));
    }

    /**
     * totalPer('desa') + totalPer('kecamatan') dalam satu query: kecamatan = jumlah baris desanya
     * (kunci rumah memuat id desa, jadi semua kolom agregat aditif antar desa).
     *
     * @return array{desa: Collection, kecamatan: Collection}
     */
    public function totalDesaKecamatan(array $filter): array
    {
        $desa = $this->withPenurunan($this->withJumlah($this->query($filter)))
            ->groupBy('s.id_desa', 'd.id_kecamatan')
            ->selectRaw('s.id_desa as kunci, d.id_kecamatan')
            ->get();

        $agregat = ['total_jml_rumah', 'total_jml_rumah_memilah', 'total_organik', 'total_anorganik', 'total_residu', 'total_jiwa', 'dihasilkan_berjiwa', 'potensi_timbulan'];
        $kecamatan = $desa->whereNotNull('id_kecamatan')
            ->groupBy('id_kecamatan')
            ->map(function (Collection $rows, $kunci) use ($agregat) {
                $row = (object) ['kunci' => $kunci];
                foreach ($agregat as $kolom) {
                    $row->{$kolom} = $rows->sum(fn ($r) => (float) $r->{$kolom});
                }

                return $this->isiPenurunan($this->isiPersen($row));
            });

        return [
            'desa' => $desa->keyBy('kunci')->map(fn ($row) => $this->isiPenurunan($this->isiPersen($row))),
            'kecamatan' => $kecamatan,
        ];
    }

    public function total(array $filter): object
    {
        return $this->isiPenurunan($this->isiPersen($this->withPenurunan($this->withJumlah($this->query($filter)))
            ->selectRaw('COUNT(*) as jml_data, COUNT(DISTINCT s.id_desa) as jml_desa')
            ->first()));
    }

    /**
     * Data Sampah: 1 baris per log + flag rumah (jml_rumah = 1 hanya di log pertama kunci rumah,
     * jml_rumah_memilah = 1 di baris yang sama bila rumah itu memilah di bulan tsb), dihitung dalam set terfilter.
     * Urut: lokasi program → bulan terbaru → tanggal → kecamatan → desa → id (stabil untuk paging/lazy).
     */
    public function dataSampahQuery(array $filter): Builder
    {
        // Log pertama tiap rumah lewat GROUP BY + join id (tanpa window function: sangat lambat di MariaDB untuk set besar)
        $rumah = $this->rumahPertama($filter)
            ->selectRaw("SUBSTRING_INDEX(SUBSTRING_INDEX(MIN({$this->urutLog()}), '|', -2), '|', 1) as id_pertama");
        $log = $this->logSampah($filter)
            ->selectRaw('kc.kecamatan, d.desa, s.nama_kepala_keluarga, s.alamat_rumah')
            ->leftJoinSub($rumah, 'r', 'r.id_pertama', '=', 's.id_pendataan')
            ->selectRaw('CASE WHEN r.id_pertama IS NULL THEN 0 ELSE 1 END as is_pertama')
            ->selectRaw('CASE WHEN r.memilah = 1 THEN 1 ELSE 0 END as is_memilah');

        // Dibungkus agar filter pencarian (kolom x.*) tidak mengubah flag rumah yang dihitung di set terfilter
        return DB::query()->fromSub($log, 'x')
            ->orderByRaw('x.nama_lokasi IS NULL')->orderBy('x.nama_lokasi')->orderBy('x.lokasi_id')
            ->orderByDesc('x.bulan')->orderBy('x.tanggal')->orderBy('x.kecamatan')->orderBy('x.desa')->orderBy('x.id_pendataan');
    }

    /**
     * Subtotal Data Sampah (Σ baris dataSampahQuery): lokasi → bulan (terbaru dulu) → minggu (hanya $mingguan).
     * Dua GROUP BY tanpa join antar-log: angka log per grup, lalu rumah dihitung di grup log pertamanya.
     */
    public function dataSampahSubtotal(array $filter, bool $mingguan): Collection
    {
        $rows = DB::query()->fromSub($this->logSampah($filter), 'x')
            ->groupBy('x.lokasi_id', 'x.nama_lokasi', 'x.koefisien', 'x.bulan', 'x.minggu')
            ->selectRaw('x.lokasi_id, x.nama_lokasi, x.koefisien, x.bulan, x.minggu, COUNT(*) as jml_log')
            ->selectRaw('COALESCE(SUM(x.organik_kg), 0) as organik, COALESCE(SUM(x.anorganik_kg), 0) as anorganik, COALESCE(SUM(x.residu_kg), 0) as residu')
            ->selectRaw('COALESCE(SUM(x.jiwa), 0) as jiwa')
            ->selectRaw('COALESCE(SUM(CASE WHEN x.jiwa > 0 THEN '.self::dihasilkanSql('x').' END), 0) as dihasilkan_berjiwa')
            ->orderByRaw('x.nama_lokasi IS NULL')->orderBy('x.nama_lokasi')->orderBy('x.lokasi_id')
            ->orderByDesc('x.bulan')->orderBy('x.minggu')
            ->get();

        // Urut log: tanggal|created_at NULL?|created_at|id|lokasi → bagian awal = tanggal, akhir = lokasi log pertama
        $rumah = DB::query()->fromSub($this->rumahPertama($filter)->selectRaw("MIN({$this->urutLog()}) as pertama"), 'r')
            ->selectRaw("NULLIF(SUBSTRING_INDEX(r.pertama, '|', -1), '') as lokasi_id")
            ->selectRaw("DATE_FORMAT(LEFT(r.pertama, 10), '%Y-%m-01') as bulan, FLOOR((DAY(LEFT(r.pertama, 10)) - 1) / 7) + 1 as minggu")
            ->selectRaw('COUNT(*) as jml_rumah, SUM(CASE WHEN r.memilah = 1 THEN 1 ELSE 0 END) as jml_rumah_memilah')
            ->groupBy('lokasi_id', 'bulan', 'minggu')
            ->get()
            ->keyBy(fn ($r) => self::kunciSubtotal($r));

        foreach ($rows as $r) {
            $hit = $rumah[self::kunciSubtotal($r)] ?? null;
            $r->jml_rumah = (int) ($hit->jml_rumah ?? 0);
            $r->jml_rumah_memilah = (int) ($hit->jml_rumah_memilah ?? 0);
        }

        return $rows->groupBy(fn ($r) => (string) $r->lokasi_id)->map(function (Collection $perLokasi) use ($mingguan) {
            $first = $perLokasi->first();
            $koef = $first->koefisien === null ? null : (float) $first->koefisien;

            return (object) [
                'id' => $first->lokasi_id,
                'nama' => $first->nama_lokasi ?? 'Tanpa Lokasi Program',
                'koefisien' => $koef,
                // Jumlah baris log (= recordsTotal tabel detail, tanpa COUNT ulang)
                'jml_log' => (int) $perLokasi->sum('jml_log'),
                'total' => $this->angkaSubtotal($perLokasi, $koef),
                'bulan' => $perLokasi->groupBy('bulan')->map(fn (Collection $perBulan, $bulan) => (object) [
                    'bulan' => substr($bulan, 0, 7),
                    'nama_bulan' => Carbon::parse($bulan)->translatedFormat('F Y'),
                    'subtotal' => $this->angkaSubtotal($perBulan, $koef),
                    'minggu' => $mingguan ? $perBulan->map(fn ($r) => (object) [
                        'minggu' => (int) $r->minggu,
                        'label' => self::labelMinggu((int) $r->minggu, $bulan),
                        'subtotal' => $this->angkaSubtotal(collect([$r]), $koef),
                    ])->values() : collect(),
                ])->values(),
            ];
        })->values();
    }

    // Kolom per log tanpa flag rumah (dasar detail & subtotal)
    private function logSampah(array $filter): Builder
    {
        return $this->query($filter)
            ->leftJoin('lokasi_program as lp', 'lp.id', '=', 's.location_program')
            ->selectRaw('s.id_pendataan, s.location_program as lokasi_id, lp.nama_lokasi, lp.koefisien_timbulan_sampah as koefisien')
            ->selectRaw('s.bulan, FLOOR((DAY(s.tanggal) - 1) / 7) + 1 as minggu, s.tanggal')
            ->selectRaw('s.jiwa, s.organik_kg, s.anorganik_kg, s.residu_kg');
    }

    // 1 baris per kunci rumah (set terfilter): memilah bila salah satu log memilah
    private function rumahPertama(array $filter): Builder
    {
        return $this->query($filter)->groupBy('s.rumah')->selectRaw('MAX(s.memilah) as memilah');
    }

    // Urutan log pertama per rumah: tanggal → created_at (NULL terakhir) → id; panjang tetap agar MIN() = urutan
    private function urutLog(): string
    {
        return "CONCAT(s.tanggal, '|', s.created_at IS NULL, '|', COALESCE(s.created_at, ''), '|', s.id_pendataan, '|', COALESCE(s.location_program, ''))";
    }

    private static function kunciSubtotal(object $r): string
    {
        return ($r->lokasi_id ?? '').'|'.substr((string) $r->bulan, 0, 7).'|'.(int) $r->minggu;
    }

    // Kolom hitung satu baris log (H, M, N, O, P); null = tampil "-"
    public static function barisLog(object $r, ?float $koef): array
    {
        $rumah = (int) $r->is_pertama;
        $memilah = (int) $r->is_memilah;
        $organik = round((float) $r->organik_kg, 2);
        $anorganik = round((float) $r->anorganik_kg, 2);
        $residu = round((float) $r->residu_kg, 2);
        $terkelola = round($organik + $anorganik, 2);
        $dihasilkan = round($terkelola + $residu, 2);
        $jiwa = $r->jiwa === null ? null : (int) $r->jiwa;

        return [
            'jml_rumah' => $rumah,
            'jml_rumah_memilah' => $memilah,
            'persen_ketaatan' => PenguranganSampah::persen($memilah, $rumah),
            'organik' => $organik,
            'anorganik' => $anorganik,
            'residu' => $residu,
            'jml_jiwa' => $jiwa,
            'total_terkelola' => $terkelola,
            'total_dihasilkan' => $dihasilkan,
            'persen_pengelolaan' => PenguranganSampah::persen($terkelola, $dihasilkan),
            'persen_penurunan_timbulan' => self::penurunanTimbulan($dihasilkan, (float) $koef * (int) $jiwa),
        ];
    }

    // Minggu per 7 tanggal: 1 (1–7) … 5 (29–akhir bulan)
    public static function labelMinggu(int $minggu, string $bulan): string
    {
        $akhir = min($minggu * 7, Carbon::parse($bulan)->daysInMonth);

        return 'Minggu '.$minggu.' ('.(($minggu - 1) * 7 + 1).'–'.$akhir.')';
    }

    // Total sampah dihasilkan (N = organik + anorganik + residu) satu baris log pada alias tabel
    private static function dihasilkanSql(string $alias): string
    {
        return "COALESCE({$alias}.organik_kg, 0) + COALESCE({$alias}.anorganik_kg, 0) + COALESCE({$alias}.residu_kg, 0)";
    }

    // (1 - dihasilkan / (koef × jiwa)) × 100; null bila potensi 0 (koef/jiwa kosong). Negatif apa adanya
    private static function penurunanTimbulan(float $dihasilkan, float $potensi): ?float
    {
        return $potensi > 0 ? round((1 - $dihasilkan / $potensi) * 100, 2) : null;
    }

    // Angka subtotal dari baris agregat dataSampahSubtotal(); persen dihitung ulang dari jumlah
    private function angkaSubtotal(Collection $rows, ?float $koef): object
    {
        $rumah = (int) $rows->sum('jml_rumah');
        $memilah = (int) $rows->sum('jml_rumah_memilah');
        $organik = round((float) $rows->sum('organik'), 2);
        $anorganik = round((float) $rows->sum('anorganik'), 2);
        $residu = round((float) $rows->sum('residu'), 2);
        $terkelola = round($organik + $anorganik, 2);
        $dihasilkan = round($terkelola + $residu, 2);
        $jiwa = (int) $rows->sum('jiwa');
        $dihasilkanBerjiwa = round((float) $rows->sum('dihasilkan_berjiwa'), 2);

        return (object) [
            'jml_rumah' => $rumah,
            'jml_rumah_memilah' => $memilah,
            'persen_ketaatan' => PenguranganSampah::persen($memilah, $rumah),
            'organik' => $organik,
            'anorganik' => $anorganik,
            'residu' => $residu,
            'jml_jiwa' => $jiwa,
            'total_terkelola' => $terkelola,
            'total_dihasilkan' => $dihasilkan,
            'persen_pengelolaan' => PenguranganSampah::persen($terkelola, $dihasilkan),
            'persen_penurunan_timbulan' => self::penurunanTimbulan($dihasilkanBerjiwa, (float) $koef * $jiwa),
            // Potensi timbulan (koefisien × jiwa) & dihasilkan berjiwa: dasar total lintas lokasi (totalLokasi)
            'timbulan' => $koef === null ? null : round($koef * $jiwa, 2),
            'dihasilkan_berjiwa' => $dihasilkanBerjiwa,
        ];
    }

    /**
     * Total seluruh lokasi dari dataSampahSubtotal(): angka dijumlah, persen dihitung ulang.
     * Penurunan = 1 − Σ dihasilkan berjiwa ÷ Σ (koefisien × jiwa) tiap lokasi (koefisien berbeda per lokasi).
     */
    public static function totalLokasi(Collection $subtotal): object
    {
        $t = $subtotal->pluck('total');
        $sum = fn (string $key, int $desimal = 2) => round((float) $t->sum($key), $desimal);
        $berKoef = $t->filter(fn ($r) => $r->timbulan !== null);
        $timbulan = round((float) $berKoef->sum('timbulan'), 2);

        return (object) [
            'jml_rumah' => (int) $t->sum('jml_rumah'),
            'jml_rumah_memilah' => (int) $t->sum('jml_rumah_memilah'),
            'persen_ketaatan' => PenguranganSampah::persen($t->sum('jml_rumah_memilah'), $t->sum('jml_rumah')),
            'total_terkelola' => $sum('total_terkelola'),
            'total_dihasilkan' => $sum('total_dihasilkan'),
            'persen_pengelolaan' => PenguranganSampah::persen($sum('total_terkelola'), $sum('total_dihasilkan')),
            'jml_jiwa' => (int) $t->sum('jml_jiwa'),
            'timbulan' => $berKoef->isEmpty() ? null : $timbulan,
            'persen_penurunan_timbulan' => self::penurunanTimbulan((float) $berKoef->sum('dihasilkan_berjiwa'), $timbulan),
        ];
    }

    public function bulanTerakhir(?string $kodept = null, ?int $tahun = null): ?string
    {
        $bulan = $this->query(['kodept' => $kodept, 'tahun' => $tahun])->max('s.tanggal');

        return $bulan ? Carbon::parse($bulan)->format('Y-m') : null;
    }

    public function bulanList(?string $kodept = null): Collection
    {
        return $this->query(['kodept' => $kodept])
            ->distinct()->orderByDesc('s.bulan')
            ->pluck('s.bulan')
            ->map(fn ($b) => Carbon::parse($b)->format('Y-m'));
    }

    /**
     * Laporan berjenjang: kecamatan per lokasi program -> kelurahan -> PT di kelurahan (basis data pendataan).
     * Persentase = penurunan timbulan (1 - ΣN / Σ(koef × jiwa)) pada bulan terpilih (default bulan terakhir yang ada datanya; 'semua' = semua bulan).
     * Filter: bulan, kodept (PT dikunci), id_kecamatan, id_desa.
     * $totalKeseluruhan: key `total` tidak difilter kecamatan (dipakai versi publik).
     */
    public function drilldown(array $filter, bool $totalKeseluruhan = false): array
    {
        $filter['bulan'] = ($filter['bulan'] ?? null) ?: $this->bulanTerakhir($filter['kodept'] ?? null);
        $filterSampah = ['bulan' => self::bulanQuery($filter['bulan']), 'kodept' => $filter['kodept'] ?? null];
        $idKecamatan = $filter['id_kecamatan'] ?? null;
        $idDesa = $filter['id_desa'] ?? null;

        $penempatan = $this->penempatanData($filter['kodept'] ?? null);
        $persenKecamatan = $filter['bulan'] ? $this->totalPer('kecamatan', $filterSampah) : collect();
        $persenDesa = $filter['bulan'] ? $this->totalPer('desa', $filterSampah) : collect();
        $namaLokasi = DB::table('lokasi_program')->pluck('nama_lokasi', 'id');

        $kecamatan = $penempatan->groupBy('location_program')
            ->map(fn (Collection $rows, $lokasi) => (object) [
                'id_lokasi' => $lokasi,
                'nama_lokasi' => $namaLokasi[$lokasi] ?? 'Tanpa Lokasi Program',
                'kecamatan' => $this->sortByCapaian($rows->unique('id_kecamatan')->map(fn ($r) => (object) [
                    'id_kecamatan' => $r->id_kecamatan,
                    'kecamatan' => $r->kecamatan,
                    'persen' => $persenKecamatan[$r->id_kecamatan]->persen_pengurangan ?? null,
                ]), 'kecamatan'),
            ])
            ->values();

        $dataDesa = $idDesa ? $penempatan->where('id_desa', $idDesa) : collect();
        $kelurahan = $idKecamatan
            ? $this->sortByCapaian($penempatan->where('id_kecamatan', $idKecamatan)->unique('id_desa')
                ->map(fn ($r) => (object) [
                    'id_desa' => $r->id_desa,
                    'desa' => $r->desa,
                    'baseline' => $r->baseline !== null ? (float) $r->baseline : null,
                    'satuan_baseline' => $r->satuan_baseline ?? '%',
                    'persen' => $persenDesa[$r->id_desa]->persen_pengurangan ?? null,
                    'persen_ketaatan' => $persenDesa[$r->id_desa]->persen_ketaatan ?? null,
                    'persen_pengelolaan' => $persenDesa[$r->id_desa]->persen_pengelolaan ?? null,
                ]), 'desa')
            : collect();

        return [
            'params' => ['bulan' => $filter['bulan'], 'kecamatan' => $idKecamatan, 'desa' => $idDesa],
            'bulanList' => $this->bulanList($filter['kodept'] ?? null),
            'total' => $this->total($filterSampah + ['id_kecamatan' => $totalKeseluruhan ? null : $idKecamatan]),
            'kecamatan' => $kecamatan,
            'namaKecamatan' => $idKecamatan ? $penempatan->firstWhere('id_kecamatan', $idKecamatan)?->kecamatan : null,
            'kelurahan' => $kelurahan,
            'namaDesa' => $idDesa ? $penempatan->firstWhere('id_desa', $idDesa)?->desa : null,
            // Ketua hanya dicari bila kelurahan muncul dari data
            'kelompok' => $dataDesa->isNotEmpty()
                ? $this->kelompokDiKelurahan($dataDesa, $this->penempatanKetua($filter['kodept'] ?? null, $idDesa), $persenDesa[$idDesa]->persen_pengurangan ?? null)
                : collect(),
        ];
    }

    /**
     * Versi halaman publik (login): drilldown() + persen per lokasi program, total keseluruhan,
     * persen per PT di kelurahan, dan filter klaster (hijau >= 20%) per baris tanpa hitung ulang angka.
     */
    public function drilldownPublik(array $filter): array
    {
        // kodept: dashboard PT/admin; halaman login tanpa kodept (semua PT)
        $kodept = $filter['kodept'] ?? null;
        $data = $this->drilldown(['bulan' => $filter['bulan'] ?? null, 'id_kecamatan' => $filter['id_kecamatan'] ?? null, 'id_desa' => $filter['id_desa'] ?? null, 'kodept' => $kodept], true);
        $bulan = $data['params']['bulan'];
        $klaster = $filter['klaster'] ?? null;
        $cocok = fn ($k) => ! $klaster || $k === $klaster;

        $persenLokasi = $bulan ? $this->totalPer('lokasi', ['bulan' => self::bulanQuery($bulan), 'kodept' => $kodept]) : collect();
        $persenPt = $bulan && $data['params']['desa']
            ? $this->totalPer('kodept', ['bulan' => self::bulanQuery($bulan), 'id_desa' => $data['params']['desa'], 'kodept' => $kodept])
            : collect();

        $data['params']['klaster'] = $klaster;
        $data['total_keseluruhan'] = $data['total'];

        // Persen grup lokasi baru ada di sini, jadi urutan grup ditetapkan setelah diisi; filter klaster menjaga urutan
        $data['kecamatan'] = $this->sortByCapaian($data['kecamatan']->map(function ($lokasi) use ($persenLokasi, $cocok) {
            $lokasi->persen = $persenLokasi[$lokasi->id_lokasi]->persen_pengurangan ?? null;
            $lokasi->klaster = PenguranganSampah::klaster($lokasi->persen);
            $lokasi->kecamatan = $lokasi->kecamatan
                ->each(fn ($r) => $r->klaster = PenguranganSampah::klaster($r->persen))
                ->filter(fn ($r) => $cocok($r->klaster))->values();

            return $lokasi;
        }), 'nama_lokasi')->filter(fn ($lokasi) => $lokasi->kecamatan->isNotEmpty())->values();

        $data['kelurahan'] = $data['kelurahan']
            ->each(fn ($r) => $r->klaster = PenguranganSampah::klaster($r->persen))
            ->filter(fn ($r) => $cocok($r->klaster))->values();

        $data['kelompok'] = $data['kelompok']->each(function ($r) use ($persenPt, $bulan) {
            // Detail hanya capaian bulan terpilih ('semua' = semua bulan); ketua tanpa isian tampil baris kosong (detailPublik)
            $r->capaian = $r->capaian->filter(fn ($c) => $bulan === self::SEMUA_BULAN || ($bulan && str_starts_with((string) $c->bulan, $bulan)))->values();
            $r->persen_pt = $persenPt[$r->kodept]->persen_pengurangan ?? null;
            $r->klaster_pt = PenguranganSampah::klaster($r->persen_pt);
        })->filter(fn ($r) => $cocok($r->klaster_pt));

        // No. kontak semua ketua (1 query); email tidak ikut ke data publik
        $emailKetua = $data['kelompok']->flatMap(fn ($r) => $r->ketua_email->keys())->filter()->unique()->values();
        $phone = $emailKetua->isEmpty() ? collect()
            : DB::table('mahasiswa')->whereIn('email', $emailKetua)->whereNotNull('phone')->pluck('phone', 'email');

        $data['kelompok'] = $this->sortByCapaian($data['kelompok'], 'nama_pt', 'persen_pt')
            // Hanya kolom yang dirender partial publik (tanpa email/nama_ketua) sebelum di-cache
            ->map(fn ($r) => (object) [
                'kodept' => $r->kodept,
                'nama_pt' => $r->nama_pt,
                'lokasi' => $r->lokasi,
                'jumlah_mahasiswa' => $r->jumlah_mahasiswa,
                'jumlah_dpl' => $r->jumlah_dpl,
                'ketua' => $r->ketua,
                'jumlah_ketua' => $r->ketua->count(),
                'persen_pt' => $r->persen_pt,
                'klaster_pt' => $r->klaster_pt,
                'capaian' => $r->capaian->map(fn ($c) => (object) [
                    'permasalahan' => $c->permasalahan,
                    'solusi' => $c->solusi,
                    'kendala' => $c->kendala,
                    'status_capaian' => $c->status_capaian,
                    'phone' => ($phone[$c->email] ?? null) ?: null,
                ]),
                'detail' => $this->detailPublik($r, $phone),
            ])->values();

        return $data;
    }

    /**
     * drilldownPublik() ter-cache per filter (halaman login & dashboard; data sudah tanpa email).
     * Versi peta ikut: berubah saat master desa (mis. baseline) disimpan.
     */
    public function drilldownPublikCache(array $filter): array
    {
        $filter = ['bulan' => $filter['bulan'] ?? null, 'id_kecamatan' => $filter['id_kecamatan'] ?? null, 'id_desa' => $filter['id_desa'] ?? null,
            'klaster' => $filter['klaster'] ?? null, 'kodept' => $filter['kodept'] ?? null];
        $key = 'login.capaian.v11.'.Cache::get(PetaSebaranService::VERSION_CACHE_KEY, 1).'.'.md5(json_encode($filter));

        return PenguranganSampah::rememberSampah($key, fn () => $this->drilldownPublik($filter));
    }

    // Baris detail PTS: 1 per capaian (+ nama & kontak pengisi), plus 1 baris kosong untuk ketua yang belum mengisi
    private function detailPublik(object $kelompok, Collection $phone): Collection
    {
        $baris = fn (?object $c, string $email) => (object) [
            'permasalahan' => $c?->permasalahan,
            'solusi' => $c?->solusi,
            'kendala' => $c?->kendala,
            'status_capaian' => $c?->status_capaian,
            'bulan' => $c?->bulan,
            'nama_ketua' => $kelompok->ketua_email[$email] ?? '-',
            'phone' => ($phone[$email] ?? null) ?: null,
        ];

        $pengisi = $kelompok->capaian->pluck('email')->unique();

        return $kelompok->capaian->toBase()->map(fn ($c) => $baris($c, (string) $c->email))
            ->concat($kelompok->ketua_email->keys()->diff($pengisi)->map(fn ($email) => $baris(null, $email)))
            ->sortBy('nama_ketua')->values();
    }

    /**
     * Export "Capaian Program" (admin): lokasi -> kecamatan (dari drilldownPublik) + SEMUA kelurahan berdata
     * per lokasi|kecamatan. Ikut filter bulan & klaster, ambang klaster sama dengan halaman publik.
     */
    public function capaianProgram(array $filter): array
    {
        $data = $this->drilldownPublik(['bulan' => $filter['bulan'] ?? null, 'klaster' => $filter['klaster'] ?? null]);
        $bulan = $data['params']['bulan'];
        $klaster = $data['params']['klaster'];
        $persenDesa = $bulan ? $this->totalPer('desa', ['bulan' => self::bulanQuery($bulan)]) : collect();

        // Urutan sama dengan tabel kelurahan di layar (sortByCapaian); groupBy menjaga urutan dalam grup
        $kelurahan = $this->sortByCapaian($this->penempatanData(null)
            ->unique(fn ($r) => $r->location_program.'|'.$r->id_desa)
            ->map(function ($r) use ($persenDesa) {
                $persen = $persenDesa[$r->id_desa]->persen_pengurangan ?? null;

                return (object) ['kunci' => $r->location_program.'|'.$r->id_kecamatan, 'desa' => $r->desa, 'persen' => $persen, 'klaster' => PenguranganSampah::klaster($persen)];
            }), 'desa')
            ->filter(fn ($r) => ! $klaster || $r->klaster === $klaster)
            ->groupBy('kunci');

        // null = semua bulan (judul sheet & nama file)
        return ['bulan' => self::bulanQuery($bulan), 'klaster' => $klaster, 'lokasi' => $data['kecamatan'], 'kelurahan' => $kelurahan];
    }

    /**
     * Klaster tiap PT dari persentase pengurangan sampah gabungan kelurahannya (sesuai filter bulan/kecamatan).
     */
    public function klasterPt(array $filter): Collection
    {
        $totalPt = $this->totalPer('kodept', $filter);
        $namaPt = DB::table('ref_satuanpendidikan')->whereIn('npsn', $totalPt->keys())->pluck('nm_lemb', 'npsn');

        return $totalPt->map(fn ($r, $kodept) => (object) [
            'kodept' => $kodept,
            'nama_pt' => $namaPt[$kodept] ?? $kodept,
            'persen' => $r->persen_pengurangan,
            'klaster' => PenguranganSampah::klaster($r->persen_pengurangan),
        ])->sortByDesc('persen');
    }

    /**
     * Capaian KPI semua kelurahan master pada bulan terpilih (default bulan terakhir berdata; 'semua' = semua bulan) + PT di tiap kelurahan.
     * PT = PT berdata ∪ PT berketua ∪ PT bermahasiswa di kelurahan itu; ada_data = pernah ada pendataan di kelurahan itu (bulan apa pun).
     * Mahasiswa/DPL/persen semua kelurahan dihitung sekaligus (tanpa query per kelurahan).
     * tanpaLokasi = baris semu berisi PT bermahasiswa yang tidak muncul di kelurahan mana pun.
     */
    public function capaianKpiKelurahan(?string $bulan): array
    {
        $semua = $bulan === self::SEMUA_BULAN;
        $bulan = $semua ? null : ($bulan ?: $this->bulanTerakhir());
        $hasil = ['bulan' => $semua ? self::SEMUA_BULAN : $bulan, 'bulanList' => collect(), 'kelurahan' => collect(), 'tanpaLokasi' => self::barisTanpaLokasi(collect())];
        $desa = DB::table('desa as d')
            ->leftJoin('kecamatan as kc', 'kc.id_kecamatan', '=', 'd.id_kecamatan')
            ->select('d.id_desa', 'd.desa', 'd.baseline', 'd.satuan_baseline', 'd.id_kecamatan', 'kc.kecamatan')
            ->get();
        if ($desa->isEmpty()) {
            return $hasil;
        }

        // Tanpa bulan terpilih & bukan "semua" = belum ada data, persen kosong
        $adaPersen = $semua || $bulan;
        $persenDesa = $adaPersen ? $this->totalPer('desa', ['bulan' => $bulan]) : collect();
        $persenPt = $adaPersen ? $this->totalPer('desa_pt', ['bulan' => $bulan]) : collect();
        $penempatan = $this->penempatanData(null);
        $ketua = $this->penempatanKetua(null);
        $mahasiswa = DB::table('mahasiswa as m')
            ->join('mahasiswa_lokasi as ml', 'ml.id_mahasiswa', '=', 'm.id_mahasiswa')
            ->where('ml.tahun', now()->year)->whereNotNull('ml.id_desa')
            ->whereNotNull('m.kodept')
            ->groupBy('ml.id_desa', 'm.kodept', 'm.location_program')
            ->selectRaw('ml.id_desa, m.kodept, m.location_program, COUNT(*) as jumlah')
            ->get();

        $kodept = $penempatan->concat($ketua)->concat($mahasiswa)->pluck('kodept')->filter()->unique()->values();
        $namaPt = DB::table('ref_satuanpendidikan')->whereIn('npsn', $kodept)->pluck('nm_lemb', 'npsn');
        $dpl = $this->dplPerLokasi($kodept);
        $kabKota = $this->kabKotaKelurahan($desa, $penempatan->concat($ketua)->concat($mahasiswa));
        $dataPerDesa = $penempatan->whereNotNull('kodept')->groupBy('id_desa');
        $ketuaPerDesa = $ketua->groupBy('id_desa');
        $mahasiswaPerDesa = $mahasiswa->groupBy('id_desa');

        $kelurahan = $desa->map(function ($r) use ($persenDesa, $persenPt, $kabKota, $dataPerDesa, $ketuaPerDesa, $mahasiswaPerDesa, $namaPt, $dpl) {
            $data = $dataPerDesa[$r->id_desa] ?? collect();
            $ketua = $ketuaPerDesa[$r->id_desa] ?? collect();
            $mahasiswa = $mahasiswaPerDesa[$r->id_desa] ?? collect();
            $persen = $persenDesa[$r->id_desa]->persen_pengurangan ?? null;

            $pt = $data->concat($ketua)->concat($mahasiswa)->pluck('kodept')->unique()->map(function ($kode) use ($r, $data, $ketua, $mahasiswa, $persenPt, $namaPt, $dpl) {
                $total = $persenPt[$r->id_desa.'|'.$kode] ?? null;
                $persenPtDesa = $total->persen_pengurangan ?? null;
                $mahasiswaPt = $mahasiswa->where('kodept', $kode);
                $lokasi = $data->concat($ketua)->where('kodept', $kode);

                return (object) [
                    'kodept' => $kode,
                    'nama_pt' => $namaPt[$kode] ?? $kode,
                    'ada_data' => $total !== null || $data->contains('kodept', $kode),
                    'jumlah_mahasiswa' => (int) $mahasiswaPt->sum('jumlah'),
                    // Lokasi mahasiswa hanya dipakai bila PT belum punya data & ketua
                    'jumlah_dpl' => self::jumlahDpl($dpl, $kode, ($lokasi->isEmpty() ? $mahasiswaPt : $lokasi)->pluck('location_program')),
                    'persen_ketaatan' => $total->persen_ketaatan ?? null,
                    'persen_pengelolaan' => $total->persen_pengelolaan ?? null,
                    'persen' => $persenPtDesa,
                    'klaster' => PenguranganSampah::klaster($persenPtDesa),
                ];
            });

            return (object) [
                'id_desa' => $r->id_desa,
                'kab_kota' => $kabKota[$r->id_desa] ?? null,
                'kecamatan' => $r->kecamatan,
                'desa' => $r->desa,
                'baseline' => $r->baseline !== null ? (float) $r->baseline : null,
                'satuan_baseline' => $r->satuan_baseline ?? '%',
                'persen_ketaatan' => $persenDesa[$r->id_desa]->persen_ketaatan ?? null,
                'persen_pengelolaan' => $persenDesa[$r->id_desa]->persen_pengelolaan ?? null,
                'persen' => $persen,
                'klaster' => PenguranganSampah::klaster($persen),
                'pt' => $this->sortByCapaian($pt, 'nama_pt'),
            ];
        });

        return [
            'bulanList' => $this->bulanList(),
            'kelurahan' => $this->sortByCapaian($kelurahan, 'desa'),
            'tanpaLokasi' => self::barisTanpaLokasi($this->ptTanpaLokasi($kelurahan->flatMap(fn ($r) => $r->pt->pluck('kodept'))->unique())),
        ] + $hasil;
    }

    // PT bermahasiswa yang belum punya kelurahan tahun ini dan belum ada pendataan ($tampil = kodept yang sudah muncul di kelurahan)
    private function ptTanpaLokasi(Collection $tampil): Collection
    {
        $mahasiswa = DB::table('mahasiswa')->whereNotNull('kodept')->where('kodept', '<>', '')
            ->groupBy('kodept')->selectRaw('kodept, COUNT(*) as jumlah')
            ->pluck('jumlah', 'kodept')->except($tampil->all());
        if ($mahasiswa->isEmpty()) {
            return collect();
        }

        $kodept = $mahasiswa->keys();
        $namaPt = DB::table('ref_satuanpendidikan')->whereIn('npsn', $kodept)->pluck('nm_lemb', 'npsn');
        // Belum ada kelurahan: DPL = semua DPL PT tsb
        $dpl = DB::table('dpl')->whereIn('kodept', $kodept)->groupBy('kodept')->selectRaw('kodept, COUNT(*) as jumlah')->pluck('jumlah', 'kodept');

        return $this->sortByCapaian($kodept->map(fn ($kode) => (object) [
            'kodept' => (string) $kode,
            'nama_pt' => $namaPt[$kode] ?? (string) $kode,
            'ada_data' => false,
            'jumlah_mahasiswa' => (int) $mahasiswa[$kode],
            'jumlah_dpl' => (int) ($dpl[$kode] ?? 0),
            'persen_ketaatan' => null,
            'persen_pengelolaan' => null,
            'persen' => null,
            'klaster' => null,
        ]), 'nama_pt');
    }

    // Bentuk sama dengan baris kelurahan agar sort & export memakai kode yang sama
    private static function barisTanpaLokasi(Collection $pt): object
    {
        return (object) [
            'id_desa' => null, 'kab_kota' => null, 'kecamatan' => null, 'desa' => 'Belum memilih kelurahan/desa',
            'baseline' => null, 'satuan_baseline' => '%', 'persen_ketaatan' => null, 'persen_pengelolaan' => null,
            'persen' => null, 'klaster' => null, 'pt' => $pt,
        ];
    }

    // Cari (nama PT) & sort untuk grup tanpa lokasi; sort sama dengan PTS di dalam kelurahan
    public function saringTanpaLokasi(object $baris, ?string $cari, ?string $sort, string $dir = 'asc'): object
    {
        $baris = clone $baris;
        if ($cari = trim((string) $cari)) {
            $baris->pt = $baris->pt->filter(fn ($pt) => Str::contains($pt->nama_pt, $cari, true))->values();
        }

        return $this->saringKpiKelurahan(collect([$baris]), null, $sort, $dir)->first();
    }

    /**
     * Nama kab/kota per id_desa (master desa/kecamatan tidak menyimpannya): lokasi program PT di kelurahan itu →
     * lokasi terbanyak kelurahan lain sekecamatan → PIC DLH kecamatan. Tidak diketahui = tidak ada di hasil.
     */
    private function kabKotaKelurahan(Collection $desa, Collection $penempatan): Collection
    {
        $nama = DB::table('lokasi_program')->pluck('nama_lokasi', 'id');
        // Baris pertama menang: urutan $penempatan = prioritas (data → ketua → mahasiswa)
        $perDesa = $penempatan->whereNotNull('location_program')->unique('id_desa')->pluck('location_program', 'id_desa');
        $perKecamatan = $desa->whereNotNull('id_kecamatan')->groupBy('id_kecamatan')
            ->map(fn (Collection $rows) => $rows->map(fn ($r) => $perDesa[$r->id_desa] ?? null)->filter()->countBy()->sortDesc()->keys()->first());
        $perPic = DB::table('pic_dlh')->whereNotNull('id_kecamatan')->whereNotNull('location_program')
            ->orderByDesc('created_at')->orderByDesc('id_pic_dlh')->get(['id_kecamatan', 'location_program'])
            ->unique('id_kecamatan')->pluck('location_program', 'id_kecamatan');

        return $desa->mapWithKeys(fn ($r) => [
            $r->id_desa => $nama[$perDesa[$r->id_desa] ?? $perKecamatan[(string) $r->id_kecamatan] ?? $perPic[(string) $r->id_kecamatan] ?? ''] ?? null,
        ])->filter();
    }

    /**
     * Cari (kab/kota, kecamatan, kelurahan, nama PT; kelurahan tampil utuh) lalu urutkan hasil capaianKpiKelurahan().
     * Urutan selalu bertingkat Kab/Kota → Kecamatan (A–Z, kosong di akhir) agar tabel bisa dikelompokkan;
     * sort berlaku untuk kelurahan di dalam kecamatan dan PTS di dalam kelurahan (kosong selalu di akhir, tie nama).
     * Mahasiswa/DPL kelurahan = jumlah PTS-nya; baseline hanya kelurahan; klaster Hijau → Merah (tie persen tertinggi).
     * Tanpa sort: urutan bawaan (persen tertinggi dulu).
     */
    public function saringKpiKelurahan(Collection $kelurahan, ?string $cari, ?string $sort, string $dir = 'asc'): Collection
    {
        if ($cari = trim((string) $cari)) {
            $kelurahan = $kelurahan->filter(fn ($r) => Str::contains(
                collect([$r->kab_kota, $r->kecamatan, $r->desa])->concat($r->pt->pluck('nama_pt'))->implode("\n"), $cari, true
            ));
        }

        $arah = $dir === 'desc' ? -1 : 1;
        // Kosong selalu di akhir, apa pun arahnya; teks dibanding natural tanpa huruf besar/kecil
        $banding = function ($x, $y, int $arah = 1) {
            if (($x === null) !== ($y === null)) {
                return $x === null ? 1 : -1;
            }

            return $arah * (is_string($x) ? strnatcasecmp($x, (string) $y) : $x <=> $y);
        };
        $nama = fn ($v) => ($v ?? '') === '' ? null : $v;
        $angka = fn ($v) => $v === null ? null : (float) $v;
        $peringkat = array_flip(array_keys(PenguranganSampah::KLASTER));

        // [nilai kelurahan, nilai PTS (null = PTS tidak diurutkan)]
        [$nilaiKel, $nilaiPt] = match ($sort) {
            'desa' => [fn ($r) => $nama($r->desa), fn ($pt) => $nama($pt->nama_pt)],
            'klaster' => [fn ($r) => $peringkat[$r->klaster] ?? null, fn ($pt) => $peringkat[$pt->klaster] ?? null],
            'ketaatan' => [fn ($r) => $angka($r->persen_ketaatan), fn ($pt) => $angka($pt->persen_ketaatan)],
            'pengelolaan' => [fn ($r) => $angka($r->persen_pengelolaan), fn ($pt) => $angka($pt->persen_pengelolaan)],
            'penurunan' => [fn ($r) => $angka($r->persen), fn ($pt) => $angka($pt->persen)],
            'baseline' => [fn ($r) => $angka($r->baseline), null],
            'mahasiswa' => [fn ($r) => (int) $r->pt->sum('jumlah_mahasiswa'), fn ($pt) => (int) $pt->jumlah_mahasiswa],
            'dpl' => [fn ($r) => (int) $r->pt->sum('jumlah_dpl'), fn ($pt) => (int) $pt->jumlah_dpl],
            default => [null, null],
        };
        // Klaster sama: persen tertinggi dulu, lalu nama
        $tie = fn ($a, $b, string $kolomNama) => ($sort === 'klaster' ? $b->persen <=> $a->persen : 0)
            ?: strnatcasecmp((string) $a->{$kolomNama}, (string) $b->{$kolomNama});

        // sort() stabil: tanpa sort, urutan bawaan dipertahankan di dalam kecamatan
        $kelurahan = $kelurahan->sort(fn ($a, $b) => $banding($nama($a->kab_kota), $nama($b->kab_kota))
            ?: $banding($nama($a->kecamatan), $nama($b->kecamatan))
            ?: ($nilaiKel ? $banding($nilaiKel($a), $nilaiKel($b), $arah) ?: $tie($a, $b, 'desa') : 0)
        )->values();

        if (! $nilaiPt) {
            return $kelurahan;
        }

        // Clone: objek kelurahan bisa berasal dari cache yang dipakai ulang
        return $kelurahan->map(function ($r) use ($banding, $nilaiPt, $arah, $tie) {
            $r = clone $r;
            $r->pt = $r->pt->sort(fn ($a, $b) => $banding($nilaiPt($a), $nilaiPt($b), $arah) ?: $tie($a, $b, 'nama_pt'))->values();

            return $r;
        });
    }

    /**
     * Detail capaian PT di satu kelurahan (modal Capaian KPI): baris sama dengan detail PTS laporan publik,
     * disaring bulan ('semua' = semua bulan); ketua yang belum mengisi tetap tampil 1 baris kosong.
     */
    public function detailPtKelurahan(string $idDesa, string $kodept, ?string $bulan): Collection
    {
        $ketua = $this->penempatanKetua($kodept, $idDesa);
        if ($ketua->isEmpty()) {
            return collect();
        }

        $email = $ketua->pluck('email')->unique()->values();
        $capaian = CapaianKegiatan::whereIn('email', $email)
            ->when($bulan && $bulan !== self::SEMUA_BULAN, fn ($q) => $q->whereBetween('bulan', [$bulan.'-01', Carbon::createFromFormat('Y-m-d', $bulan.'-01')->endOfMonth()->toDateString()]))
            ->orderByDesc('bulan')->orderByDesc('created_at')
            ->get();
        $phone = DB::table('mahasiswa')->whereIn('email', $email)->whereNotNull('phone')->pluck('phone', 'email');

        return $this->detailPublik((object) [
            'capaian' => $capaian,
            'ketua_email' => $ketua->unique('email')->mapWithKeys(fn ($r) => [$r->email => $r->nama_ketua ?: '-']),
        ], $phone);
    }

    // Jumlah DPL per "kodept|location_program"
    private function dplPerLokasi(Collection $kodept): Collection
    {
        return $kodept->isEmpty() ? collect() : DB::table('dpl')->whereIn('kodept', $kodept)
            ->groupBy('kodept', 'location_program')
            ->selectRaw('kodept, location_program, COUNT(*) as jumlah')
            ->get()->keyBy(fn ($r) => $r->kodept.'|'.$r->location_program);
    }

    // DPL PT = jumlah DPL PT tsb di lokasi program yang dipakai di kelurahan (lokasi unik)
    private static function jumlahDpl(Collection $dpl, string $kodept, Collection $lokasi): int
    {
        return $lokasi->unique()->sum(fn ($l) => (int) ($dpl[$kodept.'|'.$l]->jumlah ?? 0));
    }

    // Daftar lokasi/kecamatan/kelurahan/PT dari data pendataan (semua bulan); tanpa email pengisi
    private function penempatanData(?string $kodept): Collection
    {
        return $this->penempatanData[(string) $kodept] ??= $this->query(['kodept' => $kodept])
            ->whereNotNull('kc.id_kecamatan')
            ->groupBy('s.location_program', 's.id_desa', 's.kodept', 'd.desa', 'd.baseline', 'd.satuan_baseline', 'd.id_kecamatan', 'kc.kecamatan')
            ->select('s.location_program', 's.id_desa', 'd.desa', 'd.baseline', 'd.satuan_baseline', 'd.id_kecamatan', 'kc.kecamatan', 's.kodept')
            ->get();
    }

    // Kelurahan tiap ketua kelompok (atribut ketua): pilihan lokasi tahun berjalan, fallback penempatan pj_desa
    private function penempatanKetua(?string $kodept, ?string $idDesa = null): Collection
    {
        $ketua = DB::table('pj_desa as pj')
            ->join('mahasiswa as m', 'm.email', '=', 'pj.email')
            ->leftJoin('mahasiswa_lokasi as ml', fn ($j) => $j->on('ml.id_mahasiswa', '=', 'm.id_mahasiswa')->where('ml.tahun', now()->year))
            ->whereNotNull('m.kodept')
            ->when($kodept, fn (Builder $q, $v) => $q->where('m.kodept', $v))
            ->selectRaw('pj.id_pjdesa, pj.email, m.nama as nama_ketua, m.location_program, m.kodept, COALESCE(ml.id_desa, pj.id_desa) as id_desa');

        return DB::query()->fromSub($ketua, 'k')
            ->join('desa as d', 'd.id_desa', '=', 'k.id_desa')
            ->leftJoin('kecamatan as kc', 'kc.id_kecamatan', '=', 'd.id_kecamatan')
            ->when($idDesa, fn (Builder $q, $v) => $q->where('k.id_desa', $v))
            ->select('k.*', 'd.desa', 'd.id_kecamatan', 'kc.kecamatan')
            ->get();
    }

    // PT = PT berdata ∪ PT berketua di kelurahan ini; PT tanpa ketua → ketua/capaian kosong
    private function kelompokDiKelurahan(Collection $pt, Collection $ketua, ?float $persen): Collection
    {
        $first = $pt->first();
        $pt = $pt->whereNotNull('kodept');
        $kodept = $pt->pluck('kodept')->concat($ketua->pluck('kodept'))->unique()->values();
        if ($kodept->isEmpty()) {
            return collect();
        }

        $namaPt = DB::table('ref_satuanpendidikan')->whereIn('npsn', $kodept)->pluck('nm_lemb', 'npsn');
        $mahasiswa = DB::table('mahasiswa as m')
            ->join('mahasiswa_lokasi as ml', 'ml.id_mahasiswa', '=', 'm.id_mahasiswa')
            ->where('ml.tahun', now()->year)->where('ml.id_desa', $first->id_desa)
            ->whereIn('m.kodept', $kodept)
            ->groupBy('m.kodept')
            ->selectRaw('m.kodept, COUNT(*) as jumlah')
            ->pluck('jumlah', 'kodept');
        $dpl = $this->dplPerLokasi($kodept);
        // Urut bulan terbaru
        $capaian = $ketua->isEmpty() ? collect() : CapaianKegiatan::whereIn('email', $ketua->pluck('email'))
            ->orderByDesc('bulan')->orderByDesc('created_at')
            ->get();

        // 1 baris per PT di kelurahan ini; detail = gabungan capaian semua ketua PT tsb
        return $kodept->map(function ($kode) use ($pt, $ketua, $first, $namaPt, $mahasiswa, $dpl, $persen, $capaian) {
            $rows = $ketua->where('kodept', $kode);

            return (object) [
                'kodept' => $kode,
                'nama_pt' => $namaPt[$kode] ?? $kode,
                'lokasi' => $first->desa.', '.$first->kecamatan,
                'jumlah_mahasiswa' => (int) ($mahasiswa[$kode] ?? 0),
                'jumlah_dpl' => self::jumlahDpl($dpl, $kode, $pt->where('kodept', $kode)->pluck('location_program')->concat($rows->pluck('location_program'))),
                'jumlah_ketua' => $rows->count(),
                'nama_ketua' => $rows->map(fn ($r) => $r->nama_ketua ?: $r->email)->implode(', ') ?: '-',
                // Distinct per email (akses ketua = terdaftar di pj_desa); nama kosong → '-'
                'ketua' => $rows->unique('email')->map(fn ($r) => $r->nama_ketua ?: '-')->sort()->values(),
                // email => nama ketua; dipakai drilldownPublik(), tidak ikut ke data publik
                'ketua_email' => $rows->unique('email')->mapWithKeys(fn ($r) => [$r->email => $r->nama_ketua ?: '-']),
                'persen' => $persen,
                'capaian' => $capaian->whereIn('email', $rows->pluck('email')->all())->values(),
            ];
        })->values();
    }

    // Urutan default tabel capaian: persen tertinggi dulu, persen null di akhir, seri → nama (natural, case-insensitive)
    private function sortByCapaian(Collection $rows, string $nameKey, string $persenKey = 'persen'): Collection
    {
        return $rows->sort(fn ($a, $b) => ($a->{$persenKey} === null) <=> ($b->{$persenKey} === null)
            ?: $b->{$persenKey} <=> $a->{$persenKey}
            ?: strnatcasecmp((string) $a->{$nameKey}, (string) $b->{$nameKey})
        )->values();
    }

    // Satu baris per log: bulan (Y-m-01), kelurahan mahasiswa, kunci rumah (kelurahan|bulan|alamat)
    private function query(array $filter): Builder
    {
        $log = $this->logQuery($filter)
            ->selectRaw("p.email, lm.kodept, lm.location_program, ml.id_desa, p.tanggal, DATE_FORMAT(p.tanggal, '%Y-%m-01') as bulan, p.memilah, p.organik_kg, p.anorganik_kg, p.residu_kg")
            ->selectRaw('p.id_pendataan, p.created_at, p.nama_kepala_keluarga, p.alamat_rumah, p.jumlah_anggota_keluarga as jiwa')
            // MD5: kunci pendek agar join/distinct kunci rumah tidak membandingkan string panjang
            // alamat_key: kolom generated (alamat lowercase alfanumerik), tidak dihitung ulang per query.
            // Biner 16 byte (bukan teks hex 128 byte utf8mb4): tabel sementara GROUP BY/DISTINCT tetap muat di memori
            ->selectRaw("UNHEX(MD5(CONCAT_WS('|', ml.id_desa, DATE_FORMAT(p.tanggal, '%Y-%m'), p.alamat_key))) as rumah");

        return DB::query()->fromSub($log, 's')
            ->join('desa as d', 'd.id_desa', '=', 's.id_desa')
            ->leftJoin('kecamatan as kc', 'kc.id_kecamatan', '=', 'd.id_kecamatan')
            ->when($filter['id_kecamatan'] ?? null, fn (Builder $q, $v) => $q->where('d.id_kecamatan', $v))
            ->when($filter['id_desa'] ?? null, fn (Builder $q, $v) => $q->where('s.id_desa', $v))
            // Hanya log di bulan terakhir masing-masing kelurahan (dalam set terfilter yang sama)
            ->when($filter['bulan_terakhir_desa'] ?? false, function (Builder $q) use ($filter) {
                // Subquery ringan: tanpa kunci rumah; filter desa/kecamatan sudah diterapkan di query luar
                $terakhir = $this->logQuery(array_diff_key($filter, ['bulan' => 0]))
                    ->groupBy('ml.id_desa')
                    ->selectRaw("ml.id_desa, MAX(DATE_FORMAT(p.tanggal, '%Y-%m-01')) as bulan");
                $q->joinSub($terakhir, 'bt', fn ($j) => $j->on('bt.id_desa', '=', 's.id_desa')->on('bt.bulan', '=', 's.bulan'));
            });
    }

    // Log pendataan + kelurahan terakhir mahasiswa, terfilter bulan/tahun/PT/lokasi (tanpa kolom select)
    private function logQuery(array $filter): Builder
    {
        $lokasiTerakhir = DB::table('mahasiswa_lokasi')
            ->whereNotNull('id_desa')
            ->groupBy('id_mahasiswa')
            ->selectRaw('id_mahasiswa, MAX(tahun) as tahun');

        return DB::table('pendataan_pemilahan_sampah as p')
            ->join('mahasiswa as lm', 'lm.email', '=', 'p.email')
            ->joinSub($lokasiTerakhir, 'lt', 'lt.id_mahasiswa', '=', 'lm.id_mahasiswa')
            ->join('mahasiswa_lokasi as ml', fn ($j) => $j->on('ml.id_mahasiswa', '=', 'lt.id_mahasiswa')->on('ml.tahun', '=', 'lt.tahun'))
            // 'semua' = tanpa filter bulan
            ->when(self::bulanQuery($filter['bulan'] ?? null), function (Builder $q, $v) {
                $awal = Carbon::createFromFormat('Y-m-d', $v.'-01')->startOfDay();
                $q->whereBetween('p.tanggal', [$awal->toDateString(), $awal->copy()->endOfMonth()->toDateString()]);
            })
            ->when($filter['tahun'] ?? null, fn (Builder $q, $v) => $q->whereBetween('p.tanggal', [$v.'-01-01', $v.'-12-31']))
            // Filter PT/lokasi di query dalam agar derived table tidak memuat semua pendataan
            ->when($filter['kodept'] ?? null, fn (Builder $q, $v) => $q->where('lm.kodept', $v))
            ->when($filter['lokasi'] ?? null, fn (Builder $q, $v) => $q->where('lm.location_program', $v))
            // Daftar PT hasil pilihan klaster; daftar kosong = tidak ada data
            ->when(array_key_exists('kodept_in', $filter), fn (Builder $q) => $q->whereIn('lm.kodept', $filter['kodept_in']));
    }

    private function withJumlah(Builder $query): Builder
    {
        return $query->selectRaw('COUNT(DISTINCT s.rumah) as total_jml_rumah')
            ->selectRaw('COUNT(DISTINCT CASE WHEN s.memilah = 1 THEN s.rumah END) as total_jml_rumah_memilah')
            ->selectRaw('COALESCE(SUM(s.organik_kg), 0) as total_organik')
            ->selectRaw('COALESCE(SUM(s.anorganik_kg), 0) as total_anorganik')
            ->selectRaw('COALESCE(SUM(s.residu_kg), 0) as total_residu');
    }

    // Field baris rekap (kolom D–L LLDIKTI); persen null bila pembagi 0
    private function isiPersen(object $row): object
    {
        $row->jml_rumah = (int) $row->total_jml_rumah;
        $row->jml_rumah_memilah = (int) $row->total_jml_rumah_memilah;
        $row->organik = round((float) $row->total_organik, 2);
        $row->anorganik = round((float) $row->total_anorganik, 2);
        $row->residu = round((float) $row->total_residu, 2);
        $row->total_terkelola = round($row->organik + $row->anorganik, 2);
        $row->total_dihasilkan = round($row->total_terkelola + $row->residu, 2);
        $row->persen_ketaatan = PenguranganSampah::persen($row->jml_rumah_memilah, $row->jml_rumah);
        $row->persen_penurunan = PenguranganSampah::persen($row->total_terkelola, $row->total_dihasilkan);
        // Sama dengan persen_pengelolaan Data Sampah (barisLog/angkaSubtotal)
        $row->persen_pengelolaan = $row->persen_penurunan;

        return $row;
    }

    // Kolom agregat penurunan timbulan; hanya log dengan jiwa > 0 & koefisien > 0
    private function withPenurunan(Builder $query): Builder
    {
        $berjiwa = 's.jiwa > 0 AND lp.koefisien_timbulan_sampah > 0';

        return $query->leftJoin('lokasi_program as lp', 'lp.id', '=', 's.location_program')
            ->selectRaw('COALESCE(SUM(s.jiwa), 0) as total_jiwa')
            ->selectRaw("SUM(CASE WHEN {$berjiwa} THEN ".self::dihasilkanSql('s').' END) as dihasilkan_berjiwa')
            ->selectRaw("SUM(CASE WHEN {$berjiwa} THEN s.jiwa * lp.koefisien_timbulan_sampah END) as potensi_timbulan");
    }

    // Penurunan timbulan dari total grup: 1 - ΣN / Σ(koef × jiwa) (= kolom P rekap); jadi persen capaian
    private function isiPenurunan(object $row): object
    {
        $row->jml_jiwa = (int) $row->total_jiwa;
        $row->persen_penurunan_timbulan = self::penurunanTimbulan((float) $row->dihasilkan_berjiwa, (float) $row->potensi_timbulan);
        $row->persen_pengurangan = $row->persen_penurunan_timbulan;

        return $row;
    }
}
