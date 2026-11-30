<?php

namespace App\Models\VetMu;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class VetClinicUser extends Model
{
    public const ROLE_OWNER = 'owner';
    public const ROLE_DOKTER = 'dokter';
    public const ROLE_FARMASI = 'farmasi';

    protected $fillable = [
        'clinic_id',
        'user_id',
        'clinic_role',
        'can_act_as_doctor',
        'can_act_as_pharmacist',
        'license_number',
        'specialization',
        'is_active',
        'joined_at',
    ];

    protected $casts = [
        'can_act_as_doctor' => 'boolean',
        'can_act_as_pharmacist' => 'boolean',
        'is_active' => 'boolean',
        'joined_at' => 'datetime',
    ];

    public function clinic()
    {
        return $this->belongsTo(VetClinic::class, 'clinic_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function isOwner(): bool
    {
        return $this->clinic_role === self::ROLE_OWNER;
    }

    public function canAccessSoap(): bool
    {
        return $this->is_active && (
            $this->clinic_role === self::ROLE_DOKTER
            || $this->can_act_as_doctor
            || $this->clinic_role === self::ROLE_OWNER
        );
    }

    public function canEditSoap(): bool
    {
        return $this->is_active && (
            $this->clinic_role === self::ROLE_DOKTER
            || ($this->clinic_role === self::ROLE_OWNER && $this->can_act_as_doctor)
        );
    }

    public function canAccessPharmacy(): bool
    {
        return $this->is_active && (
            $this->clinic_role === self::ROLE_FARMASI
            || $this->can_act_as_pharmacist
            || $this->clinic_role === self::ROLE_OWNER
        );
    }

    public function canDispensePharmacy(): bool
    {
        return $this->is_active && (
            $this->clinic_role === self::ROLE_FARMASI
            || ($this->clinic_role === self::ROLE_OWNER && $this->can_act_as_pharmacist)
        );
    }

    public function canManageBilling(): bool
    {
        return $this->is_active && $this->clinic_role === self::ROLE_OWNER;
    }

    public function getRoleLabelAttribute(): string
    {
        return match ($this->clinic_role) {
            self::ROLE_OWNER => 'Owner Klinik',
            self::ROLE_DOKTER => 'Dokter Hewan',
            self::ROLE_FARMASI => 'Farmasi & Apotek',
            default => ucfirst($this->clinic_role),
        };
    }
}
