<?php

namespace App\Providers;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use SocialiteProviders\Manager\SocialiteWasCalled;
use SocialiteProviders\Microsoft\MicrosoftExtendSocialite;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureGates();
        $this->configureRateLimiting();
        $this->configureMail();

        Event::listen(SocialiteWasCalled::class, [MicrosoftExtendSocialite::class, 'handle']);
    }

    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // Toutes les écritures passent par des données validées (Form Requests).
        Model::unguard();

        DB::prohibitDestructiveCommands(app()->isProduction());

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(10)->mixedCase()->numbers()->uncompromised()
            : null,
        );
    }

    /** MAIL_ALWAYS_TO : pendant les essais, aucun e-mail ne parvient aux vrais destinataires. */
    public function configureMail(): void
    {
        if ($address = config('mail.always_to')) {
            Mail::alwaysTo($address);
        }
    }

    /** Droits généraux par rôle. Les droits par objet sont dans app/Policies. */
    protected function configureGates(): void
    {
        Gate::define('admin', fn (User $user) => $user->isAdmin());
        Gate::define('hr', fn (User $user) => $user->isHr());
        Gate::define('audit', fn (User $user) => $user->isAdmin() || $user->isDrh());
        Gate::define('drh', fn (User $user) => $user->isDrh());
    }

    protected function configureRateLimiting(): void
    {
        $perIp = fn (int $perMinute) => fn (Request $request) => Limit::perMinute($perMinute)->by($request->ip());

        RateLimiter::for('candidat-inscription', $perIp(5));
        RateLimiter::for('candidat-connexion', fn (Request $request) => Limit::perMinute(5)->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()));
        RateLimiter::for('candidature', $perIp(6));
        RateLimiter::for('televersement', $perIp(30));
        RateLimiter::for('alertes', $perIp(5));
        // QCM : limite par lien personnel. Des candidats réunis dans une même salle partagent la même adresse IP.
        RateLimiter::for('qcm', fn (Request $request) => [
            Limit::perMinute(60)->by('qcm|'.$request->route('token')),
            Limit::perMinute(3000)->by('qcm-ip|'.$request->ip()),
        ]);
    }
}
