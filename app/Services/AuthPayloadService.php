<?php

namespace App\Services;

use App\Models\User;

/**
 * "Who is signed in" — the user, their school, roles, the schools a proprietor can switch
 * between, and whether the school is billing-locked. One place builds it so that /auth/me
 * and /auth/login return exactly the same thing; the login response can then carry it
 * and the app does not need a second request straight after logging in.
 */
class AuthPayloadService
{
    public function forUser(User $user): array
    {
        $user->load('school');

        $isProprietor = $user->hasRole('proprietor');

        $accessibleSchools = $isProprietor
            ? $user->accessibleSchools()
                ->select('schools.id', 'schools.name', 'schools.is_active')
                ->orderBy('schools.name')
                ->get()
            : collect();

        $billingReasons = ['trial_expired', 'subscription_expired'];
        $billingLocked = $user->school_id
            && ($isProprietor || $user->hasRole('principal'))
            && $user->school?->is_active === false
            && in_array($user->school?->deactivation_reason, $billingReasons, true);

        return [
            'user' => $user->only(['id', 'name', 'email', 'phone', 'school_id', 'status']),
            'school' => $user->school,
            'roles' => $user->getRoleNames(),
            'accessible_schools' => $accessibleSchools,
            'billing_locked' => (bool) $billingLocked,
        ];
    }
}
