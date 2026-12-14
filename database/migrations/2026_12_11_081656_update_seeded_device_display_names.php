<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('devices')
            ->where('code', 'lampu-aula-2')
            ->where('name', 'Lampu Panggung')
            ->update(['name' => 'Lampu LED Panggung']);

        DB::table('devices')
            ->where('code', 'ac-aula-1')
            ->where('name', 'AC Aula')
            ->update(['name' => 'Kipas Aula']);
    }

    public function down(): void
    {
        DB::table('devices')
            ->where('code', 'lampu-aula-2')
            ->where('name', 'Lampu LED Panggung')
            ->update(['name' => 'Lampu Panggung']);

        DB::table('devices')
            ->where('code', 'ac-aula-1')
            ->where('name', 'Kipas Aula')
            ->update(['name' => 'AC Aula']);
    }
};
