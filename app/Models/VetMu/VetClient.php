<?php

namespace App\Models\VetMu;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class VetClient extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'clinic_id',
        'client_code',
        'name',
        'phone',
        'email',
        'address',
        'notes',
        'linked_user_id',
    ];

    public function clinic()
    {
        return $this->belongsTo(VetClinic::class, 'clinic_id');
    }

    public function linkedUser()
    {
        return $this->belongsTo(User::class, 'linked_user_id');
    }

    public function patients()
    {
        return $this->hasMany(VetPatient::class, 'vet_client_id');
    }

    public static function generateClientCode(int $clinicId): string
    {
        $prefix = 'CL-' . str_pad((string) $clinicId, 3, '0', STR_PAD_LEFT) . '-';
        $count = static::withTrashed()->where('clinic_id', $clinicId)->count();
        $seq = $count + 1;
        $candidate = $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

        while (static::withTrashed()->where('clinic_id', $clinicId)->where('client_code', $candidate)->exists()) {
            $seq++;
            $candidate = $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }
}
