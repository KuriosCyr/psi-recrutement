<?php

namespace App\Http\Controllers\Internal\Admin;

use App\Enums\Role;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Gestion des comptes du personnel et de leurs rôles. Un compte ne se supprime pas : il se désactive. */
class UserController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('interne/admin/Utilisateurs', [
            'users' => User::query()->with('department:id,name')
                ->when($request->query('q'), fn ($q, $term) => $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")))
                ->when($request->query('role'), fn ($q, $role) => $q->where('role', $role))
                ->orderBy('name')->paginate(25)->withQueryString()
                ->through(fn (User $u) => [
                    'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role->value, 'role_label' => $u->role->label(),
                    'department_id' => $u->department_id, 'department' => $u->department?->name, 'job_title' => $u->job_title,
                    'is_active' => $u->is_active, 'microsoft' => $u->microsoft_id !== null, 'last_login_at' => $u->last_login_at?->format('d/m/Y H:i'),
                ]),
            'roles' => Role::options(),
            'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
            'filters' => $request->only(['q', 'role']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        // Mot de passe aléatoire : la personne se connecte par Microsoft ou choisit le sien par « mot de passe oublié ».
        $user = User::query()->create([...$data, 'password' => Str::password(32), 'email_verified_at' => now()]);
        Password::broker('users')->sendResetLink(['email' => $user->email]);
        AuditLog::record('utilisateur.creation', $user, "Compte créé pour {$user->name} ({$user->role->label()})");

        return back()->with('success', "Compte créé. Un e-mail a été envoyé à {$user->email} pour choisir son mot de passe.");
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);
        $me = $request->user();

        if ($user->is($me) && ($data['role'] !== Role::Admin->value || ! $data['is_active'])) {
            throw new BusinessRuleException('Vous ne pouvez pas retirer vos propres droits d\'administrateur ni désactiver votre compte.');
        }
        $changes = collect($data)->filter(fn ($v, $k) => ($user->{$k} instanceof \BackedEnum ? $user->{$k}->value : $user->{$k}) != $v)->keys()->all();
        $user->update($data);
        AuditLog::record('utilisateur.modification', $user, "Compte de {$user->name} modifié", ['champs' => $changes, 'role' => $user->role->value, 'actif' => $user->is_active]);

        return back()->with('success', 'Compte mis à jour.');
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'role' => ['required', Rule::enum(Role::class)],
            'department_id' => ['nullable', 'exists:departments,id'],
            'job_title' => ['nullable', 'string', 'max:150'],
            'is_active' => ['boolean'],
        ]);
        $data['is_active'] = (bool) ($data['is_active'] ?? true);

        return $data;
    }
}
