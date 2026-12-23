<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where the STO rates of a hotel are kept: the same shape as hotel_room_rates (a price for every season,
 * meal plan and guest count of a room), in a table of its own that no public page reads. STO rates are for
 * staff only and are never shown on the website.
 *
 * Additive only: it creates one new table and does not touch any existing table.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('hotel_room_sto_rates')) {
            Schema::create('hotel_room_sto_rates', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('category_id');
                $table->string('season', 40);
                $table->unsignedTinyInteger('season_order')->default(0);
                $table->string('season_dates', 255)->nullable();
                $table->string('season_ranges', 120)->nullable();
                $table->string('board', 60);
                $table->string('occupancy', 80);
                $table->unsignedTinyInteger('occupancy_order')->default(0);
                $table->decimal('amount', 10, 2);
                $table->char('currency', 3)->default('USD');
                $table->index(['category_id', 'board']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_room_sto_rates');
    }
};
