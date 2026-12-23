<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hotel_room_categories') && ! Schema::hasColumn('hotel_room_categories', 'imported_from_rack_rates')) {
            Schema::table('hotel_room_categories', function (Blueprint $table): void {
                $table->boolean('imported_from_rack_rates')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('hotel_room_categories') && Schema::hasColumn('hotel_room_categories', 'imported_from_rack_rates')) {
            Schema::table('hotel_room_categories', function (Blueprint $table): void {
                $table->dropColumn('imported_from_rack_rates');
            });
        }
    }
};
