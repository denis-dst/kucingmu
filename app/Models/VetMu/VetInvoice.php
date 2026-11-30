<?php

namespace App\Models\VetMu;

use App\Models\MedicalRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class VetInvoice extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_UNPAID = 'unpaid';
    public const STATUS_PAID = 'paid';
    public const STATUS_CANCELLED = 'cancelled';

    public const PAYMENT_METHODS = [
        'cash' => 'Tunai (Cash)',
        'transfer' => 'Transfer Bank',
        'qris' => 'QRIS',
        'debit' => 'Kartu Debit / Kredit',
        'other' => 'Lainnya',
    ];

    protected $fillable = [
        'clinic_id',
        'invoice_number',
        'medical_record_id',
        'vet_client_id',
        'vet_patient_id',
        'subtotal_services',
        'subtotal_medicines',
        'compounding_fee',
        'other_fee',
        'discount_amount',
        'total_amount',
        'paid_amount',
        'payment_method',
        'status',
        'issued_at',
        'paid_at',
        'processed_by',
        'notes',
    ];

    protected $casts = [
        'subtotal_services' => 'decimal:2',
        'subtotal_medicines' => 'decimal:2',
        'compounding_fee' => 'decimal:2',
        'other_fee' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'issued_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function clinic()
    {
        return $this->belongsTo(VetClinic::class, 'clinic_id');
    }

    public function medicalRecord()
    {
        return $this->belongsTo(MedicalRecord::class, 'medical_record_id');
    }

    public function client()
    {
        return $this->belongsTo(VetClient::class, 'vet_client_id');
    }

    public function patient()
    {
        return $this->belongsTo(VetPatient::class, 'vet_patient_id');
    }

    public function processor()
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function items()
    {
        return $this->hasMany(VetInvoiceItem::class, 'vet_invoice_id');
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => 'Draf Tagihan',
            self::STATUS_UNPAID => 'Menunggu Pembayaran',
            self::STATUS_PAID => 'Lunas',
            self::STATUS_CANCELLED => 'Dibatalkan',
            default => ucfirst($this->status),
        };
    }

    public function getPaymentMethodLabelAttribute(): string
    {
        return self::PAYMENT_METHODS[$this->payment_method] ?? '-';
    }

    public function recalculateTotals(): void
    {
        $items = $this->items()->get();

        $services = (float) $items->where('item_type', 'service')->sum('subtotal');
        $medicines = (float) $items->where('item_type', 'medicine')->sum('subtotal');
        $compounding = (float) $items->where('item_type', 'compounding')->sum('subtotal');
        $other = (float) $items->where('item_type', 'other')->sum('subtotal');
        $discount = max(0, (float) $this->discount_amount);

        $total = max(0, ($services + $medicines + $compounding + $other) - $discount);

        $this->update([
            'subtotal_services' => $services,
            'subtotal_medicines' => $medicines,
            'compounding_fee' => $compounding,
            'other_fee' => $other,
            'total_amount' => $total,
        ]);
    }

    public static function generateInvoiceNumber(int $clinicId): string
    {
        $prefix = 'INV-VM-' . str_pad((string) $clinicId, 2, '0', STR_PAD_LEFT) . '-' . date('Ym') . '-';
        $count = static::where('clinic_id', $clinicId)->where('invoice_number', 'like', $prefix . '%')->count();
        $seq = $count + 1;
        $candidate = $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

        while (static::where('invoice_number', $candidate)->exists()) {
            $seq++;
            $candidate = $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }
}
