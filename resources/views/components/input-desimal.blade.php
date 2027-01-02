@props(['desimal' => null])
{{-- Input angka, koma/titik sebagai desimal (server: AjaxFormRequest::$decimalFields).
     Bukan type=number: browser berbahasa Inggris membuang koma (0,439 jadi 439) --}}
<input type="text" inputmode="decimal" autocomplete="off" pattern="\d+([.,]\d{{ $desimal ? '{1,'.$desimal.'}' : '+' }})?" title="Angka, contoh 0,5 atau 0.5{{ $desimal ? ' (maks. '.$desimal.' angka di belakang koma)' : '' }}" {{ $attributes->merge(['class' => 'form-control form-control-sm']) }}>
