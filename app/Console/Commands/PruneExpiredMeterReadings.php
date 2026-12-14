<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

#[Signature('meter-readings:prune-expired')]
#[Description('Delete expired raw and minute meter readings')]
class PruneExpiredMeterReadings extends Command
{
    private const BATCH_SIZE = 1000;

    public function handle(): int
    {
        $rawRetentionDays = (int) config('smart_meter.raw_retention_days');
        $minuteRetentionDays = (int) config('smart_meter.minute_retention_days');

        if ($rawRetentionDays < 1 || $minuteRetentionDays < 1) {
            $this->error('Retensi raw dan agregat harus berupa jumlah hari lebih besar dari 0.');
            Log::error('Invalid smart meter retention configuration.', [
                'raw_retention_days' => $rawRetentionDays,
                'minute_retention_days' => $minuteRetentionDays,
            ]);

            return self::FAILURE;
        }

        $now = now('UTC');
        $rawCutoff = $now->copy()->subDays($rawRetentionDays);
        $minuteCutoff = $now->copy()->subDays($minuteRetentionDays);

        $rawDeleted = $this->deleteExpiredReadings('energy_readings', 'recorded_at', $rawCutoff);
        $minuteDeleted = $this->deleteExpiredReadings('minute_readings', 'minute_at', $minuteCutoff);

        Log::info('Expired meter readings pruned.', [
            'raw_retention_days' => $rawRetentionDays,
            'raw_cutoff_utc' => $rawCutoff->toIso8601String(),
            'raw_deleted' => $rawDeleted,
            'minute_retention_days' => $minuteRetentionDays,
            'minute_cutoff_utc' => $minuteCutoff->toIso8601String(),
            'minute_deleted' => $minuteDeleted,
        ]);

        $this->info("Removed {$rawDeleted} raw readings and {$minuteDeleted} minute readings.");

        return self::SUCCESS;
    }

    private function deleteExpiredReadings(string $table, string $timestampColumn, Carbon $cutoff): int
    {
        $deleted = 0;

        DB::table($table)
            ->select('id')
            ->where($timestampColumn, '<', $cutoff)
            ->chunkById(self::BATCH_SIZE, function (Collection $readings) use ($table, &$deleted): void {
                $deleted += DB::table($table)
                    ->whereIn('id', $readings->pluck('id'))
                    ->delete();
            }, 'id');

        return $deleted;
    }
}
