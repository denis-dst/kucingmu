<?php

namespace App\Http\Controllers\VetMu;

use App\Http\Controllers\Controller;
use App\Http\Controllers\VetMu\Concerns\ResolvesVetClinic;
use App\Models\MedicalRecord;
use App\Models\Prescription;
use App\Models\VetMu\VetClinic;
use App\Models\VetMu\VetClinicUser;
use App\Models\VetMu\VetInvoice;
use App\Services\IndonesiaWilayahService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class VetMuDashboardController extends Controller
{
    use ResolvesVetClinic;

    public function index(Request $request)
    {
        $clinic = $this->clinic($request);
        $membership = $this->membership($request);
        $today = Carbon::today();

        $inProgressRecords = MedicalRecord::forClinic($clinic->id)
            ->whereIn('status', ['draft', 'in_progress'])
            ->with(['vetPatient.client', 'doctor'])
            ->latest('created_at')
            ->take(8)
            ->get();

        $recentRecords = MedicalRecord::forClinic($clinic->id)
            ->with(['vetPatient.client', 'primaryDiagnosis', 'doctor', 'vetInvoice'])
            ->latest('created_at')
            ->take(8)
            ->get();

        $pendingPrescriptionsCount = Prescription::whereHas('medicalRecord', fn ($q) => $q->forClinic($clinic->id))
            ->where('status', 'issued')
            ->whereNull('dispensed_at')
            ->count();

        $unpaidInvoices = VetInvoice::where('clinic_id', $clinic->id)
            ->whereIn('status', [VetInvoice::STATUS_DRAFT, VetInvoice::STATUS_UNPAID])
            ->with(['patient', 'client'])
            ->latest()
            ->take(6)
            ->get();

        $recordStats = MedicalRecord::forClinic($clinic->id)
            ->selectRaw("
                COUNT(CASE WHEN DATE(created_at) = ? THEN 1 END) as today_records,
                COUNT(CASE WHEN status IN ('draft', 'in_progress') THEN 1 END) as in_progress
            ", [$today->toDateString()])
            ->first();

        $invoiceStats = VetInvoice::where('clinic_id', $clinic->id)
            ->selectRaw("
                COUNT(CASE WHEN status IN (?, ?) THEN 1 END) as unpaid_invoices,
                COALESCE(SUM(CASE WHEN status = ? AND DATE(paid_at) = ? THEN total_amount ELSE 0 END), 0) as today_revenue
            ", [
                VetInvoice::STATUS_DRAFT,
                VetInvoice::STATUS_UNPAID,
                VetInvoice::STATUS_PAID,
                $today->toDateString(),
            ])
            ->first();

        $stats = [
            'patients_total' => $clinic->patients()->count(),
            'today_records' => (int) ($recordStats->today_records ?? 0),
            'in_progress' => (int) ($recordStats->in_progress ?? 0),
            'pending_rx' => $pendingPrescriptionsCount,
            'unpaid_invoices' => (int) ($invoiceStats->unpaid_invoices ?? 0),
            'today_revenue' => (float) ($invoiceStats->today_revenue ?? 0),
        ];

        return view('vetmu.dashboard', compact(
            'clinic',
            'membership',
            'inProgressRecords',
            'recentRecords',
            'unpaidInvoices',
            'stats'
        ));
    }

    public function switchClinic(Request $request, VetClinic $clinic)
    {
        $exists = VetClinicUser::where('clinic_id', $clinic->id)
            ->where('user_id', $request->user()->id)
            ->where('is_active', true)
            ->exists();

        if (!$exists) {
            abort(403, 'Anda tidak terdaftar di klinik tersebut.');
        }

        session(['active_vetmu_clinic_id' => $clinic->id]);

        return redirect()->route('vetmu.dashboard')
            ->with('success', "Berpindah ke ruang kerja klinik {$clinic->name}.");
    }

    public function settings(Request $request)
    {
        $clinic = $this->clinic($request);
        $regencies = IndonesiaWilayahService::getAllRegencies();

        return view('vetmu.settings', compact('clinic', 'regencies'));
    }

    public function updateSettings(Request $request)
    {
        $clinic = $this->clinic($request);

        $data = $request->validate([
            'name' => 'required|string|max:150',
            'clinic_type' => 'required|in:clinic,independent_vet',
            'phone' => 'required|string|max:40',
            'email' => 'nullable|email|max:150',
            'city' => ['required', 'string', 'max:100', Rule::in(IndonesiaWilayahService::getAllRegencyNames())],
            'address' => 'nullable|string|max:500',
            'sip_number' => 'nullable|string|max:100',
            'letterhead_notes' => 'nullable|string|max:500',
            'logo' => 'nullable|image|max:2048',
        ]);

        $updates = [
            'name' => $data['name'],
            'clinic_type' => $data['clinic_type'],
            'phone' => $data['phone'],
            'email' => $data['email'] ?? null,
            'city' => $data['city'],
            'address' => $data['address'] ?? null,
            'sip_number' => $data['sip_number'] ?? null,
            'letterhead_notes' => $data['letterhead_notes'] ?? null,
        ];

        if ($request->hasFile('logo')) {
            if ($clinic->logo_path) {
                Storage::disk('public')->delete($clinic->logo_path);
            }
            $updates['logo_path'] = $request->file('logo')->store('vetmu/logos', 'public');
        }

        $clinic->update($updates);

        return redirect()->route('vetmu.settings')->with('success', 'Profil klinik berhasil diperbarui.');
    }
}
