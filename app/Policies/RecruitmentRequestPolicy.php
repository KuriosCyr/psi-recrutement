<?php

namespace App\Policies;

use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Models\RecruitmentRequest;
use App\Models\User;

class RecruitmentRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isHr() || $user->role === Role::Manager;
    }

    public function view(User $user, RecruitmentRequest $request): bool
    {
        return $user->isHr() || $request->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    /** Seul l'auteur modifie, et seulement un brouillon ou une demande rejetée. */
    public function update(User $user, RecruitmentRequest $request): bool
    {
        return $request->user_id === $user->id
            && in_array($request->status, [RequestStatus::Brouillon, RequestStatus::Rejetee], true);
    }

    /** Un DRH ne se prononce pas sur sa propre demande : un autre DRH doit le faire. */
    public function decide(User $user, RecruitmentRequest $request): bool
    {
        return $user->isDrh() && $request->user_id !== $user->id && $request->status === RequestStatus::Soumise;
    }

    public function convert(User $user, RecruitmentRequest $request): bool
    {
        return $user->isHr() && $request->status === RequestStatus::Validee && $request->posting()->doesntExist();
    }
}
