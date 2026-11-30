<?php

namespace App\Services\VetMu\Payment;

use App\Models\AppSetting;
use App\Models\VetMu\VetClinic;
use App\Models\VetMu\VetSubscriptionPayment;
use App\Models\VetMu\VetSubscriptionPlan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class XenditGateway implements PaymentGatewayInterface
{
    public function getKey(): string
    {
        return VetSubscriptionPayment::CHANNEL_XENDIT;
    }

    public function getLabel(): string
    {
        return 'Xendit Payment Gateway (VA, QRIS, E-Wallet, Kartu)';
    }

    public function isEnabled(): bool
    {
        return AppSetting::isEnabled('vetmu_xendit_enabled', false);
    }

    public function isConfigured(): bool
    {
        return $this->isEnabled() && !empty(AppSetting::get('vetmu_xendit_secret_key'));
    }

    public function initiatePayment(VetSubscriptionPayment $payment, VetClinic $clinic, VetSubscriptionPlan $plan): array
    {
        $secretKey = (string) AppSetting::get('vetmu_xendit_secret_key', '');
        if (!$this->isEnabled() || $secretKey === '') {
            throw new \RuntimeException('Modul Xendit belum diaktifkan atau Secret Key belum dikonfigurasi oleh Superadmin.');
        }

        $response = Http::withBasicAuth($secretKey, '')
            ->acceptJson()
            ->timeout(15)
            ->post('https://api.xendit.co/v2/invoices', [
                'external_id' => $payment->invoice_number,
                'amount' => (int) round((float) $plan->price),
                'currency' => 'IDR',
                'description' => "Langganan {$plan->name} - {$clinic->name} ({$clinic->clinic_code})",
                'payer_email' => $clinic->email ?: $clinic->owner?->email,
                'invoice_duration' => 86400,
                'success_redirect_url' => route('vetmu.subscription.index', ['payment' => 'success']),
                'failure_redirect_url' => route('vetmu.subscription.index', ['payment' => 'failed']),
            ]);

        if (!$response->successful()) {
            Log::error('Xendit invoice creation failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            throw new \RuntimeException('Gagal membuat tagihan Xendit. Silakan coba lagi atau gunakan transfer manual.');
        }

        $data = $response->json() ?? [];

        return [
            'redirect_url' => $data['invoice_url'] ?? null,
            'reference' => $data['id'] ?? null,
            'payload' => $data,
        ];
    }

    public function parseWebhook(Request $request): ?array
    {
        $expectedToken = (string) AppSetting::get('vetmu_xendit_callback_token', '');
        $receivedToken = (string) $request->header('x-callback-token', '');

        if ($expectedToken === '' || !hash_equals($expectedToken, $receivedToken)) {
            return null;
        }

        $payload = $request->all();
        $externalId = $payload['external_id'] ?? null;
        $status = strtoupper((string) ($payload['status'] ?? ''));

        if (!$externalId || $status === '') {
            return null;
        }

        $mappedStatus = match ($status) {
            'PAID', 'SETTLED' => VetSubscriptionPayment::STATUS_PAID,
            'EXPIRED' => VetSubscriptionPayment::STATUS_EXPIRED,
            default => VetSubscriptionPayment::STATUS_PENDING,
        };

        return [
            'invoice_number' => (string) $externalId,
            'status' => $mappedStatus,
            'reference' => $payload['id'] ?? null,
            'payload' => $payload,
        ];
    }
}
