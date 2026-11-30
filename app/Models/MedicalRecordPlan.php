<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class MedicalRecordPlan extends Model
{
    use HasFactory;

    protected $fillable = [
        'medical_record_id',
        'vet_service_id',
        'plan_type',
        'description',
        'fee_amount',
        'priority',
        'planned_at',
        'status',
        'notes',
    ];

    protected $casts = [
        'planned_at' => 'datetime',
        'fee_amount' => 'decimal:2',
    ];

    public function medicalRecord()
    {
        return $this->belongsTo(MedicalRecord::class);
    }

    public function vetService()
    {
        return $this->belongsTo(\App\Models\VetMu\VetService::class, 'vet_service_id');
    }
}
