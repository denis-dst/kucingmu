<?php

namespace App\Services\VetMu\Payment;

use App\Models\VetMu\VetClinic;
use App\Models\VetMu\VetSubscriptionPayment;
use App\Models\VetMu\VetSubscriptionPlan;
use Illuminate\Http\Request;

interface PaymentGatewayInterface
{
    public function getKey(): string;

    public function getLabel(): string;

    public function isConfigured(): bool;

    /**
     * Prepare checkout metadata or external invoice payload for a subscription payment.
     *
     * @return array{redirect_url?: string|null, reference?: string|null, payload?: array}
     */
    public function initiatePayment(VetSubscriptionPayment $payment, VetClinic $clinic, VetSubscriptionPlan $plan): array;

    /**
     * Parse and verify an incoming payment webhook notification.
     *
     * @return array{invoice_number: string, status: string, reference: string|null, payload: array}|null
     */
    public function parseWebhook(Request $request): ?array;
}
