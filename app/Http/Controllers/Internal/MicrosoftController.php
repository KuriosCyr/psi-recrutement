<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\MicrosoftLogin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/** Connexion du personnel par Microsoft Entra ID. Aucun compte n'est créé automatiquement. */
class MicrosoftController extends Controller
{
    public function redirect(): SymfonyRedirect
    {
        return MicrosoftLogin::enabled() ? Socialite::driver('microsoft')->redirect() : $this->unavailable();
    }

    private function unavailable(): RedirectResponse
    {
        return redirect()->route('login')->with('status', 'La connexion Microsoft n\'est pas configurée. Utilisez votre adresse e-mail.');
    }

    public function callback(Request $request): RedirectResponse
    {
        if (! MicrosoftLogin::enabled()) {
            return $this->unavailable();
        }
        try {
            $microsoft = Socialite::driver('microsoft')->user();
        } catch (Throwable) {
            return redirect()->route('login')->with('status', 'La connexion Microsoft a échoué. Réessayez.');
        }

        $email = mb_strtolower((string) $microsoft->getEmail());
        $user = User::query()->where('microsoft_id', $microsoft->getId())->first()
            ?? ($email !== '' ? User::query()->where('email', $email)->first() : null);

        if (! $user || ! $user->is_active) {
            return redirect()->route('login')->with('status', 'Aucun compte actif n\'est associé à cette adresse Microsoft. Contactez l\'administrateur.');
        }

        $user->forceFill([
            'microsoft_id' => $microsoft->getId(),
            'last_login_at' => now(),
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        AuditLog::record('connexion.microsoft', $user, "Connexion Microsoft de {$user->name}");

        return redirect()->intended(route('dashboard'));
    }
}
