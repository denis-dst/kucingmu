<?php

namespace App\Services\VetMu;

use App\Models\User;
use App\Models\VetMu\VetClinic;
use App\Models\VetMu\VetSubscriptionPayment;
use App\Models\VetMu\VetSubscriptionPlan;
use Illuminate\Support\Facades\DB;

class SubscriptionService
{
    public function activateTrial(VetClinic $clinic, ?VetSubscriptionPlan $trialPlan = null): VetClinic
    {
        VetSubscriptionPlan::ensureDefaultPlans();

        $plan = $trialPlan
            ?: VetSubscriptionPlan::where('is_trial', true)->where('is_active', true)->orderBy('sort_order')->first()
            ?: VetSubscriptionPlan::where('is_active', true)->orderBy('price')->first();

        $days = max(1, (int) ($plan?->duration_days ?? 7));
        $now = now();

        $clinic->update([
            'plan_id' => $plan?->id,
            'subscription_status' => VetClinic::STATUS_TRIAL,
            'trial_starts_at' => $now,
            'trial_ends_at' => $now->copy()->addDays($days),
            'is_active' => true,
        ]);

        return $clinic->fresh('plan');
    }

    /**
     * Activate or extend clinic subscription after payment is verified/settled.
     */
    public function activatePaidPayment(VetSubscriptionPayment $payment, ?User $verifier = null, ?string $notes = null): VetSubscriptionPayment
    {
        return DB::transaction(function () use ($payment, $verifier, $notes) {
            /** @var VetSubscriptionPayment $lockedPayment */
            $lockedPayment = VetSubscriptionPayment::where('id', $payment->id)->lockForUpdate()->firstOrFail();

            if ($lockedPayment->status === VetSubscriptionPayment::STATUS_PAID) {
                return $lockedPayment;
            }

            $clinic = VetClinic::where('id', $lockedPayment->clinic_id)->lockForUpdate()->firstOrFail();
            $plan = $lockedPayment->plan;
            $durationDays = max(1, (int) ($plan?->duration_days ?? 30));
            $now = now();

            // Extend from current expiration if clinic already has active paid time remaining
            $baseDate = ($clinic->subscription_status === VetClinic::STATUS_ACTIVE
                && $clinic->subscription_ends_at
                && $clinic->subscription_ends_at->isFuture())
                ? $clinic->subscription_ends_at->copy()
                : $now->copy();

            $clinic->update([
                'plan_id' => $plan?->id ?? $clinic->plan_id,
                'subscription_status' => VetClinic::STATUS_ACTIVE,
                'subscription_starts_at' => $clinic->subscription_starts_at ?: $now,
                'subscription_ends_at' => $baseDate->addDays($durationDays),
                'is_active' => true,
            ]);

            $lockedPayment->update([
                'status' => VetSubscriptionPayment::STATUS_PAID,
                'paid_at' => $lockedPayment->paid_at ?: $now,
                'verified_by' => $verifier?->id ?? $lockedPayment->verified_by,
                'verified_at' => $now,
                'admin_notes' => $notes ?? $lockedPayment->admin_notes,
            ]);

            return $lockedPayment->fresh(['clinic.plan', 'plan']);
        });
    }

    public function syncClinicExpiration(VetClinic $clinic): VetClinic
    {
        if (in_array($clinic->subscription_status, [VetClinic::STATUS_TRIAL, VetClinic::STATUS_ACTIVE], true)) {
            $expiresAt = $clinic->activeExpirationDate();
            if ($expiresAt && $expiresAt->isPast()) {
                $clinic->update(['subscription_status' => VetClinic::STATUS_EXPIRED]);
            }
        }

        return $clinic;
    }
}
