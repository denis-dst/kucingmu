<?php

namespace App\Http\Middleware;

use App\Models\AppSetting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VetMuEnabledMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!AppSetting::isEnabled('vetmu_enabled', true)) {
            abort(404);
        }

        return $next($request);
    }
}
