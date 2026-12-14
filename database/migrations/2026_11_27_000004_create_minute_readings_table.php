<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Rata-rata per menit: jauh lebih kecil daripada data mentah 2 detik
        Schema::create('minute_readings', function (Blueprint $table) {
            $table->id();
            $table->string('device_code', 50);
            $table->dateTime('minute_at');
            $table->decimal('avg_power', 10, 2);
            $table->decimal('max_power', 10, 2);
            $table->decimal('avg_voltage', 6, 2);
            $table->decimal('energy_kwh', 12, 4);
            $table->unique(['device_code', 'minute_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('minute_readings');
    }
};
