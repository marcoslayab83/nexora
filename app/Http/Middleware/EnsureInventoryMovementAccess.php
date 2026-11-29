<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureInventoryMovementAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->is_active || ! $user->canAccessInventoryMovements()) {
            abort(403, 'No tienes permisos para acceder a los movimientos de inventario.');
        }

        return $next($request);
    }
}
