<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EventStatus;
use App\Observers\EventObserver;
use Carbon\CarbonImmutable;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $organiser_id
 * @property string $title
 * @property string $venue
 * @property CarbonImmutable $date
 * @property int $total_seats
 * @property int $available_seats
 * @property string $price
 * @property string|null $poster_path
 * @property EventStatus $status
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[ObservedBy([EventObserver::class])]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'organiser_id',
        'title',
        'venue',
        'date',
        'total_seats',
        'available_seats',
        'price',
        'poster_path',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'immutable_datetime',
            'total_seats' => 'integer',
            'available_seats' => 'integer',
            'price' => 'decimal:2',
            'status' => EventStatus::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function organiser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organiser_id');
    }

    public function isPublished(): bool
    {
        return $this->status === EventStatus::Published;
    }
}
