<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('devices') && ! Schema::hasColumn('devices', 'priority')) {
            Schema::table('devices', function (Blueprint $table) {
                $table->unsignedTinyInteger('priority')->default(3)->after('type');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('devices') && Schema::hasColumn('devices', 'priority')) {
            Schema::table('devices', function (Blueprint $table) {
                $table->dropColumn('priority');
            });
        }
    }
};
