<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Laisse passer seulement ceux qui ont le droit demandé. */
class EnsurePermission
{
    /** Refuse si la personne n’a pas ce droit. */
    public function handle(Request $request, Closure $next, string $permission): Response|JsonResponse
    {
        if (! $request->user()) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Authentification requise.'], 401)
                : redirect()->route('login');
        }

        $allowed = collect(explode('|', $permission))
            ->contains(fn (string $candidate) => $request->user()->hasPermission($candidate));

        if (! $allowed) {
            // Un droit coupé par le chef : on le dit clairement (lot D4).
            $cut = app(\App\Services\DelegatedRightsService::class)->isCut($request->user(), collect(explode('|', $permission)));
            $message = $cut ? \App\Services\DelegatedRightsService::CUT_MESSAGE : null;
            if ($request->hasSession()) {
                $request->session()->flash('error', 'Vous n’êtes pas autorisé à accéder à cette page.');
            }

            return $request->expectsJson()
                ? response()->json(['message' => $message ?? 'Action non autorisée.'], 403)
                : response()->view('errors.403', ['message' => $message ?? 'Vous n’êtes pas autorisé à accéder à cette page.'], 403);
        }

        return $next($request);
    }
}
