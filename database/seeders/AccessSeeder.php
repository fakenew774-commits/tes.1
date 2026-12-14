<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class AccessSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('AccessSeeder hanya boleh dijalankan dengan APP_ENV=local.');
        }

        $users = [
            ['email' => 'operator@uninus.test', 'name' => 'Operator', 'password' => 'operator12345', 'role' => 'operator'],
            ['email' => 'supervisor@uninus.test', 'name' => 'Supervisor', 'password' => 'supervisor12345', 'role' => 'supervisor'],
            ['email' => 'teknisi@uninus.test', 'name' => 'Teknisi', 'password' => 'teknisi12345', 'role' => 'teknisi'],
        ];
        foreach ($users as $u) {
            User::updateOrCreate(['email' => $u['email']], [
                'name' => $u['name'],
                'password' => Hash::make($u['password']),
                'role' => $u['role'],
            ]);
        }

        $this->call(SmartMeterSeeder::class);
    }
}
