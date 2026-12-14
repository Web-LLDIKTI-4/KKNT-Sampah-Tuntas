<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Carbon;

// Filter bulan (Y-m) untuk tabel & export; kosong/tidak valid = semua bulan
class BulanFilter
{
    public const PARAM = 'bulan';

    public const SEMUA_LABEL = 'Semua Bulan';

    public static function parse(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)) {
            return null;
        }

        return $value;
    }

    public static function fromRequest(): ?string
    {
        return self::parse(request()->input(self::PARAM));
    }

    // Rentang [awal bulan, awal bulan berikutnya): aman untuk kolom date maupun datetime, tetap pakai index
    public static function apply(Builder $query, string $column, ?string $bulan): Builder
    {
        if ($bulan === null) {
            return $query;
        }

        $awal = Carbon::createFromFormat('!Y-m', $bulan);

        return $query->where($column, '>=', $awal->toDateString())
            ->where($column, '<', $awal->copy()->addMonth()->toDateString());
    }

    /**
     * Bulan yang punya data, terbaru dulu.
     *
     * @return array<string, string> ['2026-12' => 'Desember 2026']
     */
    public static function options(Builder $query, string $column): array
    {
        return (clone $query)
            ->reorder()
            ->selectRaw("DISTINCT DATE_FORMAT({$column}, '%Y-%m') as ym")
            ->whereNotNull($column)
            ->orderByDesc('ym')
            ->pluck('ym')
            ->mapWithKeys(fn ($ym) => [$ym => self::label($ym)])
            ->all();
    }

    public static function label(?string $bulan): string
    {
        return $bulan === null
            ? self::SEMUA_LABEL
            : Carbon::createFromFormat('!Y-m', $bulan)->locale('id')->translatedFormat('F Y');
    }
}
