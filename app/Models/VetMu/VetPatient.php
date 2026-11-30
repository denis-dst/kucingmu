<?php

namespace App\Models\VetMu;

use App\Models\Cat;
use App\Models\MedicalRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class VetPatient extends Model
{
    use SoftDeletes;

    public const SPECIES_OPTIONS = [
        'cat' => 'Kucing',
        'dog' => 'Anjing',
        'rabbit' => 'Kelinci',
        'bird' => 'Burung / Unggas',
        'reptile' => 'Reptil',
        'other' => 'Hewan Lainnya',
    ];

    protected $fillable = [
        'clinic_id',
        'vet_client_id',
        'patient_code',
        'name',
        'species',
        'breed',
        'gender',
        'date_of_birth',
        'age_label',
        'color',
        'photo_path',
        'allergies',
        'vaccine_history',
        'notes',
        'status',
        'linked_cat_id',
    ];

    protected $casts = [
        'date_of_birth' => 'date',
    ];

    public function clinic()
    {
        return $this->belongsTo(VetClinic::class, 'clinic_id');
    }

    public function client()
    {
        return $this->belongsTo(VetClient::class, 'vet_client_id');
    }

    public function linkedCat()
    {
        return $this->belongsTo(Cat::class, 'linked_cat_id');
    }

    public function medicalRecords()
    {
        return $this->hasMany(MedicalRecord::class, 'vet_patient_id');
    }

    public function getSpeciesLabelAttribute(): string
    {
        return self::SPECIES_OPTIONS[$this->species] ?? ucfirst($this->species ?: 'Hewan');
    }

    public function getGenderLabelAttribute(): string
    {
        return match ($this->gender) {
            'male' => 'Jantan',
            'female' => 'Betina',
            default => 'Tidak Diketahui',
        };
    }

    public function getPhotoUrlAttribute(): ?string
    {
        if (!empty($this->photo_path)) {
            if (Str::startsWith($this->photo_path, ['http://', 'https://'])) {
                return $this->photo_path;
            }

            return asset('storage/' . ltrim($this->photo_path, '/'));
        }

        if ($this->linked_cat_id && $this->relationLoaded('linkedCat')) {
            return $this->linkedCat?->primary_photo_url;
        }

        return null;
    }

    public function getAgeTextAttribute(): string
    {
        if (!empty($this->age_label)) {
            return $this->age_label;
        }

        if ($this->date_of_birth) {
            $months = (int) $this->date_of_birth->diffInMonths(now());
            if ($months < 12) {
                return max(1, $months) . ' bulan';
            }

            $years = intdiv($months, 12);
            $remMonths = $months % 12;

            return $remMonths > 0 ? "{$years} thn {$remMonths} bln" : "{$years} tahun";
        }

        return '-';
    }

    public static function generatePatientCode(int $clinicId): string
    {
        $prefix = 'PS-' . str_pad((string) $clinicId, 3, '0', STR_PAD_LEFT) . '-';
        $count = static::withTrashed()->where('clinic_id', $clinicId)->count();
        $seq = $count + 1;
        $candidate = $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

        while (static::withTrashed()->where('clinic_id', $clinicId)->where('patient_code', $candidate)->exists()) {
            $seq++;
            $candidate = $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }
}
