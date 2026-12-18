<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\BookingStatus;
use App\Enums\ReportStatus;
use App\Models\Booking;
use App\Models\SalesReport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Writes every confirmed booking of an event to a CSV. Bookings are read with chunkById so memory
 * stays flat however many there are.
 */
class GenerateSalesReport implements ShouldQueue
{
    use Queueable;

    public const int CHUNK_SIZE = 500;

    public const array HEADER = [
        'reference', 'confirmed_at', 'customer_name', 'customer_email', 'seats', 'total_amount',
    ];

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60];

    public int $timeout = 300;

    public function __construct(
        public readonly SalesReport $report,
        public readonly int $chunkSize = self::CHUNK_SIZE,
    ) {}

    public function handle(): void
    {
        $this->report->update(['status' => ReportStatus::Processing]);

        $csv = fopen('php://temp', 'w+');

        if ($csv === false) {
            throw new RuntimeException('Unable to open a temporary stream for the report.');
        }

        $this->writeRow($csv, self::HEADER);
        $rows = 0;

        Booking::query()
            ->where('event_id', $this->report->event_id)
            ->where('status', BookingStatus::Confirmed)
            ->with('user:id,name,email')
            ->chunkById($this->chunkSize, function (Collection $bookings) use ($csv, &$rows): void {
                foreach ($bookings as $booking) {
                    $this->writeRow($csv, [
                        $booking->reference,
                        $booking->confirmed_at?->toIso8601String() ?? '',
                        $booking->user->name,
                        $booking->user->email,
                        $booking->seats,
                        $booking->total_amount,
                    ]);
                    $rows++;
                }
            });

        $path = "reports/sales-event-{$this->report->event_id}-{$this->report->id}.csv";

        rewind($csv);
        Storage::disk(SalesReport::DISK)->writeStream($path, $csv);
        fclose($csv);

        $this->report->update([
            'status' => ReportStatus::Completed,
            'path' => $path,
            'row_count' => $rows,
            'completed_at' => now(),
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        $this->report->update(['status' => ReportStatus::Failed]);
    }

    /**
     * Write one row. Customer names are user input, so a cell a spreadsheet would run as a formula
     * is prefixed with a quote to make it plain text.
     *
     * @param  resource  $csv
     * @param  list<int|string>  $cells
     */
    private function writeRow($csv, array $cells): void
    {
        $safe = array_map(
            static fn (int|string $cell): int|string => is_string($cell) && preg_match('/^[=+\-@\t\r]/', $cell) === 1
                ? "'".$cell
                : $cell,
            $cells,
        );

        fputcsv($csv, $safe, escape: '');
    }
}
