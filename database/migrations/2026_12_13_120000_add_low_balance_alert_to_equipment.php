<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipment', function (Blueprint $table) {
            $table->unsignedInteger('low_balance_threshold')->nullable()->after('unit');
            $table->timestamp('low_balance_alerted_at')->nullable()->after('low_balance_threshold');
        });
    }

    public function down(): void
    {
        Schema::table('equipment', function (Blueprint $table) {
            $table->dropColumn(['low_balance_threshold', 'low_balance_alerted_at']);
        });
    }
};
