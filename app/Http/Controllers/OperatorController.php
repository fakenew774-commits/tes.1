<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Models\Device;
use App\Models\DeviceCommand;
use App\Models\EnergyReading;
use App\Models\MitigationAction;
use App\Models\ProtectionEvent;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OperatorController extends Controller
{
    public function index(): View
    {
        return view('operator.index');
    }

    /** Data untuk layar operator, diambil setiap 2 detik. */
    public function status(Request $request): JsonResponse
    {
        $latest = $this->latestPerDevice();
        $staleAfter = (int) config('smart_meter.telemetry_stale_after_seconds', 10);
        $latestReading = $latest->sortByDesc('recorded_at')->first();
        $lastReceivedAt = $latestReading?->recorded_at;
        $telemetryStatus = match (true) {
            $latest->isEmpty() => 'unavailable',
            $latest->contains(fn (EnergyReading $reading) => ! $this->isFresh($reading, $staleAfter)) => 'stale',
            default => 'live',
        };
        $ageSeconds = $lastReceivedAt
            ? (int) $lastReceivedAt->diffInSeconds(now())
            : null;

        $totalPower = (float) $latest->sum('power');
        $avgVoltage = $latest->count() ? (float) $latest->avg('voltage') : 0.0;
        $energy = (float) $latest->sum('energy_kwh');
        $contract = (float) Setting::val('contract_power_w', 1000);
        $percent = $contract > 0 ? (int) round($totalPower / $contract * 100) : 0;
        $protectionState = Setting::val('protection_state', 'normal');
        $overvoltage = (float) Setting::val('overvoltage_v', 235);
        $undervoltage = (float) Setting::val('undervoltage_v', 190);
        $resetEligibility = $this->protectionResetEligibility(
            $latest,
            $telemetryStatus,
            $protectionState,
            $avgVoltage,
            $undervoltage,
            $overvoltage,
        );

        $level = $telemetryStatus !== 'live'
            ? ($telemetryStatus === 'stale' ? 'stale' : 'unavailable')
            : match (true) {
                $percent >= (float) Setting::val('shed_p2_pct', 100) => 'kritis',
                $percent >= (float) Setting::val('shed_p3_pct', 90) => 'puncak',
                $percent >= (float) Setting::val('warn_pct', 80) => 'waspada',
                default => 'aman',
            };

        $deviceRecords = Device::orderBy('priority')->orderBy('id')->get();
        $latestCommandIds = DeviceCommand::query()
            ->selectRaw('MAX(id)')
            ->whereIn('device_id', $deviceRecords->pluck('id'))
            ->groupBy('device_id');
        $latestCommands = DeviceCommand::query()
            ->whereIn('id', $latestCommandIds)
            ->get()
            ->keyBy('device_id');

        $devices = $deviceRecords->map(fn (Device $d) => [
            'id' => $d->id,
            'name' => $d->name,
            'type' => $d->type,
            'display_type' => match ($d->code) {
                'ac-aula-1' => 'Kipas',
                'lampu-aula-2' => 'Lampu LED',
                default => $d->type,
            },
            'priority' => $d->priority,
            'is_on' => $d->state_confirmed_at ? (bool) $d->is_on : null,
            'state_confirmed' => $d->state_confirmed_at !== null,
            'state_confirmed_at' => $d->state_confirmed_at?->toIso8601String(),
            'command' => $latestCommands->has($d->id)
                ? $this->commandPayload($latestCommands->get($d->id))
                : null,
        ]);

        $countdowns = MitigationAction::where('status', 'countdown')
            ->with('device')
            ->orderBy('due_at')
            ->get()
            ->map(fn (MitigationAction $m) => [
                'id' => $m->id,
                'device' => $m->device->name ?? '-',
                'seconds' => (int) max(0, now()->diffInSeconds($m->due_at, false)),
            ]);

        $alerts = Alert::latest()->limit(15)->get()->map(fn (Alert $a) => [
            'id' => $a->id,
            'category' => $a->category,
            'level' => $a->level,
            'message' => $a->message,
            'time' => $a->created_at->format('H:i:s'),
        ]);
        $protectionEvents = $request->user()?->role === 'teknisi'
            ? ProtectionEvent::with('resetBy')->latest()->limit(10)->get()->map(fn (ProtectionEvent $event) => [
                'event_type' => $event->event_type,
                'message' => $event->message,
                'created_at' => $event->created_at?->toIso8601String(),
                'reset_at' => $event->reset_at?->toIso8601String(),
                'reset_by' => $event->resetBy?->name,
            ])->values()
            : collect();

        return response()->json([
            'role' => $request->user()->role ?? null,
            'level' => $level,
            'telemetry' => [
                'status' => $telemetryStatus,
                'age_seconds' => $ageSeconds,
                'last_received_at' => $lastReceivedAt?->toIso8601String(),
            ],
            'percent' => $latest->isEmpty() ? null : $percent,
            'power_w' => $latest->isEmpty() ? null : (int) round($totalPower),
            'contract_w' => (int) $contract,
            'voltage' => $latest->isEmpty() ? null : round($avgVoltage, 1),
            'energy_kwh' => $latest->isEmpty() ? null : round($energy, 2),
            'cost' => $latest->isEmpty()
                ? null
                : (int) round($energy * (float) Setting::val('tarif_per_kwh', 1444.70)),
            'protection' => $protectionState,
            'protection_reset' => $resetEligibility,
            'protection_events' => $protectionEvents,
            'devices' => $devices,
            'countdowns' => $countdowns,
            'alerts' => $alerts,
            'updated' => now()->format('H:i:s'),
        ]);
    }

    public function history(): JsonResponse
    {
        $now = now();
        $from = $now->copy()->subMinutes(15);
        $buckets = [];

        EnergyReading::query()
            ->whereBetween('recorded_at', [$from, $now])
            ->orderBy('recorded_at')
            ->get(['device_id', 'power', 'recorded_at'])
            ->each(function (EnergyReading $reading) use (&$buckets): void {
                $minute = $reading->recorded_at->copy()->startOfMinute()->toIso8601String();
                $deviceId = $reading->device_id;
                $buckets[$minute][$deviceId] ??= ['sum' => 0.0, 'count' => 0];
                $buckets[$minute][$deviceId]['sum'] += (float) $reading->power;
                $buckets[$minute][$deviceId]['count']++;
            });

        $points = collect($buckets)
            ->sortKeys()
            ->map(function (array $devices, string $minute): array {
                $power = collect($devices)->sum(
                    fn (array $reading): float => $reading['sum'] / $reading['count']
                );

                return [
                    'at' => $minute,
                    'power_w' => (int) round($power),
                ];
            })
            ->values();

        $contract = (float) Setting::val('contract_power_w', 1000);

        return response()->json([
            'points' => $points,
            'range_minutes' => 15,
            'thresholds' => [
                'warn_w' => (int) round($contract * (float) Setting::val('warn_pct', 80) / 100),
                'shed_p3_w' => (int) round($contract * (float) Setting::val('shed_p3_pct', 90) / 100),
                'shed_p2_w' => (int) round($contract * (float) Setting::val('shed_p2_pct', 100) / 100),
            ],
            'updated' => $now->toIso8601String(),
        ]);
    }

    public function command(Request $request, Device $device): JsonResponse
    {
        $data = $request->validate(['action' => 'required|in:on,off']);
        $user = $request->user();

        $activeCommand = $device->commands()
            ->whereIn('status', ['pending', 'sent', 'timed_out'])
            ->latest('id')
            ->first();

        if ($activeCommand?->status === 'timed_out') {
            return response()->json([
                'message' => 'Konfirmasi perangkat terlambat. Kondisi fisik belum diketahui; periksa perangkat sebelum mengirim perintah baru.',
            ], 409);
        }

        if ($activeCommand) {
            return response()->json([
                'message' => 'Perintah sebelumnya masih menunggu konfirmasi perangkat.',
            ], 409);
        }

        if ($data['action'] === 'on' && Setting::val('protection_state', 'normal') === 'latched') {
            return response()->json([
                'message' => 'Sistem proteksi terkunci. Beban belum bisa dinyalakan.',
            ], 409);
        }

        if ($data['action'] === 'off' && $device->priority === 1 && $user->role !== 'supervisor') {
            return response()->json([
                'message' => 'Beban wajib (P1) hanya bisa dimatikan oleh supervisor.',
            ], 403);
        }

        $command = DeviceCommand::create([
            'device_id' => $device->id,
            'action' => $data['action'],
            'status' => 'pending',
            'requested_by' => $user->id,
        ]);

        return response()->json([
            'message' => 'Perintah '.($data['action'] === 'on' ? 'menyalakan' : 'mematikan')
                .' '.$device->name.' dikirim; menunggu konfirmasi perangkat.',
            'command' => $this->commandPayload($command),
        ], 202);
    }

    public function cancelMitigation(Request $request, MitigationAction $mitigation): JsonResponse
    {
        if ($mitigation->status !== 'countdown') {
            return response()->json(['message' => 'Tindakan ini sudah tidak bisa dibatalkan.'], 409);
        }

        $mitigation->update(['status' => 'cancelled', 'cancelled_by' => $request->user()->id]);

        return response()->json(['message' => 'Pemutusan beban dibatalkan.']);
    }

    public function resetProtection(Request $request): JsonResponse
    {
        $request->validate(
            ['inspection_confirmed' => ['required', 'accepted']],
            ['inspection_confirmed.accepted' => 'Konfirmasi pemeriksaan instalasi sebelum mereset proteksi.'],
        );

        if (Setting::val('protection_state', 'normal') !== 'latched') {
            return response()->json(['message' => 'Sistem tidak dalam kondisi terkunci.'], 409);
        }

        $latest = $this->latestPerDevice();
        $staleAfter = (int) config('smart_meter.telemetry_stale_after_seconds', 10);
        if ($latest->isEmpty() || $latest->contains(
            fn (EnergyReading $reading) => ! $this->isFresh($reading, $staleAfter)
        )) {
            return response()->json([
                'message' => 'Pembacaan meter sudah kedaluwarsa. Tunggu data terbaru sebelum mereset proteksi.',
            ], 409);
        }

        $over = (float) Setting::val('overvoltage_v', 235);
        $under = (float) Setting::val('undervoltage_v', 190);
        $voltage = (float) $latest->avg('voltage');

        if ($voltage > $over || $voltage < $under) {
            return response()->json([
                'message' => 'Tegangan belum normal ('.round($voltage, 1).' V). Periksa instalasi dulu.',
            ], 409);
        }

        DB::transaction(function () use ($request): void {
            Setting::updateOrCreate(['key' => 'protection_state'], ['value' => 'normal']);
            ProtectionEvent::whereNull('reset_at')->update([
                'reset_by' => $request->user()->id,
                'reset_at' => now(),
            ]);
            Alert::create([
                'device_code' => 'SISTEM',
                'category' => 'PROTEKSI',
                'level' => 'info',
                'message' => 'Proteksi direset oleh '.$request->user()->name.'. Beban dapat dinyalakan kembali.',
            ]);
        });

        return response()->json(['message' => 'Proteksi berhasil direset.']);
    }

    private function protectionResetEligibility(
        Collection $latest,
        string $telemetryStatus,
        string $protectionState,
        float $voltage,
        float $undervoltage,
        float $overvoltage,
    ): array {
        if ($protectionState !== 'latched') {
            return ['eligible' => false, 'reason' => 'Proteksi tidak sedang terkunci.'];
        }

        if ($latest->isEmpty()) {
            return ['eligible' => false, 'reason' => 'Belum ada data meter. Tunggu telemetri sebelum melakukan reset.'];
        }

        if ($telemetryStatus !== 'live') {
            return ['eligible' => false, 'reason' => 'Data meter terlambat atau kedaluwarsa. Reset tetap terkunci sampai data terbaru diterima.'];
        }

        if ($voltage > $overvoltage || $voltage < $undervoltage) {
            return [
                'eligible' => false,
                'reason' => 'Tegangan '.round($voltage, 1).' V berada di luar batas '.$undervoltage.'–'.$overvoltage.' V. Periksa sumber gangguan terlebih dahulu.',
            ];
        }

        return [
            'eligible' => true,
            'reason' => 'Data meter terbaru dan tegangan normal. Reset hanya setelah pemeriksaan fisik instalasi selesai.',
        ];
    }

    private function latestPerDevice(): Collection
    {
        return EnergyReading::whereIn('id', EnergyReading::selectRaw('MAX(id)')->groupBy('device_id'))->get();
    }

    private function isFresh(EnergyReading $reading, int $staleAfter): bool
    {
        return $reading->recorded_at !== null
            && $reading->recorded_at->lessThanOrEqualTo(now())
            && $reading->recorded_at->diffInSeconds(now()) <= $staleAfter;
    }

    private function commandPayload(DeviceCommand $command): array
    {
        return [
            'id' => $command->id,
            'action' => $command->action,
            'status' => $command->status,
            'failure_reason' => $command->failure_reason,
            'sent_at' => $command->sent_at?->toIso8601String(),
            'acknowledged_at' => $command->acknowledged_at?->toIso8601String(),
        ];
    }
}
