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

        $stats = [
            'patients_total' => $clinic->patients()->count(),
            'today_records' => MedicalRecord::forClinic($clinic->id)->whereDate('created_at', $today)->count(),
            'in_progress' => MedicalRecord::forClinic($clinic->id)->whereIn('status', ['draft', 'in_progress'])->count(),
            'pending_rx' => $pendingPrescriptionsCount,
            'unpaid_invoices' => VetInvoice::where('clinic_id', $clinic->id)->whereIn('status', [VetInvoice::STATUS_DRAFT, VetInvoice::STATUS_UNPAID])->count(),
            'today_revenue' => (float) VetInvoice::where('clinic_id', $clinic->id)
                ->where('status', VetInvoice::STATUS_PAID)
                ->whereDate('paid_at', $today)
                ->sum('total_amount'),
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
