<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hotel_room_categories') && ! Schema::hasColumn('hotel_room_categories', 'rack_rate_import_name')) {
            Schema::table('hotel_room_categories', function (Blueprint $table): void {
                $table->string('rack_rate_import_name', 150)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('hotel_room_categories') && Schema::hasColumn('hotel_room_categories', 'rack_rate_import_name')) {
            Schema::table('hotel_room_categories', function (Blueprint $table): void {
                $table->dropColumn('rack_rate_import_name');
            });
        }
    }
};
