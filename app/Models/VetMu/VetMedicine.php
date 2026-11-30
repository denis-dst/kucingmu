<?php

namespace App\Models\VetMu;

use App\Models\Medicine;
use Illuminate\Database\Eloquent\Model;

class VetMedicine extends Model
{
    protected $fillable = [
        'clinic_id',
        'base_medicine_id',
        'name',
        'active_ingredient',
        'dosage_form',
        'concentration_value',
        'concentration_unit',
        'unit',
        'sell_price',
        'compounding_fee',
        'stock_qty',
        'min_stock',
        'track_stock',
        'is_active',
        'description',
    ];

    protected $casts = [
        'concentration_value' => 'decimal:2',
        'sell_price' => 'decimal:2',
        'compounding_fee' => 'decimal:2',
        'stock_qty' => 'decimal:2',
        'min_stock' => 'decimal:2',
        'track_stock' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function clinic()
    {
        return $this->belongsTo(VetClinic::class, 'clinic_id');
    }

    public function baseMedicine()
    {
        return $this->belongsTo(Medicine::class, 'base_medicine_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function isLowStock(): bool
    {
        return $this->track_stock && (float) $this->stock_qty <= (float) $this->min_stock;
    }
}
