<?php

namespace App\Http\Controllers\Candidate;

use App\Http\Controllers\Controller;
use App\Http\Requests\Candidate\RegisterRequest;
use App\Models\AuditLog;
use App\Models\Candidate;
use App\Models\Setting;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Inscription, connexion, vérification d'e-mail et mot de passe des candidats (guard « candidate »). */
class AuthController extends Controller
{
    public function showRegister(): Response
    {
        return Inertia::render('candidat/Inscription');
    }

    public function register(RegisterRequest $request): RedirectResponse
    {
        $candidate = Candidate::query()->create([
            ...$request->safe()->except(['consent']),
            'consent_at' => now(),
            'consent_version' => Setting::get('version_consentement'),
        ]);

        event(new Registered($candidate));
        Auth::guard('candidate')->login($candidate);
        $request->session()->regenerate();
        AuditLog::record('candidat.inscription', $candidate, 'Création d\'un compte candidat avec consentement');

        return redirect()->route('candidat.verification.avis');
    }

    public function showLogin(Request $request): Response
    {
        return Inertia::render('candidat/Connexion', ['status' => $request->session()->get('status')]);
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);
        $credentials['email'] = mb_strtolower($credentials['email']);

        if (! Auth::guard('candidate')->attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }
        $request->session()->regenerate();

        return redirect()->intended(route('candidat.tableau'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('candidate')->logout();
        $request->session()->regenerateToken();

        return redirect()->route('carrieres.index');
    }

    public function verificationNotice(Request $request): Response|RedirectResponse
    {
        return $request->user('candidate')->hasVerifiedEmail()
            ? redirect()->route('candidat.tableau')
            : Inertia::render('candidat/VerifierEmail', ['status' => $request->session()->get('status')]);
    }

    public function resendVerification(Request $request): RedirectResponse
    {
        $candidate = $request->user('candidate');
        if (! $candidate->hasVerifiedEmail()) {
            $candidate->sendEmailVerificationNotification();
        }

        return back()->with('status', 'Un nouveau lien de confirmation vient d\'être envoyé.');
    }

    /** Lien signé reçu par e-mail. Fonctionne même si le candidat l'ouvre dans un autre navigateur. */
    public function verify(Request $request, int $id, string $hash): RedirectResponse
    {
        $candidate = Candidate::query()->findOrFail($id);
        abort_unless(hash_equals(sha1($candidate->getEmailForVerification()), $hash), 403);

        if (! $candidate->hasVerifiedEmail()) {
            $candidate->markEmailAsVerified();
            event(new Verified($candidate));
        }

        return Auth::guard('candidate')->id() === $candidate->id
            ? redirect()->route('candidat.tableau')->with('success', 'Votre adresse e-mail est confirmée.')
            : redirect()->route('candidat.connexion')->with('status', 'Votre adresse e-mail est confirmée. Vous pouvez vous connecter.');
    }

    public function showForgot(Request $request): Response
    {
        return Inertia::render('candidat/MotDePasseOublie', ['status' => $request->session()->get('status')]);
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);
        Password::broker('candidates')->sendResetLink(['email' => mb_strtolower($request->string('email'))]);

        // Même réponse que le compte existe ou non : on ne révèle pas qui est inscrit.
        return back()->with('status', __('passwords.sent'));
    }

    public function showReset(Request $request, string $token): Response
    {
        return Inertia::render('candidat/Reinitialiser', ['token' => $token, 'email' => $request->query('email', '')]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::broker('candidates')->reset(
            [...$data, 'email' => mb_strtolower($data['email']), 'password_confirmation' => $request->input('password_confirmation')],
            function (Candidate $candidate, string $password) {
                $candidate->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                event(new PasswordReset($candidate));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }

        return redirect()->route('candidat.connexion')->with('status', __('passwords.reset'));
    }
}
