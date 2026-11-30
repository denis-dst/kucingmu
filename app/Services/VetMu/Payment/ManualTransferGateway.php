<?php

namespace App\Services\VetMu\Payment;

use App\Models\AppSetting;
use App\Models\VetMu\VetClinic;
use App\Models\VetMu\VetSubscriptionPayment;
use App\Models\VetMu\VetSubscriptionPlan;
use Illuminate\Http\Request;

class ManualTransferGateway implements PaymentGatewayInterface
{
    public function getKey(): string
    {
        return VetSubscriptionPayment::CHANNEL_MANUAL;
    }

    public function getLabel(): string
    {
        return 'Transfer Bank / QRIS Manual';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function initiatePayment(VetSubscriptionPayment $payment, VetClinic $clinic, VetSubscriptionPlan $plan): array
    {
        return [
            'redirect_url' => null,
            'reference' => $payment->invoice_number,
            'payload' => [
                'bank_name' => AppSetting::get('vetmu_manual_bank_name', 'Bank Syariah Indonesia (BSI) / BCA'),
                'account_number' => AppSetting::get('vetmu_manual_account_number', 'Belum diatur Admin'),
                'account_holder' => AppSetting::get('vetmu_manual_account_holder', 'KucingMu Official'),
            ],
        ];
    }

    public function parseWebhook(Request $request): ?array
    {
        return null;
    }
}
