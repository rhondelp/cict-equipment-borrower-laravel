<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipment', function (Blueprint $table) {
            $table->foreignId('replaced_by_id')->nullable()->after('retire_reason')->constrained('equipment')->nullOnDelete();
            $table->timestamp('replaced_at')->nullable()->after('replaced_by_id');
            $table->string('replacement_reason', 500)->nullable()->after('replaced_at');
        });
    }

    public function down(): void
    {
        Schema::table('equipment', function (Blueprint $table) {
            $table->dropConstrainedForeignId('replaced_by_id');
            $table->dropColumn(['replaced_at', 'replacement_reason']);
        });
    }
};
