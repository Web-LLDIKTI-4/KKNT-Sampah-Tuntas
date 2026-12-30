<?php
namespace App\Models;
use App\Http\Requests\Dpl\PenilaianLogbulananRequest;
use App\Models\Concerns\OwnedByEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon; 
class Logbulanan extends Model
{
    use HasFactory, HasUuids, OwnedByEmail;

    protected $table = 'logkegiatan_bulanan';
    protected $primaryKey = 'id_logbulanan'; 
    protected $guarded = [];
    
    protected $with = ['mahasiswa','dplmentoring'];

    // Subquery rata-rata nilai per email; hanya nilai valid, null bila belum dinilai
    public static function avgNilai(string $emailColumn): Builder
    {
        return static::selectRaw('round(avg(nilai), 2)')
            ->whereColumn('logkegiatan_bulanan.email', $emailColumn)
            ->whereIn('nilai', PenilaianLogbulananRequest::PILIHAN_NILAI);
    }

    public function mahasiswa()
    {
        return $this->hasOne(Mahasiswa::class,'email','email');
    }
    public function dplmentoring()
    {
        return $this->hasOne(Dplmentoring::class,'email_mahasiswa','email');
    }
}