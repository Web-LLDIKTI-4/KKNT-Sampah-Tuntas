<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon; 
class Dplmentoring extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'dpl_mentoring';
    protected $primaryKey = 'id_mentoring'; 
    protected $guarded = [];
    
    public function mahasiswa()
    {
        return $this->hasOne(Mahasiswa::class,'email','email_mahasiswa');
    }
    public function dpl()
    {
        return $this->hasOne(Dpl::class, 'email', 'email_dpl');
    }
    public function tugasakhir()
    {
        return $this->hasOne(Tugasakhir::class,'email','email_mahasiswa');
    }

    // Bimbingan yang boleh dilihat: admin semua, PT sesuai mahasiswanya
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return match ($user->role) {
            'admin' => $query,
            'pt' => $query->whereIn('email_mahasiswa', Mahasiswa::visibleTo($user)->whereNotNull('email')->select('email')),
            default => $query->whereRaw('1 = 0'),
        };
    }

    public function scopeOfDpl(Builder $query, User $dpl): Builder
    {
        return $query->where('email_dpl', $dpl->email);
    }

    // Apakah mahasiswa ini bimbingan DPL tersebut
    public static function isMentor(User $dpl, ?string $emailMahasiswa): bool
    {
        return $emailMahasiswa !== null
            && static::ofDpl($dpl)->where('email_mahasiswa', $emailMahasiswa)->exists();
    }

    public function capaianKegiatan()
    {
        return $this->hasMany(
            CapaianKegiatan::class,
            'email', 
            'email_mahasiswa'
        );
    }
}