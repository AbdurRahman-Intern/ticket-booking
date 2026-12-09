<?php

namespace App\Console\Commands;

use App\Models\BookingPassenger;
use App\Models\Passenger;
use Illuminate\Console\Command;

/** Data retention: removes passport details long after travel. */
class PurgePassportData extends Command
{
    protected $signature = 'aet:purge-passports {--months=24 : Keep data for this many months after travel}';

    protected $description = 'Delete passport numbers that are past the retention period';

    public function handle(): int
    {
        $cutoff = now()->subMonths(max(1, (int) $this->option('months')));
        $empty = ['passport_number' => null, 'passport_expiry' => null];

        $snapshots = BookingPassenger::whereHas('booking', fn ($q) => $q->where('departure_at', '<', $cutoff))->update($empty);
        $directory = Passenger::where('updated_at', '<', $cutoff)->update($empty);
        $this->info("Cleared {$snapshots} booking records and {$directory} passenger profiles.");

        return self::SUCCESS;
    }
}
