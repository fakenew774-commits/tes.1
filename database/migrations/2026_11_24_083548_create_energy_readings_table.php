<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('energy_readings', function (Blueprint $table) {
            $table->id();
            $table->string('device_id', 50)->index();
            $table->decimal('voltage', 6, 2);
            $table->decimal('current', 8, 3);
            $table->decimal('power', 10, 2);
            $table->decimal('energy_kwh', 12, 3);
            $table->timestamp('recorded_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('energy_readings');
    }
};