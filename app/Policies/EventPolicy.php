<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Event;
use App\Models\User;

class EventPolicy
{
    public function create(User $user): bool
    {
        return $user->isOrganiser();
    }

    public function update(User $user, Event $event): bool
    {
        return $user->isOrganiser() && $event->organiser_id === $user->id;
    }

    public function publish(User $user, Event $event): bool
    {
        return $user->isOrganiser() && $event->organiser_id === $user->id;
    }

    public function uploadPoster(User $user, Event $event): bool
    {
        return $user->isOrganiser() && $event->organiser_id === $user->id;
    }
}
