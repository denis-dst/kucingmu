<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VetMuOwnerMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $membership = $request->attributes->get('vetMembership');

        if (!$membership || !$membership->isOwner()) {
            abort(403, 'Halaman ini hanya dapat diakses oleh Owner Klinik.');
        }

        return $next($request);
    }
}
