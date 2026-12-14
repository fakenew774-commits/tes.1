<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_commands', function (Blueprint $table) {
            $table->timestamp('sent_at')->nullable()->after('status');
            $table->timestamp('acknowledged_at')->nullable()->after('sent_at');
            $table->text('failure_reason')->nullable()->after('acknowledged_at');
        });

        DB::table('device_commands')
            ->where('status', 'sent')
            ->whereNull('sent_at')
            ->update(['sent_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('device_commands', function (Blueprint $table) {
            $table->dropColumn(['sent_at', 'acknowledged_at', 'failure_reason']);
        });
    }
};
