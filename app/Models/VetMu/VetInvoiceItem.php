<?php

namespace App\Models\VetMu;

use App\Models\PrescriptionItem;
use Illuminate\Database\Eloquent\Model;

class VetInvoiceItem extends Model
{
    public const TYPE_SERVICE = 'service';
    public const TYPE_MEDICINE = 'medicine';
    public const TYPE_COMPOUNDING = 'compounding';
    public const TYPE_OTHER = 'other';

    public const SOURCE_SOAP = 'soap';
    public const SOURCE_MANUAL = 'manual';

    protected $fillable = [
        'vet_invoice_id',
        'item_type',
        'source',
        'vet_service_id',
        'vet_medicine_id',
        'prescription_item_id',
        'description',
        'qty',
        'unit_price',
        'subtotal',
        'notes',
    ];

    protected $casts = [
        'qty' => 'integer',
        'unit_price' => 'decimal:2',
        'subtotal' => 'decimal:2',
    ];

    public function invoice()
    {
        return $this->belongsTo(VetInvoice::class, 'vet_invoice_id');
    }

    public function service()
    {
        return $this->belongsTo(VetService::class, 'vet_service_id');
    }

    public function medicine()
    {
        return $this->belongsTo(VetMedicine::class, 'vet_medicine_id');
    }

    public function prescriptionItem()
    {
        return $this->belongsTo(PrescriptionItem::class, 'prescription_item_id');
    }

    public function getTypeLabelAttribute(): string
    {
        return match ($this->item_type) {
            self::TYPE_SERVICE => 'Layanan / Tindakan',
            self::TYPE_MEDICINE => 'Obat Resep',
            self::TYPE_COMPOUNDING => 'Jasa Racikan',
            default => 'Biaya Lain',
        };
    }
}
