<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RedirectIfPendingApproval
{
    public function handle(Request $request, Closure $next)
    {
        // Ajouter cette vérification en premier
        if (Auth::check() && $request->is('admin*') && !Auth::user()->hasRole('supervisor')) {
            if (Auth::user()?->status === 'pending') {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('filament.admin.auth.login')
                    ->with(['warning' => __('messages.account_pending_approval')]);
            }
        }

        // Garde le reste du middleware inchangé
        if (Auth::check() && Auth::user()?->status === 'pending') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('filament.admin.auth.login')
                ->with(['warning' => __('messages.account_pending_approval')]);
        }

        // Comptes bannis ou rejetés : uniquement le dashboard (où BannedUserWidget
        // explique la situation) et la déconnexion. Tout le reste est bloqué.
        $user = Auth::user();
        if (
            $user
            && in_array($user->status, ['banned', 'rejected'], true)
            && !$user->hasRole('supervisor')
            && $request->is('admin*')
            && !$request->routeIs('filament.admin.pages.dashboard', 'filament.admin.auth.logout')
        ) {
            return redirect()->route('filament.admin.pages.dashboard');
        }

        return $next($request);
    }
}
