<?php

namespace App\Http\Controllers\Internal\Admin;

use App\Http\Controllers\Controller;
use App\Mail\TemplatePreview;
use App\Models\AuditLog;
use App\Models\AuditLog as Log;
use App\Models\EmailTemplate;
use App\Models\Setting;
use App\Models\User;
use App\Support\AuditAccess;
use App\Support\EmailTemplates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/** Administration : modèles d'e-mails, paramètres généraux, journal d'audit. */
class SettingsController extends Controller
{
    public function templates(): Response
    {
        EmailTemplates::sync();
        $defaults = EmailTemplates::defaults();

        return Inertia::render('interne/admin/Gabarits', [
            'templates' => EmailTemplate::query()->orderBy('name')->get()->map(fn (EmailTemplate $t) => [
                'id' => $t->id, 'key' => $t->key, 'name' => $t->name, 'subject' => $t->subject, 'body' => $t->body, 'variables' => $t->variables ?? [],
                'modified' => isset($defaults[$t->key]) && ($t->subject !== $defaults[$t->key]['subject'] || $t->body !== $defaults[$t->key]['body']),
            ]),
        ]);
    }

    public function updateTemplate(Request $request, EmailTemplate $template): RedirectResponse
    {
        if ($request->boolean('reset')) {
            $default = EmailTemplates::defaults()[$template->key] ?? abort(404);
            $template->update(['subject' => $default['subject'], 'body' => $default['body']]);
            AuditLog::record('gabarit.reinitialisation', $template, "Modèle d'e-mail « {$template->name} » rétabli par défaut");

            return back()->with('success', 'Modèle rétabli dans sa version par défaut.');
        }
        $data = $this->validatedTemplate($request, $template);
        $template->update($data);
        AuditLog::record('gabarit.modification', $template, "Modèle d'e-mail « {$template->name} » modifié");

        return back()->with('success', 'Modèle d\'e-mail enregistré.');
    }

    /** Aperçu du texte en cours de saisie, avec des données fictives. */
    public function previewTemplate(Request $request, EmailTemplate $template): JsonResponse
    {
        $mail = $this->sample($this->validatedTemplate($request, $template));

        return response()->json(['subject' => $mail->previewSubject, 'html' => (string) $mail->render()]);
    }

    /** Envoi d'essai à sa propre adresse, tout de suite : il vérifie aussi la configuration SMTP. */
    public function testTemplate(Request $request, EmailTemplate $template): RedirectResponse
    {
        $mail = $this->sample($this->validatedTemplate($request, $template));
        $to = $request->user()->email;
        try {
            Mail::to($to)->sendNow($mail);
        } catch (TransportExceptionInterface $e) {
            report($e);

            return back()->with('error', 'L\'envoi a échoué : '.Str::limit($e->getMessage(), 200));
        }

        return back()->with('success', in_array(config('mail.default'), ['log', 'array'], true)
            ? 'Aucun e-mail n\'est parti : la plateforme les écrit dans storage/logs (MAIL_MAILER='.config('mail.default').').'
            : "E-mail d'essai envoyé à ".(config('mail.always_to') ?: $to).'.');
    }

    private function sample(array $data): TemplatePreview
    {
        $rendered = (new EmailTemplate($data))->render(EmailTemplates::SAMPLE);

        return new TemplatePreview($rendered['subject'], $rendered['body']);
    }

    /** @return array{subject: string, body: string} */
    private function validatedTemplate(Request $request, EmailTemplate $template): array
    {
        $data = $request->validate(['subject' => ['required', 'string', 'max:255'], 'body' => ['required', 'string', 'max:10000']]);

        // Une variable inconnue resterait vide dans l'e-mail : on la refuse.
        preg_match_all('/\{\{\s*([a-z_]+)\s*\}\}/', $data['subject'].' '.$data['body'], $matches);
        if ($unknown = array_diff(array_unique($matches[1]), $template->variables ?? [])) {
            throw ValidationException::withMessages(['body' => 'Variable(s) inconnue(s) pour ce modèle : '.implode(', ', $unknown).'.']);
        }

        return $data;
    }

    public function settings(): Response
    {
        return Inertia::render('interne/admin/Parametres', [
            'settings' => collect(Setting::DEFAULTS)->map(fn ($default, $key) => ['key' => $key, 'label' => Setting::LABELS[$key], 'value' => Setting::get($key), 'default' => $default])->values(),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'poids_preselection' => ['required', 'numeric', 'min:0', 'max:100'],
            'poids_epreuves' => ['required', 'numeric', 'min:0', 'max:100'],
            'seuil_preselection' => ['required', 'numeric', 'min:0', 'max:100'],
            'seuil_ecart' => ['required', 'numeric', 'min:1', 'max:100'],
            'duree_conservation_mois' => ['required', 'integer', 'min:1', 'max:120'],
            'taille_max_fichier_mo' => ['required', 'integer', 'min:1', 'max:20'],
            'delai_relance_jours' => ['required', 'integer', 'min:1', 'max:60'],
            'version_consentement' => ['required', 'string', 'max:20'],
        ]);
        if (abs($data['poids_preselection'] + $data['poids_epreuves'] - 100) > 0.001) {
            return back()->withErrors(['poids_epreuves' => 'Les deux poids doivent faire 100 % au total.']);
        }
        $changed = [];
        foreach ($data as $key => $value) {
            if ((string) Setting::get($key) !== (string) $value) {
                $changed[$key] = ['avant' => Setting::get($key), 'apres' => $value];
                Setting::put($key, $value);
            }
        }
        if ($changed) {
            AuditLog::record('parametres.modification', null, 'Paramètres généraux modifiés', $changed);
        }

        return back()->with('success', 'Paramètres enregistrés.');
    }

    public function audit(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'action' => ['nullable', 'string', 'max:60'], 'user_id' => ['nullable', 'integer'],
            'du' => ['nullable', 'date'], 'au' => ['nullable', 'date'],
        ]);

        $user = $request->user();

        // La recherche ne porte que sur les descriptions lisibles : sinon elle révélerait le contenu des lignes masquées.
        $logs = Log::query()
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w->where('actor', 'like', "%{$term}%")
                ->orWhere(fn ($d) => AuditAccess::readable($d->where('description', 'like', "%{$term}%"), $user))))
            ->when($filters['action'] ?? null, fn ($q, $a) => $q->where('action', 'like', $a.'%'))
            ->when($filters['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($filters['du'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', $d))
            ->when($filters['au'] ?? null, fn ($q, $d) => $q->where('created_at', '<', date('Y-m-d', strtotime($d.' +1 day'))))
            ->latest('id')->paginate(50)->withQueryString();
        $readable = AuditAccess::readable(Log::query()->whereIn('id', $logs->pluck('id')), $user)->pluck('id')->flip();

        return Inertia::render('interne/admin/Audit', [
            'logs' => $logs->through(fn (Log $l) => [
                'id' => $l->id, 'at' => $l->created_at?->format('d/m/Y H:i:s'), 'actor' => $l->actor, 'action' => $l->action, 'ip' => $l->ip,
                'masked' => ! $readable->has($l->id),
                'description' => $readable->has($l->id) ? $l->description : null,
                'properties' => $readable->has($l->id) ? $l->properties : null,
            ]),
            'families' => Log::query()->selectRaw('distinct action')->orderBy('action')->pluck('action')->map(fn ($a) => explode('.', $a)[0])->unique()->values(),
            'users' => User::query()->orderBy('name')->get(['id', 'name']),
            'filters' => (object) array_filter($filters),
        ]);
    }
}
