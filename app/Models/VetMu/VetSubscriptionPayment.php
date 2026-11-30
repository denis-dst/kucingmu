<?php

namespace App\Models\VetMu;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class VetSubscriptionPayment extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_WAITING_VERIFICATION = 'waiting_verification';
    public const STATUS_PAID = 'paid';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_EXPIRED = 'expired';

    public const CHANNEL_MANUAL = 'manual';
    public const CHANNEL_XENDIT = 'xendit';

    protected $fillable = [
        'clinic_id',
        'plan_id',
        'requested_by',
        'invoice_number',
        'amount',
        'payment_channel',
        'payment_method_label',
        'proof_path',
        'sender_name',
        'sender_bank',
        'gateway_reference',
        'gateway_checkout_url',
        'gateway_payload',
        'status',
        'paid_at',
        'verified_by',
        'verified_at',
        'admin_notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'gateway_payload' => 'array',
        'paid_at' => 'datetime',
        'verified_at' => 'datetime',
    ];

    public function clinic()
    {
        return $this->belongsTo(VetClinic::class, 'clinic_id');
    }

    public function plan()
    {
        return $this->belongsTo(VetSubscriptionPlan::class, 'plan_id');
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function getProofUrlAttribute(): ?string
    {
        return $this->proof_path ? asset('storage/' . ltrim($this->proof_path, '/')) : null;
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Menunggu Pembayaran',
            self::STATUS_WAITING_VERIFICATION => 'Menunggu Verifikasi Admin',
            self::STATUS_PAID => 'Lunas & Aktif',
            self::STATUS_REJECTED => 'Ditolak',
            self::STATUS_EXPIRED => 'Kedaluwarsa',
            default => ucfirst($this->status),
        };
    }

    public static function generateInvoiceNumber(): string
    {
        $prefix = 'SUB-VM-' . date('Ym') . '-';
        $count = static::where('invoice_number', 'like', $prefix . '%')->count();
        $seq = $count + 1;
        $candidate = $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

        while (static::where('invoice_number', $candidate)->exists()) {
            $seq++;
            $candidate = $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }
}
