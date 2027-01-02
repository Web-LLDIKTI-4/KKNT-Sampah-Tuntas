<?php

namespace App\Http\Requests\Mahasiswa;

use App\Http\Requests\AjaxFormRequest;
use App\Models\Kehadiran;
use App\Services\AttendanceService;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class LogkegiatanRequest extends AjaxFormRequest
{
    public const FIELDS = [
        'tanggal', 'deskripsi', 'volume', 'satuan', 'id_kategori', 'nama_aktivitas', 'tautan',
    ];

    protected array $htmlFields = ['deskripsi'];

    protected array $dateFields = ['tanggal'];

    protected array $decimalFields = ['volume'];

    public function rules(): array
    {
        return [
            'id_log' => [Rule::requiredIf($this->isUpdate()), 'nullable', 'uuid'],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'deskripsi' => [
                'required', 'string', 'max:65000',
                Rule::unique('logkegiatan', 'deskripsi')
                    ->where('email', $this->user()->email)
                    ->where('tanggal', $this->input('tanggal'))
                    ->ignore($this->ignoredId(), 'id_log'),
            ],
            'volume' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'satuan' => ['required', 'string', 'max:255'],
            'id_kategori' => ['required', 'uuid', 'exists:kategori_kegiatan,id_kategori'],
            'nama_aktivitas' => ['required', 'string', 'max:255'],
            'tautan' => ['nullable', 'url:http,https', 'max:255'],
        ];
    }

    // Id untuk ignore() hanya bila UUID valid; array/non-UUID tidak di-ignore (cegah TypeError 500)
    private function ignoredId(): ?string
    {
        $id = $this->input('id_log');

        return $this->isUpdate() && Str::isUuid($id) ? $id : null;
    }

    // Tolak log baru bila hari ini berstatus izin/sakit/cuti/kuliah/libur
    public function after(): array
    {
        return [function ($validator) {
            if ($this->isUpdate()) {
                return;
            }
            $blocked = Kehadiran::ownedBy($this->user())
                ->whereDate('tanggal', today())
                ->whereIn('status_kehadiran', AttendanceService::BLOCKING_STATUSES)
                ->exists();
            if ($blocked) {
                $validator->errors()->add('tanggal', 'Tidak bisa menambah log harian karena status kehadiran hari ini bukan hadir.');
            }
        }];
    }

    public function attributes(): array
    {
        return [
            'volume' => 'Volume/Kuantitas Output',
            'id_kategori' => 'Aktivitas',
            'nama_aktivitas' => 'Nama Aktivitas',
        ];
    }

    public function messages(): array
    {
        return [
            'deskripsi.required' => 'Deskripsi harus di isi.',
            'deskripsi.unique' => 'Deskripsi sudah digunakan!',
            'tanggal.required' => 'Tanggal harus di isi.',
            'tanggal.before_or_equal' => 'Tanggal tidak boleh melebihi hari ini.',
            'volume.required' => 'Volume/Kuantitas Output harus di isi.',
            'volume.numeric' => 'Volume/Kuantitas Output harus berupa angka.',
            'satuan.required' => 'Satuan harus di isi.',
            'id_kategori.required' => 'Aktivitas harus dipilih.',
            'nama_aktivitas.required' => 'Nama Aktivitas harus di isi.',
            'tautan.url' => 'Tautan harus berupa URL http/https yang valid.',
        ];
    }
}
