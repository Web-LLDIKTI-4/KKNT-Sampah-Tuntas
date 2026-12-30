<?php

namespace App\Http\Requests\Dpl;

use App\Http\Requests\AjaxFormRequest;

class PenilaianLogbulananRequest extends AjaxFormRequest
{
    public function rules(): array
    {
        return [
            'id_logbulanan' => ['required', 'uuid'],
            'nilai' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'hasil_verifikasi' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function messages(): array
    {
        return [
            'nilai.required' => 'Nilai harus diisi.',
            'nilai.numeric' => 'Nilai harus angka.',
            'nilai.decimal' => 'Nilai maksimal 2 angka di belakang koma.',
            'nilai.between' => 'Nilai harus 0 - 100.',
        ];
    }
}
