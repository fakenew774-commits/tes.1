<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mitigation_actions', function (Blueprint $table) {
            $table->foreignId('device_command_id')
                ->nullable()
                ->after('stage')
                ->constrained('device_commands')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('mitigation_actions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('device_command_id');
        });
    }
};
