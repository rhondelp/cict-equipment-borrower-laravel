<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipment', function (Blueprint $table) {
            $table->string('brand', 100)->nullable()->after('unit');
            $table->string('model', 100)->nullable()->after('brand');
            $table->text('serial_numbers')->nullable()->after('model');
            $table->text('property_numbers')->nullable()->after('serial_numbers');
            $table->text('specifications')->nullable()->after('property_numbers');
            $table->date('date_acquired')->nullable()->after('specifications');
            $table->decimal('acquisition_cost', 12, 2)->nullable()->after('date_acquired');
            $table->text('notes')->nullable()->after('acquisition_cost');
        });
    }

    public function down(): void
    {
        Schema::table('equipment', function (Blueprint $table) {
            $table->dropColumn([
                'brand', 'model', 'serial_numbers', 'property_numbers',
                'specifications', 'date_acquired', 'acquisition_cost', 'notes',
            ]);
        });
    }
};
