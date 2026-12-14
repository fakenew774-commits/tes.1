<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('devices', 'state_confirmed_at')) {
            Schema::table('devices', function (Blueprint $table) {
                $table->timestamp('state_confirmed_at')->nullable()->after('is_on');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('devices', 'state_confirmed_at')) {
            Schema::table('devices', function (Blueprint $table) {
                $table->dropColumn('state_confirmed_at');
            });
        }
    }
};
