<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;

class MedicalRecord extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'clinic_id',
        'record_number',
        'appointment_id',
        'cat_id',
        'vet_client_id',
        'vet_patient_id',
        'member_id',
        'vet_id',
        'service_type',
        'clinic_name',
        'status',
        'last_active_step',
        'chief_complaint',
        'weight',
        'temperature',
        'general_condition',
        'deworming_given',
        'anti_flea_given',
        'supplement_given',
        'treatment_notes',
        'recommendation',
        'internal_notes',
        'started_at',
        'completed_at',
        'created_by',
        'deleted_by',
    ];

    protected static function booted()
    {
        static::deleting(function ($record) {
            if (Auth::check() && empty($record->deleted_by)) {
                $record->deleted_by = Auth::id();
                $record->saveQuietly();
            }
        });
    }

    protected $casts = [
        'deworming_given' => 'boolean',
        'anti_flea_given' => 'boolean',
        'supplement_given' => 'boolean',
        'weight' => 'decimal:2',
        'temperature' => 'decimal:1',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    // Status Constants
    public const STATUS_DRAFT = 'draft';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_AWAITING_TESTS = 'awaiting_tests';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    // Service Types
    public const SERVICE_CLINIC = 'clinic';
    public const SERVICE_ONLINE = 'online';

    /* -------------------------------------------------------------------------
     * Relationships
     * ------------------------------------------------------------------------- */

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function clinic(): BelongsTo
    {
        return $this->belongsTo(\App\Models\VetMu\VetClinic::class, 'clinic_id');
    }

    public function vetClient(): BelongsTo
    {
        return $this->belongsTo(\App\Models\VetMu\VetClient::class, 'vet_client_id');
    }

    public function vetPatient(): BelongsTo
    {
        return $this->belongsTo(\App\Models\VetMu\VetPatient::class, 'vet_patient_id');
    }

    public function vetInvoice(): HasOne
    {
        return $this->hasOne(\App\Models\VetMu\VetInvoice::class, 'medical_record_id');
    }

    public function cat(): BelongsTo
    {
        return $this->belongsTo(Cat::class);
    }

    public function vet(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vet_id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vet_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function subjective(): HasOne
    {
        return $this->hasOne(MedicalRecordSubjective::class);
    }

    public function objectives(): HasMany
    {
        return $this->hasMany(MedicalRecordObjective::class);
    }

    public function diagnoses(): HasMany
    {
        return $this->hasMany(MedicalRecordDiagnosis::class);
    }

    public function primaryDiagnosis(): HasOne
    {
        return $this->hasOne(MedicalRecordDiagnosis::class)->where('is_primary', true);
    }

    public function plans(): HasMany
    {
        return $this->hasMany(MedicalRecordPlan::class);
    }

    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class);
    }

    public function advices(): HasMany
    {
        return $this->hasMany(MedicalRecordAdvice::class);
    }

    public function followups(): HasMany
    {
        return $this->hasMany(MedicalRecordFollowup::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(MedicalRecordAuditLog::class)->orderBy('occurred_at', 'desc');
    }

    /* -------------------------------------------------------------------------
     * Helper Methods & Attributes
     * ------------------------------------------------------------------------- */

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isDraft(): bool
    {
        return in_array($this->status, [self::STATUS_DRAFT, self::STATUS_IN_PROGRESS]);
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function canBeEditedBy(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        if ($this->isVetMu()) {
            if ($this->isCompleted() || $this->isCancelled()) {
                return false;
            }

            $membership = $user->vetClinicMemberships()
                ->where('clinic_id', $this->clinic_id)
                ->where('is_active', true)
                ->first();

            return $membership ? $membership->canEditSoap() : false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if ($this->isCompleted() || $this->isCancelled()) {
            return false;
        }

        // Pengisian SOAP dapat dilanjutkan lintas dokter hewan dan verifikator di lapangan
        if ($user->hasRole('dokter', 'verifikator')) {
            return true;
        }

        return (int) $this->vet_id === (int) $user->id || (int) $this->created_by === (int) $user->id;
    }

    public function scopeInternal($query)
    {
        return $query->whereNull('clinic_id');
    }

    public function scopeForClinic($query, int $clinicId)
    {
        return $query->where('clinic_id', $clinicId);
    }

    public function isVetMu(): bool
    {
        return !empty($this->clinic_id);
    }

    public function getPatientNameAttribute(): string
    {
        return $this->vetPatient?->name ?? $this->cat?->name ?? 'Pasien';
    }

    public function getPatientSpeciesLabelAttribute(): string
    {
        if ($this->vetPatient) {
            return $this->vetPatient->species_label;
        }

        return 'Kucing';
    }

    public function getPatientBreedAttribute(): string
    {
        return $this->vetPatient?->breed ?: ($this->cat?->breed ?: '-');
    }

    public function getPatientGenderLabelAttribute(): string
    {
        if ($this->vetPatient) {
            return $this->vetPatient->gender_label;
        }

        if ($this->cat) {
            return $this->cat->gender === 'male' ? 'Jantan' : 'Betina';
        }

        return '-';
    }

    public function getPatientCodeAttribute(): ?string
    {
        return $this->vetPatient?->patient_code ?? $this->cat?->unique_code;
    }

    public function getPatientPhotoUrlAttribute(): ?string
    {
        return $this->vetPatient?->photo_url ?? $this->cat?->primary_photo_url;
    }

    public function getOwnerNameAttribute(): string
    {
        return $this->vetClient?->name ?? $this->cat?->owner?->name ?? $this->member?->name ?? '-';
    }

    public function getOwnerPhoneAttribute(): string
    {
        return $this->vetClient?->phone ?? $this->cat?->owner?->phone ?? $this->member?->phone ?? '-';
    }

    public function canBeDeletedBy(?User $user): bool
    {
        if (!$user) return false;
        if ($this->isVetMu()) {
            $membership = $user->vetClinicMemberships()
                ->where('clinic_id', $this->clinic_id)
                ->where('is_active', true)
                ->first();

            if (!$membership) {
                return false;
            }

            return $membership->isOwner() || (int) $this->vet_id === (int) $user->id || (int) $this->created_by === (int) $user->id;
        }
        if ($user->isAdmin()) return true;
        return (int) $this->vet_id === (int) $user->id || (int) $this->created_by === (int) $user->id;
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => 'Draft Pemeriksaan',
            self::STATUS_IN_PROGRESS => 'Sedang Diperiksa',
            self::STATUS_AWAITING_TESTS => 'Menunggu Hasil Lab/Tes',
            self::STATUS_COMPLETED => 'Selesai & Difinalisasi',
            self::STATUS_CANCELLED => 'Dibatalkan',
            default => ucfirst(str_replace('_', ' ', $this->status ?? 'Draft')),
        };
    }

    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => 'bg-slate-100 text-slate-700 border-slate-200',
            self::STATUS_IN_PROGRESS => 'bg-amber-100 text-amber-800 border-amber-200',
            self::STATUS_AWAITING_TESTS => 'bg-blue-100 text-blue-800 border-blue-200',
            self::STATUS_COMPLETED => 'bg-emerald-100 text-emerald-800 border-emerald-200',
            self::STATUS_CANCELLED => 'bg-rose-100 text-rose-800 border-rose-200',
            default => 'bg-slate-100 text-slate-800 border-slate-200',
        };
    }

    public function getServiceTypeLabelAttribute(): string
    {
        return $this->service_type === self::SERVICE_ONLINE
            ? 'Telekonsultasi Online'
            : 'Pemeriksaan Klinik';
    }

    public static function generateRecordNumber(): string
    {
        $prefix = 'MR-' . date('Ym') . '-';
        $records = self::withTrashed()
            ->where('record_number', 'like', $prefix . '%')
            ->pluck('record_number');

        $maxSeq = 0;
        foreach ($records as $number) {
            if (preg_match('/MR-\d{6}-(\d+)/', $number, $matches)) {
                $val = intval($matches[1]);
                if ($val > $maxSeq) {
                    $maxSeq = $val;
                }
            }
        }

        $nextSeq = $maxSeq + 1;
        $candidate = $prefix . str_pad($nextSeq, 4, '0', STR_PAD_LEFT);

        while (self::withTrashed()->where('record_number', $candidate)->exists()) {
            $nextSeq++;
            $candidate = $prefix . str_pad($nextSeq, 4, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }

    /**
     * Determine the step where the doctor left off or last filled data.
     */
    public function determineLastFilledStep(): int
    {
        if (!empty($this->last_active_step) && $this->last_active_step >= 1 && $this->last_active_step <= 5) {
            return (int) $this->last_active_step;
        }

        // Infer from actual saved data in database
        if ($this->isCompleted() || $this->advices()->exists() || $this->followups()->exists()) {
            return 5;
        }

        $hasPrescriptionItems = $this->prescriptions()->whereHas('items')->exists();
        $hasManualRx = $this->prescriptions()->where('prescription_type', Prescription::TYPE_MANUAL)->exists();
        $hasCompoundedRx = $this->prescriptions()->where('prescription_type', Prescription::TYPE_COMPOUNDED)->exists();
        if ($this->plans()->exists() || !empty($this->treatment_notes) || $hasPrescriptionItems || $hasManualRx || $hasCompoundedRx) {
            return 4;
        }

        if ($this->diagnoses()->exists() || $this->primaryDiagnosis()->exists()) {
            return 3;
        }

        if ($this->objectives()->exists() || (float)$this->weight > 0 || (float)$this->temperature > 0) {
            return 2;
        }

        return 1;
    }

    /**
     * Safely persist the last active or filled step for this medical record.
     */
    public function updateLastActiveStep(int $step): void
    {
        if ($step < 1 || $step > 5) {
            return;
        }

        try {
            if (\Illuminate\Support\Facades\Schema::hasColumn('medical_records', 'last_active_step')) {
                $this->update(['last_active_step' => $step]);
            }
        } catch (\Throwable $e) {
            // Gracefully ignore if column does not exist yet on remote host
        }
    }
}
