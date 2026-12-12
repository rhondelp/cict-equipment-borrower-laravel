<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('type', 10);
            $table->string('room', 50)->nullable();
            $table->foreignId('custodian_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('deactivated_at')->nullable();
            $table->timestamps();
        });

        $officeId = DB::table('locations')->insertGetId([
            'name' => 'CICT Office',
            'type' => 'office',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::table('equipment', function (Blueprint $table) {
            $table->foreignId('location_id')->nullable()->after('category')->constrained('locations')->restrictOnDelete();
        });
        DB::table('equipment')->update(['location_id' => $officeId]);
        Schema::table('equipment', function (Blueprint $table) {
            $table->unsignedBigInteger('location_id')->nullable(false)->change();
        });

        foreach (['borrow_transactions', 'item_requests'] as $snapshot) {
            Schema::table($snapshot, function (Blueprint $table) {
                $table->foreignId('location_id')->nullable()->after('equipment_id')->constrained('locations')->nullOnDelete();
            });
            DB::table($snapshot)->update([
                'location_id' => DB::raw('(select location_id from equipment where equipment.id = '.$snapshot.'.equipment_id)'),
            ]);
        }
    }

    public function down(): void
    {
        foreach (['item_requests', 'borrow_transactions', 'equipment'] as $owner) {
            Schema::table($owner, function (Blueprint $table) {
                $table->dropConstrainedForeignId('location_id');
            });
        }

        Schema::dropIfExists('locations');
    }
};
