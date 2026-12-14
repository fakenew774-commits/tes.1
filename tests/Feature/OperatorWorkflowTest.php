<?php

namespace Tests\Feature;

use App\Models\Device;
use App\Models\DeviceCommand;
use App\Models\EnergyReading;
use App\Models\ProtectionEvent;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\SmartMeterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OperatorWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_supervisor_routes_are_limited_to_supervisors(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->get(route('supervisor.index'))
            ->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'supervisor']))
            ->get(route('supervisor.index'))
            ->assertOk();
    }

    public function test_supervisor_page_uses_local_assets_and_accessible_controls(): void
    {
        $supervisor = User::factory()->create(['role' => 'supervisor']);
        $device = Device::create([
            'code' => 'lampu-aula',
            'name' => 'Lampu Aula',
            'type' => 'lampu',
            'priority' => 2,
            'is_on' => true,
        ]);

        $this->actingAs($supervisor)
            ->withSession(['status' => 'Pengaturan berhasil disimpan.'])
            ->get(route('supervisor.index'))
            ->assertOk()
            ->assertSee('href="#main-content"', false)
            ->assertSee('<h1 id="page-title"', false)
            ->assertSee('data-icon="back"', false)
            ->assertSee('data-icon="logout"', false)
            ->assertSee('data-icon="save"', false)
            ->assertSee('rel="stylesheet"', false)
            ->assertDontSee('cdn.tailwindcss.com')
            ->assertSee('role="status" aria-live="polite"', false)
            ->assertSee('for="priority-'.$device->id.'"', false)
            ->assertSee('id="priority-'.$device->id.'"', false)
            ->assertSee('min="100"', false)
            ->assertSee('max="100000"', false);

        $this->actingAs($supervisor)
            ->get(route('operator.index'))
            ->assertOk()
            ->assertSee('data-icon="settings"', false)
            ->assertSee('data-icon="logout"', false);
    }

    public function test_operator_dashboard_exposes_data_health_and_accessible_trend(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)
            ->get(route('operator.index'))
            ->assertOk()
            ->assertSee('meter-health', false)
            ->assertSee('role="progressbar"', false)
            ->assertSee('id="power-chart"', false)
            ->assertSee('aria-label="Legenda tren daya"', false)
            ->assertSee('data-icon="logout"', false)
            ->assertDontSee('cdn.tailwindcss.com');
    }

    public function test_dashboards_display_corrected_device_labels_without_changing_device_types(): void
    {
        $this->seed(SmartMeterSeeder::class);
        $operator = User::factory()->create(['role' => 'operator']);
        $supervisor = User::factory()->create(['role' => 'supervisor']);

        $this->actingAs($operator)
            ->getJson(route('operator.status'))
            ->assertOk()
            ->assertJsonFragment([
                'name' => 'Kipas Aula',
                'type' => 'ac',
                'display_type' => 'Kipas',
            ])
            ->assertJsonFragment([
                'name' => 'Lampu LED Panggung',
                'type' => 'lampu',
                'display_type' => 'Lampu LED',
            ]);

        $this->assertDatabaseHas('devices', [
            'code' => 'ac-aula-1',
            'name' => 'Kipas Aula',
            'type' => 'ac',
        ]);
        $this->assertDatabaseHas('devices', [
            'code' => 'lampu-aula-2',
            'name' => 'Lampu LED Panggung',
            'type' => 'lampu',
        ]);

        $this->actingAs($supervisor)
            ->get(route('supervisor.index'))
            ->assertOk()
            ->assertSee('Kipas Aula')
            ->assertSee('Lampu LED Panggung')
            ->assertDontSee('AC Aula')
            ->assertDontSee('Lampu Panggung');
    }

    public function test_technician_can_reset_protection_but_cannot_control_devices(): void
    {
        $technician = User::factory()->create(['role' => 'teknisi']);
        $device = Device::create([
            'code' => 'lampu-aula',
            'name' => 'Lampu Aula',
            'type' => 'lampu',
            'priority' => 2,
            'is_on' => true,
        ]);

        $this->actingAs($technician)
            ->postJson(route('operator.command', $device), ['action' => 'off'])
            ->assertForbidden();

        $this->actingAs($technician)
            ->postJson(route('operator.reset'), ['inspection_confirmed' => true])
            ->assertStatus(409);
    }

    public function test_technician_dashboard_includes_diagnostics_and_reset_confirmation(): void
    {
        $technician = User::factory()->create(['role' => 'teknisi']);

        $this->actingAs($technician)
            ->get(route('operator.index'))
            ->assertOk()
            ->assertSee('id="technician-tools"', false)
            ->assertSee('id="technician-health"', false)
            ->assertSee('id="technician-events"', false)
            ->assertSee('<dialog id="reset-dialog"', false)
            ->assertSee('id="inspection-confirmed"', false)
            ->assertSee('id="confirm-reset"', false)
            ->assertSee('data-icon="shield-reset"', false)
            ->assertSee('data-icon="shield-check"', false)
            ->assertSee('data-icon="cancel"', false);
    }

    public function test_technician_status_includes_protection_history_and_reset_readiness(): void
    {
        $technician = User::factory()->create(['name' => 'Teknisi Aula', 'role' => 'teknisi']);
        Setting::create(['key' => 'protection_state', 'value' => 'latched']);
        EnergyReading::create([
            'device_id' => 'meter01',
            'voltage' => 220,
            'current' => 1,
            'power' => 220,
            'energy_kwh' => 10,
            'recorded_at' => now(),
        ]);
        ProtectionEvent::create([
            'event_type' => 'TRIP',
            'message' => 'Tegangan di luar batas.',
        ]);

        $this->actingAs($technician)
            ->getJson(route('operator.status'))
            ->assertOk()
            ->assertJsonPath('protection_reset.eligible', true)
            ->assertJsonPath('protection_events.0.event_type', 'TRIP')
            ->assertJsonPath('protection_events.0.reset_by', null);
    }

    public function test_technician_cannot_reset_protection_without_confirming_physical_inspection(): void
    {
        $technician = User::factory()->create(['role' => 'teknisi']);
        Setting::create(['key' => 'protection_state', 'value' => 'latched']);
        EnergyReading::create([
            'device_id' => 'meter01',
            'voltage' => 220,
            'current' => 1,
            'power' => 220,
            'energy_kwh' => 10,
            'recorded_at' => now(),
        ]);

        $this->actingAs($technician)
            ->postJson(route('operator.reset'), ['inspection_confirmed' => false])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['inspection_confirmed']);

        $this->assertDatabaseHas('settings', ['key' => 'protection_state', 'value' => 'latched']);
    }

    public function test_operator_is_forbidden_from_resetting_protection(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)
            ->postJson(route('operator.reset'), ['inspection_confirmed' => true])
            ->assertForbidden();
    }

    public function test_technician_can_reset_protection_after_confirmation_and_fresh_normal_reading(): void
    {
        $technician = User::factory()->create(['name' => 'Teknisi Aula', 'role' => 'teknisi']);
        Setting::create(['key' => 'protection_state', 'value' => 'latched']);
        EnergyReading::create([
            'device_id' => 'meter01',
            'voltage' => 220,
            'current' => 1,
            'power' => 220,
            'energy_kwh' => 10,
            'recorded_at' => now(),
        ]);
        ProtectionEvent::create([
            'event_type' => 'TRIP',
            'message' => 'Tegangan sebelumnya di luar batas.',
        ]);

        $this->actingAs($technician)
            ->postJson(route('operator.reset'), ['inspection_confirmed' => true])
            ->assertOk()
            ->assertJsonPath('message', 'Proteksi berhasil direset.');

        $this->assertDatabaseHas('settings', ['key' => 'protection_state', 'value' => 'normal']);
        $this->assertDatabaseHas('protection_events', [
            'reset_by' => $technician->id,
        ]);
        $this->assertDatabaseHas('alerts', [
            'category' => 'PROTEKSI',
            'message' => 'Proteksi direset oleh Teknisi Aula. Beban dapat dinyalakan kembali.',
        ]);
        $this->assertNotNull(ProtectionEvent::query()->value('reset_at'));
    }

    public function test_command_is_queued_without_claiming_device_state_changed(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $device = Device::create([
            'code' => 'lampu-aula',
            'name' => 'Lampu Aula',
            'type' => 'lampu',
            'priority' => 2,
            'is_on' => true,
        ]);

        $this->actingAs($operator)
            ->postJson(route('operator.command', $device), ['action' => 'off'])
            ->assertAccepted()
            ->assertJsonPath('command.status', 'pending');

        $this->assertTrue($device->fresh()->is_on);
        $this->assertDatabaseHas('device_commands', [
            'device_id' => $device->id,
            'action' => 'off',
            'status' => 'pending',
        ]);
    }

    public function test_simulated_live_telemetry_and_control_command_meet_pre_iot_acceptance(): void
    {
        $this->travelTo(now());

        config(['smart_meter.telemetry_stale_after_seconds' => 10]);
        $operator = User::factory()->create(['role' => 'operator']);
        $device = Device::create([
            'code' => 'lampu-aula',
            'name' => 'Lampu Aula',
            'type' => 'lampu',
            'priority' => 2,
            'is_on' => true,
        ]);
        Setting::create(['key' => 'contract_power_w', 'value' => '1000']);
        Setting::create(['key' => 'tarif_per_kwh', 'value' => '1000']);
        EnergyReading::create([
            'device_id' => 'meter01',
            'voltage' => 220,
            'current' => 2.045,
            'power' => 450,
            'energy_kwh' => 2.5,
            'recorded_at' => now(),
        ]);

        $this->actingAs($operator)
            ->getJson(route('operator.status'))
            ->assertOk()
            ->assertJsonPath('telemetry.status', 'live')
            ->assertJsonPath('level', 'aman')
            ->assertJsonPath('power_w', 450)
            ->assertJsonPath('percent', 45)
            ->assertJsonPath('voltage', 220)
            ->assertJsonPath('energy_kwh', 2.5)
            ->assertJsonPath('cost', 2500);

        $this->postJson(route('operator.command', $device), ['action' => 'off'])
            ->assertAccepted()
            ->assertJsonPath('command.status', 'pending');

        $this->assertDatabaseHas('device_commands', [
            'device_id' => $device->id,
            'action' => 'off',
            'status' => 'pending',
        ]);
        $this->assertTrue($device->fresh()->is_on);

        $this->getJson(route('operator.status'))
            ->assertOk()
            ->assertJsonPath('devices.0.command.status', 'pending');
    }

    public function test_duplicate_command_is_rejected_while_previous_command_is_unconfirmed(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $device = Device::create([
            'code' => 'lampu-aula',
            'name' => 'Lampu Aula',
            'type' => 'lampu',
            'priority' => 2,
            'is_on' => true,
        ]);
        DeviceCommand::create([
            'device_id' => $device->id,
            'action' => 'off',
            'status' => 'sent',
        ]);

        $this->actingAs($operator)
            ->postJson(route('operator.command', $device), ['action' => 'off'])
            ->assertStatus(409);
    }

    public function test_timed_out_command_is_visible_and_blocks_new_control_until_reconciled(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $device = Device::create([
            'code' => 'lampu-aula',
            'name' => 'Lampu Aula',
            'type' => 'lampu',
            'priority' => 2,
            'is_on' => true,
        ]);
        DeviceCommand::create([
            'device_id' => $device->id,
            'action' => 'off',
            'status' => 'timed_out',
            'failure_reason' => 'Kondisi fisik belum diketahui.',
            'sent_at' => now()->subSeconds(20),
        ]);

        $this->actingAs($operator)
            ->getJson(route('operator.status'))
            ->assertOk()
            ->assertJsonPath('devices.0.command.status', 'timed_out')
            ->assertJsonPath('devices.0.command.failure_reason', 'Kondisi fisik belum diketahui.');

        $this->postJson(route('operator.command', $device), ['action' => 'off'])
            ->assertStatus(409)
            ->assertJsonPath(
                'message',
                'Konfirmasi perangkat terlambat. Kondisi fisik belum diketahui; periksa perangkat sebelum mengirim perintah baru.'
            );

        $this->assertTrue($device->fresh()->is_on);
    }

    public function test_confirmed_command_allows_a_followup_command_without_premature_state_change(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $device = Device::create([
            'code' => 'lampu-aula',
            'name' => 'Lampu Aula',
            'type' => 'lampu',
            'priority' => 2,
            'is_on' => false,
        ]);
        DeviceCommand::create([
            'device_id' => $device->id,
            'action' => 'off',
            'status' => 'confirmed',
            'sent_at' => now()->subMinute(),
            'acknowledged_at' => now(),
        ]);

        $this->actingAs($operator)
            ->postJson(route('operator.command', $device), ['action' => 'on'])
            ->assertAccepted()
            ->assertJsonPath('command.status', 'pending');

        $this->assertFalse($device->fresh()->is_on);
    }

    public function test_status_does_not_report_safe_when_no_meter_reading_exists(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)
            ->getJson(route('operator.status'))
            ->assertOk()
            ->assertJsonPath('telemetry.status', 'unavailable')
            ->assertJsonPath('level', 'unavailable')
            ->assertJsonPath('power_w', null)
            ->assertJsonPath('percent', null);
    }

    public function test_status_marks_old_meter_readings_as_stale(): void
    {
        config(['smart_meter.telemetry_stale_after_seconds' => 10]);
        $operator = User::factory()->create(['role' => 'operator']);
        EnergyReading::create([
            'device_id' => 'meter01',
            'voltage' => 220,
            'current' => 1,
            'power' => 220,
            'energy_kwh' => 10,
            'recorded_at' => now()->subSeconds(30),
        ]);

        $this->actingAs($operator)
            ->getJson(route('operator.status'))
            ->assertOk()
            ->assertJsonPath('telemetry.status', 'stale');
    }

    public function test_status_exposes_the_latest_failed_command_for_a_device(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $device = Device::create([
            'code' => 'lampu-aula',
            'name' => 'Lampu Aula',
            'type' => 'lampu',
            'priority' => 2,
            'is_on' => true,
        ]);
        DeviceCommand::create([
            'device_id' => $device->id,
            'action' => 'off',
            'status' => 'failed',
        ]);

        $this->actingAs($operator)
            ->getJson(route('operator.status'))
            ->assertOk()
            ->assertJsonPath('devices.0.command.status', 'failed');
    }

    public function test_status_does_not_present_unconfirmed_seed_state_as_physical_state(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        Device::create([
            'code' => 'lampu-belum-konfirmasi',
            'name' => 'Lampu Belum Konfirmasi',
            'type' => 'lampu',
            'priority' => 2,
            'is_on' => true,
        ]);
        Device::create([
            'code' => 'lampu-terkonfirmasi',
            'name' => 'Lampu Terkonfirmasi',
            'type' => 'lampu',
            'priority' => 2,
            'is_on' => false,
            'state_confirmed_at' => now(),
        ]);

        $this->actingAs($operator)
            ->getJson(route('operator.status'))
            ->assertOk()
            ->assertJsonPath('devices.0.is_on', null)
            ->assertJsonPath('devices.0.state_confirmed', false)
            ->assertJsonPath('devices.1.is_on', false)
            ->assertJsonPath('devices.1.state_confirmed', true);
    }

    public function test_history_returns_minute_average_and_configured_thresholds(): void
    {
        $this->travelTo(now()->startOfMinute()->addSeconds(30));
        $operator = User::factory()->create(['role' => 'operator']);
        Setting::create(['key' => 'contract_power_w', 'value' => '1000']);
        Setting::create(['key' => 'warn_pct', 'value' => '80']);
        Setting::create(['key' => 'shed_p3_pct', 'value' => '90']);
        Setting::create(['key' => 'shed_p2_pct', 'value' => '100']);

        foreach ([200, 300] as $power) {
            EnergyReading::create([
                'device_id' => 'meter01',
                'voltage' => 220,
                'current' => 1,
                'power' => $power,
                'energy_kwh' => 2.5,
                'recorded_at' => now(),
            ]);
        }

        $this->actingAs($operator)
            ->getJson(route('operator.history'))
            ->assertOk()
            ->assertJsonPath('points.0.power_w', 250)
            ->assertJsonPath('thresholds.warn_w', 800)
            ->assertJsonPath('thresholds.shed_p3_w', 900)
            ->assertJsonPath('thresholds.shed_p2_w', 1000)
            ->assertJsonPath('range_minutes', 15);
    }

    public function test_protection_cannot_be_reset_from_stale_meter_data(): void
    {
        config(['smart_meter.telemetry_stale_after_seconds' => 10]);
        $technician = User::factory()->create(['role' => 'teknisi']);
        Setting::create(['key' => 'protection_state', 'value' => 'latched']);
        EnergyReading::create([
            'device_id' => 'meter01',
            'voltage' => 220,
            'current' => 1,
            'power' => 220,
            'energy_kwh' => 10,
            'recorded_at' => now()->subSeconds(30),
        ]);

        $this->actingAs($technician)
            ->getJson(route('operator.status'))
            ->assertOk()
            ->assertJsonPath('protection_reset.eligible', false)
            ->assertJsonPath(
                'protection_reset.reason',
                'Data meter terlambat atau kedaluwarsa. Reset tetap terkunci sampai data terbaru diterima.',
            );

        $this->actingAs($technician)
            ->postJson(route('operator.reset'), ['inspection_confirmed' => true])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Pembacaan meter sudah kedaluwarsa. Tunggu data terbaru sebelum mereset proteksi.');

        $this->assertSame('latched', Setting::val('protection_state'));
    }

    public function test_protection_reset_remains_blocked_when_fresh_voltage_is_outside_limits(): void
    {
        $technician = User::factory()->create(['role' => 'teknisi']);
        Setting::create(['key' => 'protection_state', 'value' => 'latched']);
        EnergyReading::create([
            'device_id' => 'meter01',
            'voltage' => 250,
            'current' => 1,
            'power' => 220,
            'energy_kwh' => 10,
            'recorded_at' => now(),
        ]);

        $this->actingAs($technician)
            ->getJson(route('operator.status'))
            ->assertOk()
            ->assertJsonPath('protection_reset.eligible', false)
            ->assertJsonPath(
                'protection_reset.reason',
                'Tegangan 250 V berada di luar batas 190–235 V. Periksa sumber gangguan terlebih dahulu.',
            );

        $this->postJson(route('operator.reset'), ['inspection_confirmed' => true])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Tegangan belum normal (250 V). Periksa instalasi dulu.');

        $this->assertDatabaseHas('settings', ['key' => 'protection_state', 'value' => 'latched']);
    }

    public function test_supervisor_field_validation_is_associated_with_its_input(): void
    {
        $supervisor = User::factory()->create(['role' => 'supervisor']);

        $response = $this->from(route('supervisor.index'))
            ->actingAs($supervisor)
            ->followingRedirects()
            ->post(route('supervisor.settings'), [
                'contract_power_w' => 50,
                'tarif_per_kwh' => 1444.70,
                'overvoltage_v' => 235,
                'undervoltage_v' => 190,
                'warn_pct' => 80,
                'shed_p3_pct' => 90,
                'shed_p2_pct' => 100,
                'restore_pct' => 75,
            ]);

        $response->assertOk()
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('aria-describedby="contract_power_w-hint contract_power_w-error"', false)
            ->assertSee('id="contract_power_w-error"', false)
            ->assertSee('Batas daya kontrak (W) minimal 100.', false);
    }

    public function test_legacy_dashboard_url_redirects_to_the_operator_dashboard(): void
    {
        $this->get('/dashboard')
            ->assertRedirect(route('operator.index'));
    }

    public function test_supervisor_settings_are_saved_together_with_worker_refresh_timing(): void
    {
        $supervisor = User::factory()->create(['role' => 'supervisor']);
        $settings = [
            'contract_power_w' => '1000',
            'tarif_per_kwh' => '1444.70',
            'overvoltage_v' => '235',
            'undervoltage_v' => '190',
            'warn_pct' => '80',
            'shed_p3_pct' => '90',
            'shed_p2_pct' => '100',
            'restore_pct' => '75',
        ];

        $response = $this->from(route('supervisor.index'))
            ->actingAs($supervisor)
            ->post(route('supervisor.settings'), $settings);

        $response->assertRedirect(route('supervisor.index'))
            ->assertSessionHas(
                'status',
                'Pengaturan tersimpan. Mitigasi menerapkan nilai pada siklus berikutnya (sekitar 1 detik); batas tegangan diperbarui saat cache subscriber 30 detik kedaluwarsa dan telemetri berikutnya diproses.',
            );
        $this->assertDatabaseCount('settings', 8);
        foreach ($settings as $key => $value) {
            $this->assertDatabaseHas('settings', ['key' => $key, 'value' => $value]);
        }
    }

    public function test_supervisor_settings_roll_back_when_one_write_fails(): void
    {
        $supervisor = User::factory()->create(['role' => 'supervisor']);
        DB::unprepared(
            "CREATE TRIGGER abort_partial_settings_save BEFORE INSERT ON settings
             WHEN NEW.key = 'shed_p3_pct'
             BEGIN SELECT RAISE(ABORT, 'simulated settings failure'); END;",
        );

        $this->actingAs($supervisor)
            ->post(route('supervisor.settings'), [
                'contract_power_w' => '1000',
                'tarif_per_kwh' => '1444.70',
                'overvoltage_v' => '235',
                'undervoltage_v' => '190',
                'warn_pct' => '80',
                'shed_p3_pct' => '90',
                'shed_p2_pct' => '100',
                'restore_pct' => '75',
            ])
            ->assertInternalServerError();

        $this->assertDatabaseCount('settings', 0);
    }
}
