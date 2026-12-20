<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

/**
 * Backfill the seasonal date-range column when hotel_room_rates predates the
 * room-category migration. The original table-creation migration intentionally
 * skips existing tables, so older production databases may not have this field.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hotel_room_rates') && ! Schema::hasColumn('hotel_room_rates', 'season_ranges')) {
            Schema::table('hotel_room_rates', function (Blueprint $table): void {
                $table->string('season_ranges', 120)->nullable()->after('season_order');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('hotel_room_rates') && Schema::hasColumn('hotel_room_rates', 'season_ranges')) {
            Schema::table('hotel_room_rates', function (Blueprint $table): void {
                $table->dropColumn('season_ranges');
            });
        }
    }
};
