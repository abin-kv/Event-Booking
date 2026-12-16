<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\Waitlist\JoinWaitlistDTO;
use App\Enums\EventStatus;
use App\Enums\WaitlistStatus;
use App\Mail\WaitlistSpotAvailableMail;
use App\Models\Event;
use App\Models\User;
use App\Models\WaitlistEntry;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class WaitlistService
{
    public function join(User $user, Event $event, JoinWaitlistDTO $dto): WaitlistEntry
    {
        if ($event->status !== EventStatus::Published) {
            throw ValidationException::withMessages([
                'event' => ['Waitlist is only available for published events.'],
            ]);
        }

        if ($event->date->isPast()) {
            throw ValidationException::withMessages([
                'event' => ['Cannot join waitlist for an event that has already started.'],
            ]);
        }

        if ($event->available_seats >= $dto->seatsRequested) {
            throw ValidationException::withMessages([
                'seats_requested' => ["Seats are currently available ({$event->available_seats} remaining). Book directly instead of joining the waitlist."],
            ]);
        }

        try {
            $entry = DB::transaction(function () use ($user, $event, $dto): WaitlistEntry {
                $existing = WaitlistEntry::where('event_id', $event->id)
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->first();

                if ($existing instanceof WaitlistEntry) {
                    if (in_array($existing->status, [WaitlistStatus::Waiting, WaitlistStatus::Notified], true)) {
                        throw ValidationException::withMessages([
                            'event' => ['You are already on the waitlist for this event.'],
                        ]);
                    }

                    // Re-joining after an earlier cancellation or conversion places the user at the back of the queue
                    $existing->seats_requested = $dto->seatsRequested;
                    $existing->status = WaitlistStatus::Waiting;
                    $existing->notified_at = null;
                    $existing->created_at = CarbonImmutable::now();
                    $existing->save();

                    return $existing;
                }

                return WaitlistEntry::create([
                    'event_id' => $event->id,
                    'user_id' => $user->id,
                    'seats_requested' => $dto->seatsRequested,
                    'status' => WaitlistStatus::Waiting,
                ]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'event' => ['You are already on the waitlist for this event.'],
            ]);
        }

        $entry->load('event');

        return $entry;
    }

    public function leave(WaitlistEntry $entry): void
    {
        if (! in_array($entry->status, [WaitlistStatus::Waiting, WaitlistStatus::Notified], true)) {
            throw ValidationException::withMessages([
                'waitlist' => ["Waitlist entry cannot be cancelled from '{$entry->status->value}' status."],
            ]);
        }

        $entry->status = WaitlistStatus::Cancelled;
        $entry->save();
    }

    public function notifyNextEligible(Event $event): int
    {
        $freshEvent = $event->fresh();

        if (! $freshEvent instanceof Event || $freshEvent->available_seats <= 0 || $freshEvent->date->isPast()) {
            return 0;
        }

        $remainingSeats = $freshEvent->available_seats;
        $notifiedCount = 0;

        $candidates = WaitlistEntry::where('event_id', $freshEvent->id)
            ->where('status', WaitlistStatus::Waiting)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        foreach ($candidates as $candidate) {
            if ($remainingSeats <= 0) {
                break;
            }

            if ($candidate->seats_requested > $remainingSeats) {
                continue;
            }

            $wasNotified = DB::transaction(function () use ($candidate): bool {
                $locked = WaitlistEntry::whereKey($candidate->id)
                    ->lockForUpdate()
                    ->first();

                if (! $locked instanceof WaitlistEntry || $locked->status !== WaitlistStatus::Waiting) {
                    return false;
                }

                $locked->status = WaitlistStatus::Notified;
                $locked->notified_at = CarbonImmutable::now();
                $locked->save();

                $locked->load(['user', 'event']);

                Mail::to($locked->user->email)
                    ->queue((new WaitlistSpotAvailableMail($locked))->afterCommit());

                return true;
            }, 3);

            if ($wasNotified) {
                $remainingSeats -= $candidate->seats_requested;
                $notifiedCount++;
            }
        }

        return $notifiedCount;
    }

    public function markConverted(User $user, Event $event): void
    {
        WaitlistEntry::where('event_id', $event->id)
            ->where('user_id', $user->id)
            ->whereIn('status', [WaitlistStatus::Waiting, WaitlistStatus::Notified])
            ->update(['status' => WaitlistStatus::Converted]);
    }
}
