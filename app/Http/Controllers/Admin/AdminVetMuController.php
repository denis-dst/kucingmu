<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\UserNotification;
use App\Models\VetMu\VetClinic;
use App\Models\VetMu\VetSubscriptionPayment;
use App\Models\VetMu\VetSubscriptionPlan;
use App\Services\VetMu\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AdminVetMuController extends Controller
{
    public function __construct(
        protected SubscriptionService $subscriptionService
    ) {
    }

    protected function ensureSuperAdmin(): void
    {
        if (!Auth::user()?->isSuperAdmin()) {
            abort(403, 'Akses pengelolaan SaaS VetMu khusus Superadmin KucingMu.');
        }
    }

    public function index(Request $request)
    {
        $this->ensureSuperAdmin();
        VetSubscriptionPlan::ensureDefaultPlans();

        $status = $request->input('status', 'all');
        $search = trim((string) $request->input('search', ''));

        $clinicsQuery = VetClinic::with(['owner', 'plan'])
            ->withCount(['clinicUsers', 'patients', 'medicalRecords', 'invoices'])
            ->latest();

        if ($status !== 'all') {
            $clinicsQuery->where('subscription_status', $status);
        }

        if ($search !== '') {
            $clinicsQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('clinic_code', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%")
                    ->orWhereHas('owner', fn ($oq) => $oq->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
            });
        }

        $clinics = $clinicsQuery->paginate(15)->withQueryString();
        $plans = VetSubscriptionPlan::orderBy('sort_order')->get();

        $stats = [
            'total_clinics' => VetClinic::count(),
            'trial_clinics' => VetClinic::where('subscription_status', VetClinic::STATUS_TRIAL)->count(),
            'active_premium' => VetClinic::where('subscription_status', VetClinic::STATUS_ACTIVE)->count(),
            'pending_payments' => VetSubscriptionPayment::where('status', VetSubscriptionPayment::STATUS_WAITING_VERIFICATION)->count(),
        ];

        return view('admin.vetmu.index', compact('clinics', 'plans', 'stats', 'status', 'search'));
    }

    public function plans()
    {
        $this->ensureSuperAdmin();
        VetSubscriptionPlan::ensureDefaultPlans();

        $plans = VetSubscriptionPlan::withCount('clinics')->orderBy('sort_order')->get();
        $featureDefinitions = VetSubscriptionPlan::FEATURE_DEFINITIONS;

        return view('admin.vetmu.plans', compact('plans', 'featureDefinitions'));
    }

    public function storePlan(Request $request)
    {
        $this->ensureSuperAdmin();

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'code' => 'required|string|max:50|alpha_dash|unique:vet_subscription_plans,code',
            'description' => 'nullable|string|max:1000',
            'is_trial' => 'nullable|boolean',
            'duration_days' => 'required|integer|min:1|max:3650',
            'price' => 'required|numeric|min:0',
            'max_doctors' => 'nullable|integer|min:1|max:500',
            'max_pharmacists' => 'nullable|integer|min:1|max:500',
            'max_records_per_month' => 'nullable|integer|min:1|max:100000',
            'sort_order' => 'nullable|integer|min:0|max:999',
            'is_active' => 'nullable|boolean',
            'is_featured' => 'nullable|boolean',
            'features' => 'nullable|array',
        ]);

        $features = [];
        foreach (array_keys(VetSubscriptionPlan::FEATURE_DEFINITIONS) as $key) {
            $features[$key] = (bool) data_get($request->input('features', []), $key, false);
        }

        VetSubscriptionPlan::create([
            'code' => Str::slug($data['code']),
            'name' => $data['name'],
            'slug' => Str::slug($data['name'] . '-' . $data['code']),
            'description' => $data['description'] ?? null,
            'is_trial' => $request->boolean('is_trial'),
            'duration_days' => $data['duration_days'],
            'price' => $data['price'],
            'max_doctors' => $data['max_doctors'] ?? null,
            'max_pharmacists' => $data['max_pharmacists'] ?? null,
            'max_records_per_month' => $data['max_records_per_month'] ?? null,
            'features' => $features,
            'is_active' => $request->boolean('is_active', true),
            'is_featured' => $request->boolean('is_featured'),
            'sort_order' => $data['sort_order'] ?? 10,
        ]);

        return $request->input('return_to') === 'settings'
            ? redirect()->route('admin.settings', ['tab' => 'vetmu_plans'])->with('success', 'Paket langganan VetMu baru berhasil ditambahkan.')
            : redirect()->route('admin.vetmu.plans')->with('success', 'Paket langganan VetMu baru berhasil ditambahkan.');
    }

    public function updatePlan(Request $request, VetSubscriptionPlan $plan)
    {
        $this->ensureSuperAdmin();

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'description' => 'nullable|string|max:1000',
            'is_trial' => 'nullable|boolean',
            'duration_days' => 'required|integer|min:1|max:3650',
            'price' => 'required|numeric|min:0',
            'max_doctors' => 'nullable|integer|min:1|max:500',
            'max_pharmacists' => 'nullable|integer|min:1|max:500',
            'max_records_per_month' => 'nullable|integer|min:1|max:100000',
            'sort_order' => 'nullable|integer|min:0|max:999',
            'is_active' => 'nullable|boolean',
            'is_featured' => 'nullable|boolean',
            'features' => 'nullable|array',
        ]);

        $features = [];
        foreach (array_keys(VetSubscriptionPlan::FEATURE_DEFINITIONS) as $key) {
            $features[$key] = (bool) data_get($request->input('features', []), $key, false);
        }

        $plan->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'is_trial' => $request->boolean('is_trial'),
            'duration_days' => $data['duration_days'],
            'price' => $data['price'],
            'max_doctors' => !empty($data['max_doctors']) ? (int) $data['max_doctors'] : null,
            'max_pharmacists' => !empty($data['max_pharmacists']) ? (int) $data['max_pharmacists'] : null,
            'max_records_per_month' => !empty($data['max_records_per_month']) ? (int) $data['max_records_per_month'] : null,
            'features' => $features,
            'is_active' => $request->boolean('is_active'),
            'is_featured' => $request->boolean('is_featured'),
            'sort_order' => $data['sort_order'] ?? $plan->sort_order,
        ]);

        return $request->input('return_to') === 'settings'
            ? redirect()->route('admin.settings', ['tab' => 'vetmu_plans'])->with('success', "Pengaturan paket {$plan->name} berhasil diperbarui.")
            : redirect()->route('admin.vetmu.plans')->with('success', "Pengaturan paket {$plan->name} berhasil diperbarui.");
    }

    public function updateClinicSubscription(Request $request, VetClinic $clinic)
    {
        $this->ensureSuperAdmin();

        $data = $request->validate([
            'plan_id' => 'required|exists:vet_subscription_plans,id',
            'subscription_status' => 'required|in:trial,active,expired,suspended',
            'extend_days' => 'nullable|integer|min:0|max:3650',
            'is_active' => 'nullable|boolean',
        ]);

        $plan = VetSubscriptionPlan::findOrFail($data['plan_id']);
        $updates = [
            'plan_id' => $plan->id,
            'subscription_status' => $data['subscription_status'],
            'is_active' => $request->boolean('is_active', true),
        ];

        $extendDays = (int) ($data['extend_days'] ?? 0);
        if ($extendDays > 0) {
            $now = now();
            if ($data['subscription_status'] === VetClinic::STATUS_TRIAL) {
                $base = ($clinic->trial_ends_at && $clinic->trial_ends_at->isFuture()) ? $clinic->trial_ends_at->copy() : $now;
                $updates['trial_starts_at'] = $clinic->trial_starts_at ?: $now;
                $updates['trial_ends_at'] = $base->addDays($extendDays);
            } elseif ($data['subscription_status'] === VetClinic::STATUS_ACTIVE) {
                $base = ($clinic->subscription_ends_at && $clinic->subscription_ends_at->isFuture()) ? $clinic->subscription_ends_at->copy() : $now;
                $updates['subscription_starts_at'] = $clinic->subscription_starts_at ?: $now;
                $updates['subscription_ends_at'] = $base->addDays($extendDays);
            }
        }

        $clinic->update($updates);

        return redirect()->back()->with('success', "Status langganan klinik {$clinic->name} berhasil diperbarui.");
    }

    public function payments(Request $request)
    {
        $this->ensureSuperAdmin();

        $status = $request->input('status', 'all');
        $query = VetSubscriptionPayment::with(['clinic.owner', 'plan', 'requester', 'verifier'])->latest();

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        $payments = $query->paginate(20)->withQueryString();

        return view('admin.vetmu.payments', compact('payments', 'status'));
    }

    public function approvePayment(Request $request, VetSubscriptionPayment $payment)
    {
        $this->ensureSuperAdmin();

        $request->validate([
            'admin_notes' => 'nullable|string|max:500',
        ]);

        $approved = $this->subscriptionService->activatePaidPayment($payment, Auth::user(), $request->admin_notes);

        if ($approved->clinic?->owner_id) {
            UserNotification::make(
                $approved->clinic->owner_id,
                'Langganan VetMu Aktif',
                "Pembayaran #{$approved->invoice_number} untuk paket {$approved->plan?->name} telah diverifikasi. Klinik {$approved->clinic->name} kini aktif.",
                route('vetmu.subscription.index'),
                'vetmu_subscription',
                Auth::id(),
                'bell'
            );
        }

        return redirect()->back()->with('success', "Pembayaran #{$approved->invoice_number} disetujui dan langganan klinik diaktifkan.");
    }

    public function rejectPayment(Request $request, VetSubscriptionPayment $payment)
    {
        $this->ensureSuperAdmin();

        $request->validate([
            'admin_notes' => 'required|string|min:5|max:500',
        ]);

        $payment->update([
            'status' => VetSubscriptionPayment::STATUS_REJECTED,
            'verified_by' => Auth::id(),
            'verified_at' => now(),
            'admin_notes' => $request->admin_notes,
        ]);

        if ($payment->clinic?->owner_id) {
            UserNotification::make(
                $payment->clinic->owner_id,
                'Pembayaran Langganan VetMu Ditolak',
                "Pembayaran #{$payment->invoice_number} ditolak: {$request->admin_notes}. Silakan unggah ulang bukti transfer yang sesuai.",
                route('vetmu.subscription.index'),
                'vetmu_subscription',
                Auth::id(),
                'bell'
            );
        }

        return redirect()->back()->with('success', "Pembayaran #{$payment->invoice_number} ditandai ditolak.");
    }

    public static function getPaymentSettings(): array
    {
        return [
            'vetmu_manual_bank_name' => (string) AppSetting::get('vetmu_manual_bank_name', 'Bank Syariah Indonesia (BSI)'),
            'vetmu_manual_account_number' => (string) AppSetting::get('vetmu_manual_account_number', ''),
            'vetmu_manual_account_holder' => (string) AppSetting::get('vetmu_manual_account_holder', 'KucingMu Official'),
            'vetmu_manual_qris_note' => (string) AppSetting::get('vetmu_manual_qris_note', 'Sertakan kode klinik atau nomor invoice pada berita transfer.'),
            'vetmu_xendit_enabled' => (string) AppSetting::get('vetmu_xendit_enabled', '0'),
            'vetmu_xendit_mode' => (string) AppSetting::get('vetmu_xendit_mode', 'sandbox'),
            'vetmu_xendit_secret_key' => (string) AppSetting::get('vetmu_xendit_secret_key', ''),
            'vetmu_xendit_callback_token' => (string) AppSetting::get('vetmu_xendit_callback_token', ''),
        ];
    }

    public function settings()
    {
        $this->ensureSuperAdmin();

        $keys = static::getPaymentSettings();

        return view('admin.vetmu.settings', compact('keys'));
    }

    public function updateSettings(Request $request)
    {
        $this->ensureSuperAdmin();

        $request->validate([
            'vetmu_manual_bank_name' => 'required|string|max:120',
            'vetmu_manual_account_number' => 'nullable|string|max:80',
            'vetmu_manual_account_holder' => 'required|string|max:120',
            'vetmu_manual_qris_note' => 'nullable|string|max:500',
            'vetmu_xendit_enabled' => 'nullable|boolean',
            'vetmu_xendit_mode' => 'required|in:sandbox,production',
            'vetmu_xendit_secret_key' => 'nullable|string|max:255',
            'vetmu_xendit_callback_token' => 'nullable|string|max:255',
        ]);

        $pairs = [
            'vetmu_manual_bank_name' => $request->vetmu_manual_bank_name,
            'vetmu_manual_account_number' => $request->vetmu_manual_account_number ?? '',
            'vetmu_manual_account_holder' => $request->vetmu_manual_account_holder,
            'vetmu_manual_qris_note' => $request->vetmu_manual_qris_note ?? '',
            'vetmu_xendit_enabled' => $request->boolean('vetmu_xendit_enabled') ? '1' : '0',
            'vetmu_xendit_mode' => $request->vetmu_xendit_mode,
            'vetmu_xendit_secret_key' => $request->vetmu_xendit_secret_key ?? '',
            'vetmu_xendit_callback_token' => $request->vetmu_xendit_callback_token ?? '',
        ];

        foreach ($pairs as $key => $value) {
            AppSetting::updateOrCreate(
                ['key' => $key],
                [
                    'value' => $value,
                    'label' => ucwords(str_replace('_', ' ', $key)),
                    'type' => str_contains($key, 'enabled') ? 'boolean' : 'text',
                ]
            );
        }

        AppSetting::clearCache();

        return redirect()->route('admin.vetmu.settings')->with('success', 'Pengaturan pembayaran manual dan modul Xendit VetMu berhasil disimpan.');
    }
}
