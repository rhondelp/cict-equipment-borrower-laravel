<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['item_requests', 'borrow_transactions'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->string('batch_code', 20)->nullable()->after('id')->index();
            });
        }
    }

    public function down(): void
    {
        foreach (['item_requests', 'borrow_transactions'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropIndex(['batch_code']);
                $table->dropColumn('batch_code');
            });
        }
    }
};
