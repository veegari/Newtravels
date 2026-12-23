<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hotel_room_category_images') && ! Schema::hasColumn('hotel_room_category_images', 'occupancy')) {
            Schema::table('hotel_room_category_images', function (Blueprint $table): void {
                $table->string('occupancy', 80)->nullable()->after('img');
                $table->index(['category_id', 'occupancy'], 'hrci_category_occupancy_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('hotel_room_category_images') && Schema::hasColumn('hotel_room_category_images', 'occupancy')) {
            Schema::table('hotel_room_category_images', function (Blueprint $table): void {
                $table->dropIndex('hrci_category_occupancy_idx');
                $table->dropColumn('occupancy');
            });
        }
    }
};
