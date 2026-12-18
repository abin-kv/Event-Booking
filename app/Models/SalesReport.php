<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReportStatus;
use Carbon\CarbonImmutable;
use Database\Factories\SalesReportFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $event_id
 * @property int $requested_by
 * @property ReportStatus $status
 * @property string|null $path
 * @property int|null $row_count
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Event $event
 */
class SalesReport extends Model
{
    /** @use HasFactory<SalesReportFactory> */
    use HasFactory;

    /**
     * Private disk the CSV files live on. They hold customer emails, so they are never public.
     */
    public const string DISK = 'local';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'event_id',
        'requested_by',
        'status',
        'path',
        'row_count',
        'completed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ReportStatus::class,
            'row_count' => 'integer',
            'completed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function isReady(): bool
    {
        return $this->status === ReportStatus::Completed && $this->path !== null;
    }
}
