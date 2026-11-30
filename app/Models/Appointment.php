<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Appointment extends Model
{
    use HasFactory;

    protected $fillable = [
        'clinic_id',
        'cat_id',
        'vet_patient_id',
        'date',
        'time_slot',
        'status',
        'notes',
    ];

    protected $casts = [
        'date' => 'date',
    ];

    public function clinic()
    {
        return $this->belongsTo(\App\Models\VetMu\VetClinic::class, 'clinic_id');
    }

    public function vetPatient()
    {
        return $this->belongsTo(\App\Models\VetMu\VetPatient::class, 'vet_patient_id');
    }

    public function scopeInternal($query)
    {
        return $query->whereNull('clinic_id');
    }

    public function cat()
    {
        return $this->belongsTo(Cat::class);
    }

    public function medicalRecord()
    {
        return $this->hasOne(MedicalRecord::class);
    }

    public function medicalRecords()
    {
        return $this->hasMany(MedicalRecord::class);
    }

    public function trashedMedicalRecords()
    {
        return $this->hasMany(MedicalRecord::class)->onlyTrashed();
    }
}
