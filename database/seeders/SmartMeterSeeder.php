<?php

namespace Database\Seeders;

use App\Models\Device;
use App\Models\Setting;
use Illuminate\Database\Seeder;

class SmartMeterSeeder extends Seeder
{
    public function run(): void
    {
        $devices = [
            ['code' => 'jaringan-aula-1', 'name' => 'Jaringan & Server', 'type' => 'jaringan', 'priority' => 1],
            ['code' => 'lampu-aula-1', 'name' => 'Lampu Utama Aula', 'type' => 'lampu', 'priority' => 2],
            ['code' => 'lampu-aula-2', 'name' => 'Lampu LED Panggung', 'type' => 'lampu', 'priority' => 2],
            ['code' => 'ac-aula-1', 'name' => 'Kipas Aula', 'type' => 'ac', 'priority' => 3],
            ['code' => 'stop-kontak-1', 'name' => 'Stop Kontak Umum', 'type' => 'stop_kontak', 'priority' => 3],
        ];

        foreach ($devices as $device) {
            Device::firstOrCreate(['code' => $device['code']], $device);
        }

        $settings = [
            'contract_power_w' => '1000',
            'overvoltage_v' => '235',
            'undervoltage_v' => '190',
            'tarif_per_kwh' => '1444.70',
            'warn_pct' => '80',
            'shed_p3_pct' => '90',
            'shed_p2_pct' => '100',
            'restore_pct' => '75',
            'protection_state' => 'normal',
        ];

        foreach ($settings as $key => $value) {
            Setting::firstOrCreate(['key' => $key], ['value' => $value]);
        }
    }
}
