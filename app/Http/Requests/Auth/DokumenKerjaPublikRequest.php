<?php

namespace App\Http\Requests\Auth;

use App\Http\Controllers\DokumenKerjaPublikController;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DokumenKerjaPublikRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kodept' => ['required', 'string', 'regex:/^[0-9A-Za-z]{1,10}$/'],
            'jenis' => ['required', 'string', Rule::in(array_keys(DokumenKerjaPublikController::MODELS))],
        ];
    }
}
