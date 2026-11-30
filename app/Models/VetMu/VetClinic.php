<?php

namespace App\Models\VetMu;

use App\Models\Appointment;
use App\Models\MedicalRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class VetClinic extends Model
{
    use SoftDeletes;

    public const STATUS_TRIAL = 'trial';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_SUSPENDED = 'suspended';

    public const TYPE_CLINIC = 'clinic';
    public const TYPE_INDEPENDENT_VET = 'independent_vet';

    protected $fillable = [
        'owner_id',
        'plan_id',
        'clinic_code',
        'name',
        'slug',
        'clinic_type',
        'phone',
        'email',
        'address',
        'city',
        'sip_number',
        'logo_path',
        'letterhead_notes',
        'subscription_status',
        'trial_starts_at',
        'trial_ends_at',
        'subscription_starts_at',
        'subscription_ends_at',
        'is_active',
    ];

    protected $casts = [
        'trial_starts_at' => 'datetime',
        'trial_ends_at' => 'datetime',
        'subscription_starts_at' => 'datetime',
        'subscription_ends_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function plan()
    {
        return $this->belongsTo(VetSubscriptionPlan::class, 'plan_id');
    }

    public function clinicUsers()
    {
        return $this->hasMany(VetClinicUser::class, 'clinic_id');
    }

    public function clients()
    {
        return $this->hasMany(VetClient::class, 'clinic_id');
    }

    public function patients()
    {
        return $this->hasMany(VetPatient::class, 'clinic_id');
    }

    public function services()
    {
        return $this->hasMany(VetService::class, 'clinic_id');
    }

    public function medicines()
    {
        return $this->hasMany(VetMedicine::class, 'clinic_id');
    }

    public function appointments()
    {
        return $this->hasMany(Appointment::class, 'clinic_id');
    }

    public function medicalRecords()
    {
        return $this->hasMany(MedicalRecord::class, 'clinic_id');
    }

    public function invoices()
    {
        return $this->hasMany(VetInvoice::class, 'clinic_id');
    }

    public function payments()
    {
        return $this->hasMany(VetSubscriptionPayment::class, 'clinic_id');
    }

    public function activeExpirationDate(): ?Carbon
    {
        if ($this->subscription_status === self::STATUS_ACTIVE && $this->subscription_ends_at) {
            return $this->subscription_ends_at;
        }

        if ($this->subscription_status === self::STATUS_TRIAL && $this->trial_ends_at) {
            return $this->trial_ends_at;
        }

        return $this->subscription_ends_at ?: $this->trial_ends_at;
    }

    public function hasActiveSubscription(): bool
    {
        if (!$this->is_active || $this->subscription_status === self::STATUS_SUSPENDED) {
            return false;
        }

        $expiresAt = $this->activeExpirationDate();
        if (!$expiresAt) {
            return false;
        }

        return $expiresAt->isFuture();
    }

    public function isReadOnly(): bool
    {
        return !$this->hasActiveSubscription();
    }

    public function isTrial(): bool
    {
        return $this->subscription_status === self::STATUS_TRIAL && $this->hasActiveSubscription();
    }

    public function isPremium(): bool
    {
        return $this->subscription_status === self::STATUS_ACTIVE
            && $this->hasActiveSubscription()
            && !($this->plan?->is_trial ?? false);
    }

    public function daysRemaining(): int
    {
        $expiresAt = $this->activeExpirationDate();
        if (!$expiresAt || $expiresAt->isPast()) {
            return 0;
        }

        return max(1, (int) now()->diffInDays($expiresAt, false) + 1);
    }

    public function hasFeature(string $featureKey): bool
    {
        if (!$this->hasActiveSubscription()) {
            return false;
        }

        return $this->plan ? $this->plan->hasFeature($featureKey) : false;
    }

    public function activeDoctorCount(): int
    {
        return $this->clinicUsers()
            ->where('is_active', true)
            ->where(function ($q) {
                $q->where('clinic_role', VetClinicUser::ROLE_DOKTER)
                    ->orWhere('can_act_as_doctor', true);
            })
            ->count();
    }

    public function activePharmacistCount(): int
    {
        return $this->clinicUsers()
            ->where('is_active', true)
            ->where(function ($q) {
                $q->where('clinic_role', VetClinicUser::ROLE_FARMASI)
                    ->orWhere('can_act_as_pharmacist', true);
            })
            ->count();
    }

    public function doctorQuotaRemaining(): ?int
    {
        $max = $this->plan?->max_doctors;
        if ($max === null) {
            return null;
        }

        return max(0, $max - $this->activeDoctorCount());
    }

    public function pharmacistQuotaRemaining(): ?int
    {
        $max = $this->plan?->max_pharmacists;
        if ($max === null) {
            return null;
        }

        return max(0, $max - $this->activePharmacistCount());
    }

    public function monthlyMedicalRecordCount(): int
    {
        return $this->medicalRecords()
            ->whereYear('created_at', now()->year)
            ->whereMonth('created_at', now()->month)
            ->count();
    }

    public function monthlyRecordQuotaRemaining(): ?int
    {
        $max = $this->plan?->max_records_per_month;
        if ($max === null) {
            return null;
        }

        return max(0, $max - $this->monthlyMedicalRecordCount());
    }

    public function getLogoUrlAttribute(): ?string
    {
        if (empty($this->logo_path)) {
            return null;
        }

        if (Str::startsWith($this->logo_path, ['http://', 'https://'])) {
            return $this->logo_path;
        }

        return asset('storage/' . ltrim($this->logo_path, '/'));
    }

    /**
     * Resolve uploaded clinic logo as a base64 data URI for reliable offline DomPDF rendering.
     */
    public function getLogoDataUriAttribute(): ?string
    {
        if (empty($this->logo_path) || !Storage::disk('public')->exists($this->logo_path)) {
            return null;
        }

        $bytes = Storage::disk('public')->get($this->logo_path);
        if ($bytes === '' || $bytes === null) {
            return null;
        }

        $info = @getimagesizefromstring($bytes);
        $mime = $info['mime'] ?? match (strtolower(pathinfo($this->logo_path, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            default => 'image/png',
        };

        // Convert WebP to PNG when GD is available because DomPDF lacks native WebP support
        if ($mime === 'image/webp' && function_exists('imagecreatefromstring') && function_exists('imagepng')) {
            $img = @imagecreatefromstring($bytes);
            if ($img !== false) {
                ob_start();
                imagepng($img);
                $png = ob_get_clean();
                imagedestroy($img);
                if (is_string($png) && $png !== '') {
                    $bytes = $png;
                    $mime = 'image/png';
                }
            }
        }

        return 'data:' . $mime . ';base64,' . base64_encode($bytes);
    }

    public function getClinicTypeLabelAttribute(): string
    {
        return $this->clinic_type === self::TYPE_INDEPENDENT_VET
            ? 'Praktik Mandiri Veteriner'
            : 'Klinik Hewan';
    }

    public function getStatusLabelAttribute(): string
    {
        if ($this->subscription_status === self::STATUS_SUSPENDED || !$this->is_active) {
            return 'Dinonaktifkan';
        }

        if ($this->isReadOnly()) {
            return 'Masa Aktif Habis (Read-Only)';
        }

        return match ($this->subscription_status) {
            self::STATUS_TRIAL => 'Free Trial',
            self::STATUS_ACTIVE => 'Premium Aktif',
            default => 'Tidak Aktif',
        };
    }

    public static function generateClinicCode(): string
    {
        $prefix = 'VM-' . date('Ym') . '-';
        $count = static::withTrashed()->where('clinic_code', 'like', $prefix . '%')->count();
        $seq = $count + 1;
        $candidate = $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

        while (static::withTrashed()->where('clinic_code', $candidate)->exists()) {
            $seq++;
            $candidate = $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }

    public static function generateUniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'klinik-vetmu';
        $slug = $base;
        $counter = 2;

        while (static::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base . '-' . $counter;
            $counter++;
        }

        return $slug;
    }
}
