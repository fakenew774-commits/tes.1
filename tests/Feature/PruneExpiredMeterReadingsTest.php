<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PruneExpiredMeterReadingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_prunes_expired_rows_in_batches_and_preserves_rows_at_the_retention_boundary(): void
    {
        $this->travelTo(now('UTC'));
        config([
            'smart_meter.raw_retention_days' => 30,
            'smart_meter.minute_retention_days' => 730,
        ]);

        $now = now('UTC');
        $rawExpiredAt = $now->copy()->subDays(31)->toDateTimeString();
        $rawBoundaryAt = $now->copy()->subDays(30)->toDateTimeString();
        $rawRows = [];

        for ($i = 0; $i < 1001; $i++) {
            $rawRows[] = [
                'device_id' => 'meter01',
                'voltage' => 220,
                'current' => 2,
                'power' => 440,
                'energy_kwh' => 1,
                'recorded_at' => $rawExpiredAt,
                'created_at' => $now->toDateTimeString(),
                'updated_at' => $now->toDateTimeString(),
            ];
        }

        foreach (array_chunk($rawRows, 100) as $batch) {
            DB::table('energy_readings')->insert($batch);
        }

        DB::table('energy_readings')->insert([
            'device_id' => 'meter01',
            'voltage' => 220,
            'current' => 2,
            'power' => 440,
            'energy_kwh' => 1,
            'recorded_at' => $rawBoundaryAt,
            'created_at' => $now->toDateTimeString(),
            'updated_at' => $now->toDateTimeString(),
        ]);

        $minuteExpiredBase = $now->copy()->subDays(731)->startOfMinute();
        $minuteRows = [];

        for ($i = 0; $i < 1001; $i++) {
            $minuteRows[] = [
                'device_code' => 'meter01',
                'minute_at' => $minuteExpiredBase->copy()->addMinutes($i)->toDateTimeString(),
                'avg_power' => 440,
                'max_power' => 450,
                'avg_voltage' => 220,
                'energy_kwh' => 1,
            ];
        }

        foreach (array_chunk($minuteRows, 100) as $batch) {
            DB::table('minute_readings')->insert($batch);
        }

        DB::table('minute_readings')->insert([
            'device_code' => 'meter01',
            'minute_at' => $now->copy()->subDays(730)->toDateTimeString(),
            'avg_power' => 440,
            'max_power' => 450,
            'avg_voltage' => 220,
            'energy_kwh' => 1,
        ]);

        $this->artisan('meter-readings:prune-expired')->assertExitCode(0);

        $this->assertDatabaseCount('energy_readings', 1);
        $this->assertDatabaseCount('minute_readings', 1);
        $this->assertDatabaseHas('energy_readings', ['recorded_at' => $rawBoundaryAt]);
        $this->assertDatabaseHas('minute_readings', [
            'minute_at' => $now->copy()->subDays(730)->toDateTimeString(),
        ]);
    }

    public function test_invalid_retention_configuration_prevents_all_deletions(): void
    {
        $this->travelTo(now('UTC'));
        config([
            'smart_meter.raw_retention_days' => 30,
            'smart_meter.minute_retention_days' => 0,
        ]);

        $now = now('UTC');
        $rawId = DB::table('energy_readings')->insertGetId([
            'device_id' => 'meter01',
            'voltage' => 220,
            'current' => 2,
            'power' => 440,
            'energy_kwh' => 1,
            'recorded_at' => $now->copy()->subDays(31)->toDateTimeString(),
            'created_at' => $now->toDateTimeString(),
            'updated_at' => $now->toDateTimeString(),
        ]);
        $minuteId = DB::table('minute_readings')->insertGetId([
            'device_code' => 'meter01',
            'minute_at' => $now->copy()->subDays(731)->toDateTimeString(),
            'avg_power' => 440,
            'max_power' => 450,
            'avg_voltage' => 220,
            'energy_kwh' => 1,
        ]);

        $this->artisan('meter-readings:prune-expired')->assertExitCode(1);

        $this->assertDatabaseHas('energy_readings', ['id' => $rawId]);
        $this->assertDatabaseHas('minute_readings', ['id' => $minuteId]);
    }
}
