<?php

namespace App\Http\Controllers\VetMu;

use App\Http\Controllers\Controller;
use App\Http\Controllers\VetMu\Concerns\ResolvesVetClinic;
use App\Models\AppSetting;
use App\Models\VetMu\VetSubscriptionPayment;
use App\Models\VetMu\VetSubscriptionPlan;
use App\Services\VetMu\Payment\ManualTransferGateway;
use App\Services\VetMu\Payment\XenditGateway;
use Illuminate\Http\Request;

class VetMuSubscriptionController extends Controller
{
    use ResolvesVetClinic;

    public function __construct(
        protected ManualTransferGateway $manualGateway,
        protected XenditGateway $xenditGateway
    ) {
    }

    public function index(Request $request)
    {
        VetSubscriptionPlan::ensureDefaultPlans();

        $clinic = $this->clinic($request)->load('plan');
        $paidPlans = VetSubscriptionPlan::where('is_active', true)
            ->where('is_trial', false)
            ->orderBy('sort_order')
            ->orderBy('price')
            ->get();

        $payments = $clinic->payments()->with('plan')->latest()->take(15)->get();
        $featureDefinitions = VetSubscriptionPlan::FEATURE_DEFINITIONS;

        $manualInfo = [
            'bank_name' => AppSetting::get('vetmu_manual_bank_name', 'Bank Syariah Indonesia (BSI)'),
            'account_number' => AppSetting::get('vetmu_manual_account_number', 'Hubungi Admin KucingMu'),
            'account_holder' => AppSetting::get('vetmu_manual_account_holder', 'KucingMu Official'),
            'qris_note' => AppSetting::get('vetmu_manual_qris_note', 'Sertakan kode klinik atau nomor invoice pada berita transfer.'),
        ];

        $xenditConfigured = $this->xenditGateway->isConfigured();

        return view('vetmu.subscription.index', compact(
            'clinic',
            'paidPlans',
            'payments',
            'featureDefinitions',
            'manualInfo',
            'xenditConfigured'
        ));
    }

    public function checkout(Request $request)
    {
        $clinic = $this->clinic($request);

        $data = $request->validate([
            'plan_id' => 'required|exists:vet_subscription_plans,id',
            'payment_channel' => 'required|in:manual,xendit',
            'sender_name' => 'required_if:payment_channel,manual|nullable|string|max:120',
            'sender_bank' => 'required_if:payment_channel,manual|nullable|string|max:80',
            'proof' => 'required_if:payment_channel,manual|nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:4096',
        ]);

        $plan = VetSubscriptionPlan::where('is_active', true)->findOrFail($data['plan_id']);
        if ($plan->is_trial || (float) $plan->price <= 0) {
            return redirect()->back()->with('error', 'Pilih paket berbayar untuk melakukan perpanjangan atau upgrade.');
        }

        $invoiceNumber = VetSubscriptionPayment::generateInvoiceNumber();

        if ($data['payment_channel'] === VetSubscriptionPayment::CHANNEL_XENDIT) {
            if (!$this->xenditGateway->isConfigured()) {
                return redirect()->back()->with('error', 'Pembayaran otomatis Xendit belum diaktifkan oleh Administrator. Gunakan transfer manual terlebih dahulu.');
            }

            $payment = VetSubscriptionPayment::create([
                'clinic_id' => $clinic->id,
                'plan_id' => $plan->id,
                'requested_by' => $request->user()->id,
                'invoice_number' => $invoiceNumber,
                'amount' => $plan->price,
                'payment_channel' => VetSubscriptionPayment::CHANNEL_XENDIT,
                'payment_method_label' => 'Xendit Payment Gateway',
                'status' => VetSubscriptionPayment::STATUS_PENDING,
            ]);

            try {
                $gatewayResult = $this->xenditGateway->initiatePayment($payment, $clinic, $plan);
                $payment->update([
                    'gateway_reference' => $gatewayResult['reference'] ?? null,
                    'gateway_checkout_url' => $gatewayResult['redirect_url'] ?? null,
                    'gateway_payload' => $gatewayResult['payload'] ?? null,
                ]);

                if (!empty($gatewayResult['redirect_url'])) {
                    return redirect()->away($gatewayResult['redirect_url']);
                }
            } catch (\Throwable $e) {
                $payment->update(['status' => VetSubscriptionPayment::STATUS_EXPIRED, 'admin_notes' => $e->getMessage()]);
                return redirect()->back()->with('error', $e->getMessage());
            }

            return redirect()->route('vetmu.subscription.index')->with('success', 'Invoice Xendit berhasil dibuat.');
        }

        $proofPath = $request->file('proof')
            ? $request->file('proof')->store('vetmu/payment-proofs', 'public')
            : null;

        $payment = VetSubscriptionPayment::create([
            'clinic_id' => $clinic->id,
            'plan_id' => $plan->id,
            'requested_by' => $request->user()->id,
            'invoice_number' => $invoiceNumber,
            'amount' => $plan->price,
            'payment_channel' => VetSubscriptionPayment::CHANNEL_MANUAL,
            'payment_method_label' => 'Transfer Manual (' . ($data['sender_bank'] ?? 'Bank') . ')',
            'proof_path' => $proofPath,
            'sender_name' => $data['sender_name'] ?? null,
            'sender_bank' => $data['sender_bank'] ?? null,
            'status' => VetSubscriptionPayment::STATUS_WAITING_VERIFICATION,
        ]);

        $manualInit = $this->manualGateway->initiatePayment($payment, $clinic, $plan);
        $payment->update(['gateway_payload' => $manualInit['payload']]);

        return redirect()->route('vetmu.subscription.index')
            ->with('success', "Bukti transfer untuk tagihan #{$payment->invoice_number} berhasil dikirim. Menunggu verifikasi Superadmin KucingMu.");
    }
}
