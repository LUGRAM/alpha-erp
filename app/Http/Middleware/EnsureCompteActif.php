<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un compte désactivé pendant qu'il est connecté perd sa session à la requête suivante.
 */
class EnsureCompteActif
{
    public function handle(Request $request, Closure $next): Response
    {
        $utilisateur = $request->user();

        if ($utilisateur !== null && ! $utilisateur->actif) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort_if($request->expectsJson(), 401, 'Ce compte est désactivé.');

            return redirect()->route('login')->with('status', 'Ce compte a été désactivé par l\'administrateur.');
        }

        return $next($request);
    }
}
