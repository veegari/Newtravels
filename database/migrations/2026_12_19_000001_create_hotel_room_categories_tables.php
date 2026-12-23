<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Room categories of a hotel with their photos and their published rack rates, for hotels that
 * publish a rate sheet (season by season, per board plan and per number of guests) instead of
 * being priced night by night through the managed room inventory. The hotel page shows the prices of
 * the season that applies today.
 *
 * Additive only: it creates three new tables and does not touch any existing table.
 * The rates are for showing on the hotel page, not for taking online bookings.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('hotel_room_categories')) {
            Schema::create('hotel_room_categories', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedInteger('hotel_id');
                $table->string('name', 150);
                $table->unsignedSmallInteger('units')->nullable();
                $table->text('summary')->nullable();
                $table->string('guest_note', 255)->nullable();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
                $table->index(['hotel_id', 'sort_order']);
            });
        }

        if (! Schema::hasTable('hotel_room_rates')) {
            Schema::create('hotel_room_rates', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('category_id');
                $table->string('season', 40);
                $table->unsignedTinyInteger('season_order')->default(0);
                $table->string('season_dates', 255)->nullable();
                // The same dates in a form the site can read, "MM-DD/MM-DD" ranges separated by commas
                // (for example "01-01/02-29,07-01/08-31"), so the page can show the price of today's season.
                $table->string('season_ranges', 120)->nullable();
                $table->string('board', 60);
                $table->string('occupancy', 80);
                $table->unsignedTinyInteger('occupancy_order')->default(0);
                $table->decimal('amount', 10, 2);
                $table->char('currency', 3)->default('USD');
                $table->index(['category_id', 'board']);
            });
        }

        if (! Schema::hasTable('hotel_room_category_images')) {
            Schema::create('hotel_room_category_images', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('category_id');
                $table->string('img', 255);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamp('created_at')->useCurrent();
                $table->index(['category_id', 'sort_order']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_room_category_images');
        Schema::dropIfExists('hotel_room_rates');
        Schema::dropIfExists('hotel_room_categories');
    }
};
