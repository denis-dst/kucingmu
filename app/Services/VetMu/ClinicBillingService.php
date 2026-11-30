<?php

namespace App\Services\VetMu;

use App\Models\MedicalRecord;
use App\Models\Prescription;
use App\Models\VetMu\VetInvoice;
use App\Models\VetMu\VetInvoiceItem;
use App\Models\VetMu\VetMedicine;
use Illuminate\Support\Facades\DB;

class ClinicBillingService
{
    /**
     * Synchronize draft/unpaid invoice items from clinical procedures (Plans) and prescribed items.
     */
    public function syncFromMedicalRecord(MedicalRecord $record): ?VetInvoice
    {
        if (!$record->isVetMu()) {
            return null;
        }

        return DB::transaction(function () use ($record) {
            // Always reload fresh relations so newly added plans or prescription items are never missed
            $record->load(['plans.vetService', 'prescriptions.items.vetMedicine']);

            $invoice = VetInvoice::where('clinic_id', $record->clinic_id)
                ->where('medical_record_id', $record->id)
                ->first();

            if ($invoice && $invoice->isPaid()) {
                return $invoice;
            }

            if (!$invoice) {
                $invoice = VetInvoice::create([
                    'clinic_id' => $record->clinic_id,
                    'invoice_number' => VetInvoice::generateInvoiceNumber((int) $record->clinic_id),
                    'medical_record_id' => $record->id,
                    'vet_client_id' => $record->vet_client_id,
                    'vet_patient_id' => $record->vet_patient_id,
                    'status' => $record->isCompleted() ? VetInvoice::STATUS_UNPAID : VetInvoice::STATUS_DRAFT,
                    'issued_at' => $record->isCompleted() ? now() : null,
                ]);
            } elseif ($record->isCompleted() && $invoice->status === VetInvoice::STATUS_DRAFT) {
                $invoice->update([
                    'status' => VetInvoice::STATUS_UNPAID,
                    'issued_at' => $invoice->issued_at ?: now(),
                ]);
            }

            // Preserve items added manually at Kasir; only rebuild SOAP-synced rows
            $invoice->items()
                ->where(function ($q) {
                    $q->where('source', VetInvoiceItem::SOURCE_SOAP)
                        ->orWhereNotNull('prescription_item_id');
                })
                ->delete();

            foreach ($record->plans as $plan) {
                if (!$plan->vet_service_id && (float) ($plan->fee_amount ?? 0) <= 0) {
                    continue;
                }

                $unitPrice = (float) ($plan->fee_amount ?? $plan->vetService?->price ?? 0);
                VetInvoiceItem::create([
                    'vet_invoice_id' => $invoice->id,
                    'item_type' => VetInvoiceItem::TYPE_SERVICE,
                    'source' => VetInvoiceItem::SOURCE_SOAP,
                    'vet_service_id' => $plan->vet_service_id,
                    'description' => $plan->vetService?->name ?: $plan->description,
                    'qty' => 1,
                    'unit_price' => $unitPrice,
                    'subtotal' => $unitPrice,
                    'notes' => $plan->notes,
                ]);
            }

            $compoundingTotal = 0.0;
            foreach ($record->prescriptions->whereIn('status', ['draft', 'issued', 'dispensed']) as $rx) {
                foreach ($rx->items as $item) {
                    $qty = max(1, (int) round((float) ($item->quantity_value ?: 1)));
                    $vetMed = $item->vetMedicine ?: ($item->vet_medicine_id ? VetMedicine::find($item->vet_medicine_id) : null);
                    $unitPrice = $item->unit_price_snapshot !== null
                        ? (float) $item->unit_price_snapshot
                        : (float) ($vetMed?->sell_price ?? 0);

                    if ($item->is_racikan) {
                        $compoundingFee = (float) ($vetMed?->compounding_fee ?? 0);
                        $compoundingTotal += $compoundingFee;
                    }

                    VetInvoiceItem::create([
                        'vet_invoice_id' => $invoice->id,
                        'item_type' => VetInvoiceItem::TYPE_MEDICINE,
                        'source' => VetInvoiceItem::SOURCE_SOAP,
                        'vet_medicine_id' => $item->vet_medicine_id,
                        'prescription_item_id' => $item->id,
                        'description' => $item->is_racikan
                            ? ('Racikan: ' . ($item->racikan_name ?: $item->medicine_name_snapshot))
                            : $item->medicine_name_snapshot,
                        'qty' => $qty,
                        'unit_price' => $unitPrice,
                        'subtotal' => round($qty * $unitPrice, 2),
                        'notes' => $item->usage_instructions,
                    ]);
                }
            }

            if ($compoundingTotal > 0) {
                VetInvoiceItem::create([
                    'vet_invoice_id' => $invoice->id,
                    'item_type' => VetInvoiceItem::TYPE_COMPOUNDING,
                    'source' => VetInvoiceItem::SOURCE_SOAP,
                    'description' => 'Biaya Jasa Racikan Farmasi',
                    'qty' => 1,
                    'unit_price' => $compoundingTotal,
                    'subtotal' => $compoundingTotal,
                ]);
            }

            $invoice->recalculateTotals();

            return $invoice->fresh('items');
        });
    }

    /**
     * Decrement clinic medicine inventory safely when a prescription is dispensed.
     */
    public function deductStockOnDispense(Prescription $prescription): void
    {
        $prescription->loadMissing('items.vetMedicine');

        foreach ($prescription->items as $item) {
            $med = $item->vetMedicine;
            if (!$med || !$med->track_stock) {
                continue;
            }

            $qty = max(0, (int) round((float) ($item->quantity_value ?: 1)));
            $newStock = max(0, (float) $med->stock_qty - $qty);
            $med->update(['stock_qty' => $newStock]);
        }
    }
}
