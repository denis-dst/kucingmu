<?php

namespace App\Http\Middleware;

use App\Models\VetMu\VetSubscriptionPlan;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VetMuFeatureMiddleware
{
    public function handle(Request $request, Closure $next, string $featureKey): Response
    {
        $clinic = $request->attributes->get('vetClinic');

        if (!$clinic || !$clinic->hasFeature($featureKey)) {
            $label = VetSubscriptionPlan::FEATURE_DEFINITIONS[$featureKey]['label'] ?? $featureKey;

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Fitur '{$label}' tidak tersedia pada paket langganan klinik Anda saat ini.",
                ], 403);
            }

            return redirect()->route('vetmu.subscription.index')
                ->with('error', "Fitur \"{$label}\" hanya tersedia pada paket yang mengaktifkannya. Silakan tinjau paket langganan Anda.");
        }

        return $next($request);
    }
}
