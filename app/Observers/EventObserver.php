<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Event;
use Illuminate\Support\Facades\Cache;

class EventObserver
{
    public function saved(Event $event): void
    {
        $this->bumpCacheVersion();
    }

    public function deleted(Event $event): void
    {
        $this->bumpCacheVersion();
    }

    private function bumpCacheVersion(): void
    {
        if (! Cache::has('events:cache:version')) {
            Cache::forever('events:cache:version', 1);
        }

        Cache::increment('events:cache:version');
    }
}
