<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipment', function (Blueprint $table) {
            $table->string('retire_reason', 30)->nullable()->after('retired_at');
        });

        DB::table('equipment')->whereNotNull('retired_at')->update(['retire_reason' => 'manual']);
    }

    public function down(): void
    {
        Schema::table('equipment', function (Blueprint $table) {
            $table->dropColumn('retire_reason');
        });
    }
};
