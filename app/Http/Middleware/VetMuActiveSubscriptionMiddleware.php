<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VetMuActiveSubscriptionMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $clinic = $request->attributes->get('vetClinic');

        if (!$clinic || $clinic->isReadOnly()) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Masa aktif paket klinik telah habis (Mode Read-Only). Perpanjang langganan untuk melanjutkan transaksi.',
                ], 403);
            }

            return redirect()->route('vetmu.subscription.index')
                ->with('error', 'Masa aktif paket klinik Anda telah berakhir (Mode Read-Only). Silakan perpanjang ke paket Premium untuk menambah atau mengubah data.');
        }

        return $next($request);
    }
}
