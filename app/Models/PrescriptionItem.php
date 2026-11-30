<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class PrescriptionItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'prescription_id',
        'medicine_id',
        'vet_medicine_id',
        'medicine_name_snapshot',
        'is_racikan',
        'racikan_name',
        'composition',
        'active_ingredient',
        'dosage_form',
        'concentration_value',
        'concentration_unit',
        'dose_value',
        'dose_unit',
        'dose_basis',
        'administration_route',
        'frequency_value',
        'frequency_unit',
        'duration_value',
        'duration_unit',
        'quantity_value',
        'quantity_unit',
        'unit_price_snapshot',
        'usage_instructions',
        'warnings',
        'is_dispensed',
        'dispensed_at',
    ];

    protected $casts = [
        'is_racikan' => 'boolean',
        'is_dispensed' => 'boolean',
        'dispensed_at' => 'datetime',
        'concentration_value' => 'decimal:2',
        'dose_value' => 'decimal:2',
        'quantity_value' => 'integer',
        'unit_price_snapshot' => 'decimal:2',
    ];

    public function prescription()
    {
        return $this->belongsTo(Prescription::class);
    }

    public function medicine()
    {
        return $this->belongsTo(Medicine::class);
    }

    public function vetMedicine()
    {
        return $this->belongsTo(\App\Models\VetMu\VetMedicine::class, 'vet_medicine_id');
    }
}
