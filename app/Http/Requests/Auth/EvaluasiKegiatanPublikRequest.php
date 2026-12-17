<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class EvaluasiKegiatanPublikRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kodept' => ['required', 'string', 'regex:/^[0-9A-Za-z]{1,10}$/'],
        ];
    }
}
