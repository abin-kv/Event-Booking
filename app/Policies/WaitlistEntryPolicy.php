<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\WaitlistEntry;

class WaitlistEntryPolicy
{
    public function create(User $user): bool
    {
        return $user->isAttendee();
    }

    public function delete(User $user, WaitlistEntry $waitlistEntry): bool
    {
        return $waitlistEntry->user_id === $user->id;
    }
}
