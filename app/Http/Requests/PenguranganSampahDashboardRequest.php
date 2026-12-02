<?php

namespace App\Http\Requests;

use App\Models\PenguranganSampah;
use App\Services\PenguranganSampahService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PenguranganSampahDashboardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kodept' => ['nullable', 'string', 'max:10', 'exists:ref_satuanpendidikan,npsn'],
            'bulan' => ['nullable', 'regex:/^('.PenguranganSampahService::SEMUA_BULAN.'|\d{4}-(0[1-9]|1[0-2]))$/'],
            'kecamatan' => ['nullable', 'string', 'max:36', 'exists:kecamatan,id_kecamatan'],
            'desa' => ['nullable', 'string', 'max:36', 'exists:desa,id_desa'],
            'klaster' => ['nullable', 'string', Rule::in(array_keys(PenguranganSampah::KLASTER))],
        ];
    }
}
