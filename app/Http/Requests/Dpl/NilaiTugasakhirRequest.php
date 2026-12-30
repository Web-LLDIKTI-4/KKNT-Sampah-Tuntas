<?php

namespace App\Http\Requests\Dpl;

use App\Http\Requests\AjaxFormRequest;

class NilaiTugasakhirRequest extends AjaxFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'dpl';
    }

    public function rules(): array
    {
        return [
            'id_tugasakhir' => ['required', 'uuid'],
            'nilai_dpl' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
        ];
    }

    public function messages(): array
    {
        return [
            'nilai_dpl.required' => 'Nilai DPL harus di isi.',
            'nilai_dpl.numeric' => 'Nilai DPL harus angka.',
            'nilai_dpl.decimal' => 'Nilai DPL maksimal 2 angka di belakang koma.',
            'nilai_dpl.between' => 'Nilai DPL harus 0 - 100.',
        ];
    }
}
