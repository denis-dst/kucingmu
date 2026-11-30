<?php

namespace App\Models\VetMu;

use Illuminate\Database\Eloquent\Model;

class VetService extends Model
{
    public const CATEGORIES = [
        'konsultasi' => 'Konsultasi & Pemeriksaan',
        'tindakan' => 'Tindakan Medis & Bedah',
        'vaksinasi' => 'Vaksinasi & Imunisasi',
        'lab' => 'Laboratorium & Penunjang',
        'rawat_inap' => 'Rawat Inap & Observasi',
        'grooming_medis' => 'Grooming Medis',
        'lainnya' => 'Biaya Lainnya',
    ];

    protected $fillable = [
        'clinic_id',
        'code',
        'name',
        'category',
        'price',
        'unit',
        'description',
        'is_active',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function clinic()
    {
        return $this->belongsTo(VetClinic::class, 'clinic_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst($this->category ?: 'Layanan');
    }
}
