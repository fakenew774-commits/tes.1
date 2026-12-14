<?php

namespace Tests\Feature;

use Database\Seeders\AccessSeeder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class SeederSafetyTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_adds_meter_defaults_without_creating_test_users(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('devices', ['code' => 'jaringan-aula-1']);
        $this->assertDatabaseHas('settings', ['key' => 'contract_power_w']);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_access_seeder_refuses_to_run_outside_local_environment(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('AccessSeeder hanya boleh dijalankan dengan APP_ENV=local.');

        (new AccessSeeder)->run();
    }
}
