<?php

namespace App\Http\Requests\Auth;

use App\Services\PetaSebaranService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class PetaSebaranRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $options = $this->options();

        // Hanya nilai dari daftar opsi, agar kombinasi key cache terbatas
        return [
            'tahun' => ['nullable', 'string', Rule::in([...array_map('strval', $options['tahun']), PetaSebaranService::SEMUA_TAHUN])],
            // 1–12; kosong = semua bulan
            'bulan' => ['nullable', 'string', Rule::in(array_map('strval', range(1, 12)))],
            'kodept' => ['nullable', 'string', 'max:20', Rule::in(array_column($options['pt'], 'kodept'))],
        ];
    }

    private function options(): array
    {
        return Cache::remember(PetaSebaranService::FILTER_CACHE_KEY, now()->addMinutes(10), fn () => app(PetaSebaranService::class)->options());
    }

    // tahun: kosong = tahun berjalan, 'semua' = null (semua tahun); bulan hanya berlaku bila tahun dipilih
    public function filter(): array
    {
        $tahun = $this->validated('tahun');
        $tahun = $tahun === PetaSebaranService::SEMUA_TAHUN ? null : (int) ($tahun ?? date('Y'));
        $bulan = $this->validated('bulan');

        return [
            'tahun' => $tahun,
            'bulan' => $tahun === null || $bulan === null ? null : (int) $bulan,
            'kodept' => $this->validated('kodept'),
        ];
    }
}
