<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hotel_room_categories') && ! Schema::hasColumn('hotel_room_categories', 'pricing_basis')) {
            Schema::table('hotel_room_categories', function (Blueprint $table): void {
                $table->string('pricing_basis', 20)->default('per_room');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('hotel_room_categories') && Schema::hasColumn('hotel_room_categories', 'pricing_basis')) {
            Schema::table('hotel_room_categories', function (Blueprint $table): void {
                $table->dropColumn('pricing_basis');
            });
        }
    }
};
