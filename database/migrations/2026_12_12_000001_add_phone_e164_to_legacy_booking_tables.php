<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Widen legacy contact fields without narrowing the cars address TEXT
     * column or changing its already-wide email column.
     */
    public function up(): void
    {
        foreach (['hotels_bookings', 'tours_bookings'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->unsignedSmallInteger('phone_country_code')->change();
                $table->string('phone', 32)->change();
                $table->string('email', 225)->change();
                $table->string('address', 500)->change();
                $table->string('country', 100)->change();
                $table->string('phone_e164', 32)->nullable();
            });
        }

        Schema::table('cars_bookings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('phone_country_code')->change();
            $table->string('phone', 32)->change();
            // cars_bookings.address is already TEXT in the legacy schema.
            $table->string('email', 225)->change();
            $table->string('country', 100)->change();
            $table->string('phone_e164', 32)->nullable();
        });

        Schema::table('hotels_bookings', function (Blueprint $table): void {
            $table->string('hotel_id', 64)->change();
            $table->string('hotel_phone', 64)->change();
            $table->string('hotel_email', 254)->change();
            $table->string('hotel_website', 255)->change();
            $table->string('hotel_name', 255)->change();
            $table->text('room_data')->change();
        });
    }

    public function down(): void
    {
        // Only remove the additive columns. Keep widened legacy contact fields
        // in place: narrowing them during rollback could truncate existing data.
        foreach (['hotels_bookings', 'tours_bookings', 'cars_bookings'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn('phone_e164');
            });
        }
    }
};
