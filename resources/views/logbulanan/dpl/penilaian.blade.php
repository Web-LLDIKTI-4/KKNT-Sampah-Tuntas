<div>{!! \App\Support\HtmlSanitizer::clean($logbulanan->deskripsi) !!}</div>
<hr>
<form method="POST" id="form-simpan" action="{{ url('admlogbulanan/updatenilai') }}" data-ajax-form>
    @csrf
    @method('PUT')
    <input type="hidden" name="id_logbulanan" value="{{$logbulanan->id_logbulanan}}">
    <div class="form-group form-floating form-floating-outline mb-6">
        <input type="number" name="nilai" id="nilai" class="form-control" required min="0" max="100" step="0.01" inputmode="decimal" placeholder="0 - 100" value="{{ $logbulanan->nilai }}">
        <label for="nilai">Nilai (0 - 100, boleh desimal, mis. 86.87)</label>
        <small id="nilai_error" class="text-danger"></small>
    </div>
    <div class="form-group form-floating form-floating-outline mb-6">
        <textarea name="hasil_verifikasi" class="form-control">{{ $logbulanan->hasil_verifikasi }}</textarea>
        <label>Catatan Hasil Verifikasi</label>
    </div>
    <div>
        <x-button.save formId="form-simpan">
            Simpan
        </x-button.save>
    </div>
</form>
