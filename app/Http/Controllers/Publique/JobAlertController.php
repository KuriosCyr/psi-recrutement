<?php

namespace App\Http\Controllers\Publique;

use App\Enums\PostingType;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\JobAlert;
use App\Services\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Abonnement aux alertes e-mail par catégorie, avec double confirmation. */
class JobAlertController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'posting_type' => ['nullable', Rule::enum(PostingType::class)],
            'department_id' => ['nullable', 'exists:departments,id'],
        ]);
        $email = mb_strtolower($data['email']);
        $candidate = $request->user('candidate');
        $trusted = $candidate && $candidate->hasVerifiedEmail() && $candidate->email === $email;

        $alert = JobAlert::query()->firstOrCreate(
            ['email' => $email, 'posting_type' => $data['posting_type'] ?? null, 'department_id' => $data['department_id'] ?? null],
            ['token' => Str::random(48), 'candidate_id' => $trusted ? $candidate->id : null],
        );

        if ($trusted) {
            $alert->update(['confirmed_at' => $alert->confirmed_at ?? now()]);

            return back()->with('success', 'Votre alerte est enregistrée.');
        }
        if ($alert->confirmed_at === null) {
            $category = collect([$alert->posting_type?->label(), $alert->department_id ? Department::query()->find($alert->department_id)?->name : null])
                ->filter()->implode(' — ') ?: 'tous les avis';
            Notifier::send($email, 'alerte_confirmation', ['categorie' => $category, 'lien' => route('alertes.confirmer', $alert->token)]);
        }

        return back()->with('success', 'Un e-mail vient de vous être envoyé : ouvrez-le pour confirmer votre alerte.');
    }

    public function confirm(string $token): Response
    {
        $alert = JobAlert::query()->where('token', $token)->firstOrFail();
        $alert->update(['confirmed_at' => $alert->confirmed_at ?? now()]);

        return Inertia::render('public/Message', ['title' => 'Alerte confirmée', 'message' => 'Vous recevrez nos nouveaux avis par e-mail. Vous pourrez vous désabonner à tout moment.']);
    }

    public function unsubscribe(string $token): Response
    {
        JobAlert::query()->where('token', $token)->delete();

        return Inertia::render('public/Message', ['title' => 'Désabonnement enregistré', 'message' => 'Vous ne recevrez plus cette alerte.']);
    }
}
