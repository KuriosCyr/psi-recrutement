<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        $user = Auth::guard('web')->user();
        $candidate = Auth::guard('candidate')->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user ? [
                    ...$user->toArray(),
                    'role' => $user->role->value,
                    'role_label' => $user->role->label(),
                    'can' => [
                        'admin' => $user->isAdmin(),
                        'audit' => $user->can('audit'),
                        'hr' => $user->isHr(),
                        'drh' => $user->isDrh(),
                        'requests' => $user->isHr() || $user->role->value === 'manager',
                        'committee' => $user->committeeMemberships()->exists(),
                    ],
                ] : null,
                'candidate' => $candidate ? [
                    'id' => $candidate->id,
                    'first_name' => $candidate->first_name,
                    'last_name' => $candidate->last_name,
                    'email' => $candidate->email,
                    'verified' => $candidate->hasVerifiedEmail(),
                ] : null,
            ],
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
