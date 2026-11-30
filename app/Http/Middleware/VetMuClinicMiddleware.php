<?php

namespace App\Http\Middleware;

use App\Models\VetMu\VetClinic;
use App\Models\VetMu\VetClinicUser;
use App\Services\VetMu\SubscriptionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VetMuClinicMiddleware
{
    public function __construct(
        protected SubscriptionService $subscriptionService
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (!$user) {
            return redirect()->route('vetmu.login');
        }

        $memberships = VetClinicUser::with('clinic.plan')
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->whereHas('clinic', fn ($q) => $q->whereNull('deleted_at'))
            ->get();

        if ($memberships->isEmpty()) {
            return redirect()->route('vetmu.register')
                ->with('info', 'Akun Anda belum terhubung dengan klinik VetMu. Daftarkan klinik atau hubungi Owner Klinik Anda.');
        }

        $activeClinicId = session('active_vetmu_clinic_id');
        $membership = $activeClinicId
            ? $memberships->firstWhere('clinic_id', (int) $activeClinicId)
            : null;

        if (!$membership) {
            $membership = $memberships->first();
            session(['active_vetmu_clinic_id' => $membership->clinic_id]);
        }

        /** @var VetClinic $clinic */
        $clinic = $this->subscriptionService->syncClinicExpiration($membership->clinic);

        if (!$clinic->is_active || $clinic->subscription_status === VetClinic::STATUS_SUSPENDED) {
            abort(403, 'Klinik Anda sedang dinonaktifkan sementara oleh Administrator KucingMu.');
        }

        $request->attributes->set('vetClinic', $clinic);
        $request->attributes->set('vetMembership', $membership);
        $request->attributes->set('vetMemberships', $memberships);

        view()->share('vetClinic', $clinic);
        view()->share('vetMembership', $membership);
        view()->share('vetMemberships', $memberships);

        return $next($request);
    }
}
