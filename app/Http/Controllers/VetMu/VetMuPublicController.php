<?php

namespace App\Http\Controllers\VetMu;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\User;
use App\Models\VetMu\VetClinic;
use App\Models\VetMu\VetClinicUser;
use App\Models\VetMu\VetSubscriptionPayment;
use App\Models\VetMu\VetSubscriptionPlan;
use App\Services\IndonesiaWilayahService;
use App\Services\VetMu\Payment\XenditGateway;
use App\Services\VetMu\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class VetMuPublicController extends Controller
{
    public function __construct(
        protected SubscriptionService $subscriptionService,
        protected XenditGateway $xenditGateway
    ) {
    }

    public function landing()
    {
        VetSubscriptionPlan::ensureDefaultPlans();

        $plans = VetSubscriptionPlan::where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('price')
            ->get();

        $featureDefinitions = VetSubscriptionPlan::FEATURE_DEFINITIONS;
        $trialPlan = $plans->firstWhere('is_trial', true);

        return view('vetmu.landing', compact('plans', 'featureDefinitions', 'trialPlan'));
    }

    public function showRegister()
    {
        if (!AppSetting::isEnabled('vetmu_registration_enabled', true)) {
            return redirect()->route('vetmu.landing')
                ->with('info', 'Pendaftaran klinik VetMu baru sedang ditutup sementara oleh Administrator.');
        }

        VetSubscriptionPlan::ensureDefaultPlans();
        $trialPlan = VetSubscriptionPlan::where('is_trial', true)->where('is_active', true)->orderBy('sort_order')->first();
        $regencies = IndonesiaWilayahService::getAllRegencies();

        return view('vetmu.auth.register', compact('trialPlan', 'regencies'));
    }

    public function register(Request $request)
    {
        if (!AppSetting::isEnabled('vetmu_registration_enabled', true)) {
            return redirect()->route('vetmu.landing')
                ->with('info', 'Pendaftaran klinik VetMu baru sedang ditutup sementara oleh Administrator.');
        }

        $loggedUser = Auth::user();

        $rules = [
            'clinic_name' => 'required|string|max:150',
            'clinic_type' => 'required|in:clinic,independent_vet',
            'clinic_phone' => 'required|string|max:40',
            'clinic_city' => ['required', 'string', 'max:100', Rule::in(IndonesiaWilayahService::getAllRegencyNames())],
            'clinic_address' => 'nullable|string|max:500',
            'sip_number' => 'nullable|string|max:100',
            'owner_acts_as_doctor' => 'nullable|boolean',
            'owner_acts_as_pharmacist' => 'nullable|boolean',
        ];

        if (!$loggedUser) {
            $rules['name'] = 'required|string|max:255';
            $rules['email'] = 'required|email|max:255|unique:users,email';
            $rules['phone'] = 'required|string|max:30';
            $rules['password'] = 'required|string|min:8|confirmed';
        }

        $validated = $request->validate($rules);

        $clinic = DB::transaction(function () use ($request, $validated, $loggedUser) {
            $owner = $loggedUser;
            if (!$owner) {
                $owner = User::create([
                    'name' => $validated['name'],
                    'email' => strtolower(trim($validated['email'])),
                    'phone' => $validated['phone'],
                    'password' => Hash::make($validated['password']),
                    'role' => 'member',
                    'roles' => ['member'],
                ]);
            }

            $clinic = VetClinic::create([
                'owner_id' => $owner->id,
                'clinic_code' => VetClinic::generateClinicCode(),
                'name' => $validated['clinic_name'],
                'slug' => VetClinic::generateUniqueSlug($validated['clinic_name']),
                'clinic_type' => $validated['clinic_type'],
                'phone' => $validated['clinic_phone'],
                'email' => $owner->email,
                'address' => $validated['clinic_address'] ?? null,
                'city' => $validated['clinic_city'],
                'sip_number' => $validated['sip_number'] ?? null,
                'subscription_status' => VetClinic::STATUS_TRIAL,
                'is_active' => true,
            ]);

            $this->subscriptionService->activateTrial($clinic);

            $isSolo = $validated['clinic_type'] === VetClinic::TYPE_INDEPENDENT_VET;
            VetClinicUser::create([
                'clinic_id' => $clinic->id,
                'user_id' => $owner->id,
                'clinic_role' => VetClinicUser::ROLE_OWNER,
                'can_act_as_doctor' => $isSolo || $request->boolean('owner_acts_as_doctor', true),
                'can_act_as_pharmacist' => $isSolo || $request->boolean('owner_acts_as_pharmacist', true),
                'license_number' => $validated['sip_number'] ?? null,
                'is_active' => true,
                'joined_at' => now(),
            ]);

            if (!$loggedUser) {
                Auth::login($owner);
            }

            return $clinic;
        });

        session(['active_vetmu_clinic_id' => $clinic->id]);

        return redirect()->route('vetmu.dashboard')
            ->with('success', "Selamat datang di VetMu by KucingMu! Klinik {$clinic->name} aktif dengan paket Free Trial {$clinic->daysRemaining()} hari.");
    }

    public function showLogin()
    {
        if (Auth::check() && Auth::user()->hasVetClinicAccess()) {
            return redirect()->route('vetmu.dashboard');
        }

        return view('vetmu.auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        if (!Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors([
                'email' => 'Email atau kata sandi tidak sesuai.',
            ])->onlyInput('email');
        }

        $request->session()->regenerate();

        /** @var User $user */
        $user = Auth::user();
        $firstMembership = $user->activeVetClinicMemberships()->first();
        if (!$firstMembership) {
            return redirect()->route('vetmu.register')
                ->with('info', 'Akun berhasil masuk, namun belum terhubung ke klinik VetMu. Daftarkan klinik baru untuk memulai Free Trial 7 Hari.');
        }

        session(['active_vetmu_clinic_id' => $firstMembership->clinic_id]);

        return redirect()->intended(route('vetmu.dashboard'));
    }

    public function xenditWebhook(Request $request)
    {
        $parsed = $this->xenditGateway->parseWebhook($request);
        if (!$parsed) {
            return response()->json(['message' => 'Invalid webhook signature or payload.'], 401);
        }

        $payment = VetSubscriptionPayment::where('invoice_number', $parsed['invoice_number'])->first();
        if (!$payment) {
            return response()->json(['message' => 'Invoice not found.'], 404);
        }

        $payment->update([
            'gateway_reference' => $parsed['reference'] ?? $payment->gateway_reference,
            'gateway_payload' => $parsed['payload'],
        ]);

        if ($parsed['status'] === VetSubscriptionPayment::STATUS_PAID) {
            $this->subscriptionService->activatePaidPayment($payment, null, 'Aktivasi otomatis melalui Xendit Webhook.');
        } elseif ($parsed['status'] === VetSubscriptionPayment::STATUS_EXPIRED && $payment->status === VetSubscriptionPayment::STATUS_PENDING) {
            $payment->update(['status' => VetSubscriptionPayment::STATUS_EXPIRED]);
        }

        return response()->json(['status' => 'ok']);
    }
}
