<?php

namespace App\Http\Controllers\VetMu;

use App\Http\Controllers\Controller;
use App\Http\Controllers\VetMu\Concerns\ResolvesVetClinic;
use App\Models\MedicalRecord;
use App\Models\VetMu\VetInvoice;
use App\Models\VetMu\VetInvoiceItem;
use App\Models\VetMu\VetMedicine;
use App\Models\VetMu\VetService;
use App\Services\VetMu\ClinicBillingService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VetMuBillingController extends Controller
{
    use ResolvesVetClinic;

    public function __construct(
        protected ClinicBillingService $billingService
    ) {
    }

    public function index(Request $request)
    {
        $clinic = $this->clinic($request);
        $status = $request->input('status', 'all');
        $search = trim((string) $request->input('search', ''));

        $query = VetInvoice::where('clinic_id', $clinic->id)
            ->with(['client', 'patient', 'medicalRecord', 'processor'])
            ->latest();

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                    ->orWhereHas('patient', fn ($pq) => $pq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('client', fn ($cq) => $cq->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"));
            });
        }

        $invoices = $query->paginate(15)->withQueryString();

        $summary = [
            'unpaid_count' => VetInvoice::where('clinic_id', $clinic->id)->whereIn('status', [VetInvoice::STATUS_DRAFT, VetInvoice::STATUS_UNPAID])->count(),
            'unpaid_total' => (float) VetInvoice::where('clinic_id', $clinic->id)->whereIn('status', [VetInvoice::STATUS_DRAFT, VetInvoice::STATUS_UNPAID])->sum('total_amount'),
            'paid_today' => (float) VetInvoice::where('clinic_id', $clinic->id)->where('status', VetInvoice::STATUS_PAID)->whereDate('paid_at', Carbon::today())->sum('total_amount'),
            'paid_month' => (float) VetInvoice::where('clinic_id', $clinic->id)->where('status', VetInvoice::STATUS_PAID)->whereYear('paid_at', now()->year)->whereMonth('paid_at', now()->month)->sum('total_amount'),
        ];

        return view('vetmu.billing.index', compact('clinic', 'invoices', 'summary', 'status', 'search'));
    }

    public function createFromRecord(Request $request, MedicalRecord $record)
    {
        $clinic = $this->clinic($request);
        if ((int) $record->clinic_id !== (int) $clinic->id) {
            abort(403);
        }

        $invoice = $this->billingService->syncFromMedicalRecord($record);

        return redirect()->route('vetmu.billing.show', $invoice);
    }

    public function show(Request $request, VetInvoice $invoice)
    {
        $clinic = $this->clinic($request);
        if ((int) $invoice->clinic_id !== (int) $clinic->id) {
            abort(403);
        }

        $membership = $this->membership($request);

        if (!$invoice->isPaid() && $invoice->medicalRecord) {
            $this->billingService->syncFromMedicalRecord($invoice->medicalRecord);
            $invoice->refresh();
        }

        $invoice->load([
            'items',
            'client',
            'patient',
            'medicalRecord.doctor',
            'medicalRecord.primaryDiagnosis',
            'medicalRecord.plans.vetService',
            'medicalRecord.prescriptions.items.vetMedicine',
            'processor',
        ]);
        $services = VetService::where('clinic_id', $clinic->id)->active()->orderBy('name')->get();
        $medicines = VetMedicine::where('clinic_id', $clinic->id)->active()->orderBy('name')->get();
        $paymentMethods = VetInvoice::PAYMENT_METHODS;

        return view('vetmu.billing.show', compact('clinic', 'membership', 'invoice', 'services', 'medicines', 'paymentMethods'));
    }

    public function addItem(Request $request, VetInvoice $invoice)
    {
        $clinic = $this->clinic($request);
        if ((int) $invoice->clinic_id !== (int) $clinic->id) {
            abort(403);
        }

        if ($invoice->isPaid()) {
            return back()->with('error', 'Tagihan yang sudah lunas tidak dapat diubah.');
        }

        $data = $request->validate([
            'item_type' => 'required|in:service,medicine,compounding,other',
            'vet_service_id' => 'nullable|exists:vet_services,id',
            'vet_medicine_id' => 'nullable|exists:vet_medicines,id',
            'description' => 'required|string|max:255',
            'qty' => 'required|integer|min:1',
            'unit_price' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:255',
        ]);

        $vetServiceId = $data['item_type'] === 'service' && !empty($data['vet_service_id'])
            ? VetService::where('clinic_id', $clinic->id)->find($data['vet_service_id'])?->id
            : null;
        $vetMedicineId = $data['item_type'] === 'medicine' && !empty($data['vet_medicine_id'])
            ? VetMedicine::where('clinic_id', $clinic->id)->find($data['vet_medicine_id'])?->id
            : null;

        $qty = (int) $data['qty'];
        $unitPrice = (float) $data['unit_price'];

        VetInvoiceItem::create([
            'vet_invoice_id' => $invoice->id,
            'item_type' => $data['item_type'],
            'source' => VetInvoiceItem::SOURCE_MANUAL,
            'vet_service_id' => $vetServiceId,
            'vet_medicine_id' => $vetMedicineId,
            'description' => $data['description'],
            'qty' => $qty,
            'unit_price' => $unitPrice,
            'subtotal' => round($qty * $unitPrice, 2),
            'notes' => $data['notes'] ?? null,
        ]);

        $invoice->recalculateTotals();

        return redirect()->route('vetmu.billing.show', $invoice)->with('success', 'Item biaya berhasil ditambahkan.');
    }

    public function updateItem(Request $request, VetInvoice $invoice, VetInvoiceItem $item)
    {
        $clinic = $this->clinic($request);
        if ((int) $invoice->clinic_id !== (int) $clinic->id || (int) $item->vet_invoice_id !== (int) $invoice->id) {
            abort(403);
        }

        if ($invoice->isPaid()) {
            return back()->with('error', 'Tagihan sudah lunas.');
        }

        $data = $request->validate([
            'qty' => 'required|integer|min:1',
            'unit_price' => 'required|numeric|min:0',
        ]);

        $qty = (int) $data['qty'];

        $item->update([
            'qty' => $qty,
            'unit_price' => $data['unit_price'],
            'subtotal' => round($qty * (float) $data['unit_price'], 2),
        ]);

        $invoice->recalculateTotals();

        return redirect()->route('vetmu.billing.show', $invoice)->with('success', 'Harga item tagihan diperbarui.');
    }

    public function deleteItem(Request $request, VetInvoice $invoice, VetInvoiceItem $item)
    {
        $clinic = $this->clinic($request);
        if ((int) $invoice->clinic_id !== (int) $clinic->id || (int) $item->vet_invoice_id !== (int) $invoice->id) {
            abort(403);
        }

        if ($invoice->isPaid()) {
            return back()->with('error', 'Tagihan sudah lunas.');
        }

        $item->delete();
        $invoice->recalculateTotals();

        return redirect()->route('vetmu.billing.show', $invoice)->with('success', 'Item tagihan dihapus.');
    }

    public function updateDiscount(Request $request, VetInvoice $invoice)
    {
        $clinic = $this->clinic($request);
        if ((int) $invoice->clinic_id !== (int) $clinic->id) {
            abort(403);
        }

        if ($invoice->isPaid()) {
            return back()->with('error', 'Tagihan sudah lunas.');
        }

        $data = $request->validate([
            'discount_amount' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        $invoice->update([
            'discount_amount' => $data['discount_amount'],
            'notes' => $data['notes'] ?? $invoice->notes,
        ]);
        $invoice->recalculateTotals();

        return redirect()->route('vetmu.billing.show', $invoice)->with('success', 'Diskon dan catatan tagihan diperbarui.');
    }

    public function markPaid(Request $request, VetInvoice $invoice)
    {
        $clinic = $this->clinic($request);
        if ((int) $invoice->clinic_id !== (int) $clinic->id) {
            abort(403);
        }

        $data = $request->validate([
            'payment_method' => 'required|in:' . implode(',', array_keys(VetInvoice::PAYMENT_METHODS)),
            'paid_amount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        DB::transaction(function () use ($invoice, $data, $request) {
            $invoice->recalculateTotals();
            $invoice->refresh();

            $paidAmount = isset($data['paid_amount']) && $data['paid_amount'] !== null
                ? (float) $data['paid_amount']
                : (float) $invoice->total_amount;

            $invoice->update([
                'payment_method' => $data['payment_method'],
                'paid_amount' => $paidAmount,
                'status' => VetInvoice::STATUS_PAID,
                'issued_at' => $invoice->issued_at ?: now(),
                'paid_at' => now(),
                'processed_by' => $request->user()->id,
                'notes' => $data['notes'] ?? $invoice->notes,
            ]);
        });

        $hasPendingRx = $invoice->medicalRecord
            ? $invoice->medicalRecord->prescriptions()->where('status', 'issued')->exists()
            : false;

        $message = $hasPendingRx
            ? "Tagihan #{$invoice->invoice_number} Lunas. Pasien dapat melanjutkan pengambilan obat di Farmasi."
            : "Tagihan #{$invoice->invoice_number} telah ditandai Lunas.";

        return redirect()->route('vetmu.billing.show', $invoice)
            ->with('success', $message);
    }

    public function receiptPdf(Request $request, VetInvoice $invoice)
    {
        $clinic = $this->clinic($request);
        if ((int) $invoice->clinic_id !== (int) $clinic->id) {
            abort(403);
        }

        $invoice->load(['items', 'client', 'patient', 'medicalRecord.doctor', 'processor']);

        $pdf = Pdf::loadView('pdf.vetmu_receipt', compact('clinic', 'invoice'));
        $pdf->setPaper('a4', 'portrait');

        return $pdf->stream("kwitansi_{$invoice->invoice_number}.pdf");
    }

    public function reports(Request $request)
    {
        $clinic = $this->clinic($request);
        $start = $request->filled('start') ? Carbon::parse($request->start)->startOfDay() : Carbon::now()->startOfMonth();
        $end = $request->filled('end') ? Carbon::parse($request->end)->endOfDay() : Carbon::now()->endOfDay();

        $paidInvoices = VetInvoice::where('clinic_id', $clinic->id)
            ->where('status', VetInvoice::STATUS_PAID)
            ->whereBetween('paid_at', [$start, $end])
            ->with(['patient', 'client'])
            ->latest('paid_at')
            ->get();

        $totals = [
            'invoices_count' => $paidInvoices->count(),
            'services' => (float) $paidInvoices->sum('subtotal_services'),
            'medicines' => (float) $paidInvoices->sum('subtotal_medicines'),
            'compounding' => (float) $paidInvoices->sum('compounding_fee'),
            'other' => (float) $paidInvoices->sum('other_fee'),
            'discount' => (float) $paidInvoices->sum('discount_amount'),
            'grand_total' => (float) $paidInvoices->sum('total_amount'),
        ];

        $byMethod = $paidInvoices->groupBy('payment_method')->map(fn ($group) => [
            'count' => $group->count(),
            'total' => (float) $group->sum('total_amount'),
        ]);

        return view('vetmu.billing.reports', compact('clinic', 'paidInvoices', 'totals', 'byMethod', 'start', 'end'));
    }
}
