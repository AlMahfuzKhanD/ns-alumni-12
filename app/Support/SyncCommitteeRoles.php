<?php

namespace App\Support;

use App\Models\User;

class SyncCommitteeRoles
{
    public static function forUser(User $user): void
    {
        $member = $user->member;
        if (! $member) {
            return;
        }

        $assignments = $member->assignments()
            ->where('is_active', true)
            ->whereHas('committee', fn ($query) => $query->where('status', true)
                ->whereDate('start_date', '<=', today())
                ->where(fn ($query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', today())))
            ->with('committee')
            ->get();

        $wanted = [];
        foreach ($assignments as $assignment) {
            if ($assignment->committee->committee_type === 'advisor') {
                $wanted[] = 'Advisor';
            } else {
                $wanted[] = 'Committee Member';
                if (strcasecmp($assignment->designation, 'Treasurer') === 0) {
                    $wanted[] = 'Treasurer';
                }
            }
        }

        foreach (['Advisor', 'Committee Member', 'Treasurer'] as $role) {
            if (in_array($role, $wanted, true) && ! $user->hasRole($role)) {
                $user->assignRole($role);
            } elseif (! in_array($role, $wanted, true) && $user->hasRole($role)) {
                $user->removeRole($role);
            }
        }
    }
}
