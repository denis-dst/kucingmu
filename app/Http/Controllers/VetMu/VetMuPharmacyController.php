<?php

namespace App\Http\Controllers\VetMu;

use App\Http\Controllers\Controller;
use App\Http\Controllers\VetMu\Concerns\ResolvesVetClinic;
use App\Models\MedicalRecordAuditLog;
use App\Models\Prescription;
use App\Models\UserNotification;
use App\Services\VetMu\ClinicBillingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VetMuPharmacyController extends Controller
{
    use ResolvesVetClinic;

    public function __construct(
        protected ClinicBillingService $billingService
    ) {
    }

    public function index(Request $request)
    {
        $clinic = $this->clinic($request);
        $membership = $this->membership($request);
        if (!$membership->canAccessPharmacy()) {
            abort(403, 'Akses terbatas untuk Tenaga Farmasi atau Owner Klinik.');
        }

        $status = $request->input('status', 'waiting');
        $timeframe = $request->input('timeframe', 'today');
        $search = trim((string) $request->input('search', ''));

        $query = Prescription::whereHas('medicalRecord', fn ($q) => $q->forClinic($clinic->id))
            ->whereIn('status', ['issued', 'dispensed'])
            ->with([
                'medicalRecord.vetPatient.client',
                'medicalRecord.doctor',
                'medicalRecord.primaryDiagnosis',
                'medicalRecord.vetInvoice',
                'items.vetMedicine',
                'dispenser',
            ]);

        if ($status === 'waiting') {
            $query->whereNull('dispensed_at')->where('status', 'issued');
        } elseif ($status === 'dispensed') {
            $query->where(fn ($q) => $q->whereNotNull('dispensed_at')->orWhere('status', 'dispensed'));
        }

        $today = Carbon::today();
        if ($timeframe === 'today') {
            $query->where(function ($q) use ($today) {
                $q->whereDate('issued_at', $today)
                    ->orWhere(fn ($sub) => $sub->whereNull('issued_at')->whereDate('created_at', $today));
            });
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('prescription_number', 'like', "%{$search}%")
                    ->orWhereHas('medicalRecord.vetPatient', fn ($pq) => $pq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('medicalRecord.vetClient', fn ($cq) => $cq->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))
                    ->orWhereHas('items', fn ($iq) => $iq->where('medicine_name_snapshot', 'like', "%{$search}%")->orWhere('racikan_name', 'like', "%{$search}%"));
            });
        }

        $prescriptions = $query->latest('issued_at')->paginate(15)->withQueryString();

        $baseClinicRx = Prescription::whereHas('medicalRecord', fn ($q) => $q->forClinic($clinic->id))
            ->whereIn('status', ['issued', 'dispensed']);

        $stats = [
            'waiting_count' => (clone $baseClinicRx)->where('status', 'issued')->whereNull('dispensed_at')->count(),
            'dispensed_count' => (clone $baseClinicRx)->where(fn ($q) => $q->whereNotNull('dispensed_at')->orWhere('status', 'dispensed'))->count(),
            'today_count' => (clone $baseClinicRx)->whereDate('issued_at', $today)->count(),
        ];

        return view('vetmu.farmasi.index', compact('clinic', 'membership', 'prescriptions', 'stats', 'status', 'timeframe', 'search'));
    }

    public function show(Request $request, Prescription $prescription)
    {
        $clinic = $this->clinic($request);
        $membership = $this->membership($request);
        if (!$membership->canAccessPharmacy() || (int) $prescription->medicalRecord?->clinic_id !== (int) $clinic->id) {
            abort(403);
        }

        $prescription->load([
            'medicalRecord.vetPatient.client',
            'medicalRecord.doctor',
            'medicalRecord.primaryDiagnosis',
            'medicalRecord.advices',
            'medicalRecord.vetInvoice',
            'items.vetMedicine',
            'dispenser',
        ]);

        if ($clinic->hasFeature('allow_billing_invoice') && $prescription->medicalRecord && !$prescription->medicalRecord->vetInvoice) {
            $this->billingService->syncFromMedicalRecord($prescription->medicalRecord);
            $prescription->load('medicalRecord.vetInvoice');
        }

        return view('vetmu.farmasi.show', compact('clinic', 'membership', 'prescription'));
    }

    public function dispense(Request $request, Prescription $prescription)
    {
        $clinic = $this->clinic($request);
        $this->ensureCanDispensePharmacy($request);

        if ((int) $prescription->medicalRecord?->clinic_id !== (int) $clinic->id) {
            abort(403);
        }

        $record = $prescription->medicalRecord;
        if ($clinic->hasFeature('allow_billing_invoice') && $record) {
            $invoice = $record->vetInvoice ?: $this->billingService->syncFromMedicalRecord($record);
            if (!$invoice || !$invoice->isPaid()) {
                $invNo = $invoice ? "#{$invoice->invoice_number}" : 'kunjungan';
                return redirect()->route('vetmu.farmasi.prescriptions.show', $prescription)
                    ->with('error', "Penyerahan obat ditunda: tagihan {$invNo} belum dilunasi di Kasir. Harap arahkan pemilik pasien membayar di Kasir terlebih dahulu.");
            }
        }

        $request->validate([
            'dispense_notes' => 'nullable|string|max:1000',
        ]);

        DB::transaction(function () use ($request, $prescription, $clinic) {
            $now = Carbon::now();
            $user = $request->user();

            $prescription->update([
                'status' => 'dispensed',
                'dispensed_at' => $now,
                'dispensed_by' => $user->id,
                'dispense_notes' => $request->dispense_notes,
            ]);

            $prescription->items()->update([
                'is_dispensed' => true,
                'dispensed_at' => $now,
            ]);

            $this->billingService->deductStockOnDispense($prescription);

            $record = $prescription->medicalRecord;
            if ($record) {
                $this->billingService->syncFromMedicalRecord($record);

                MedicalRecordAuditLog::log(
                    $record,
                    $user,
                    'dispensed',
                    "Resep #{$prescription->prescription_number} diserahkan di {$clinic->name} oleh {$user->name}." .
                    ($request->dispense_notes ? " Catatan: {$request->dispense_notes}" : '')
                );

                if ($record->member_id && $record->cat_id) {
                    UserNotification::make(
                        $record->member_id,
                        "Obat Resep dari {$clinic->name} Telah Diserahkan",
                        "Resep obat untuk {$record->patient_name} telah diserahkan oleh farmasi {$clinic->name}.",
                        route('member.medical-records.summary', $record->id),
                        'prescription_dispensed',
                        $user->id,
                        'pill'
                    );
                }
            }
        });

        return redirect()->route('vetmu.farmasi.prescriptions.index')
            ->with('success', "Resep #{$prescription->prescription_number} berhasil ditandai sudah diserahkan.");
    }
}
