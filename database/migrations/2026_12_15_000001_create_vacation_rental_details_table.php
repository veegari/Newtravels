<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Extra details for hotel records that are vacation rentals (bnb). The listing itself
 * (name, photos, amenities, location, contact, policies) stays in the legacy "hotels"
 * tables; this table only adds what a rental needs and a hotel does not. A hotel with a
 * row here is shown under Vacation Rentals (bnb) and not under Hotels.
 *
 * Additive only: it creates one new table and does not touch any existing table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vacation_rental_details', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedInteger('hotel_id')->unique();
            $table->string('property_kind', 40)->default('Apartment');
            $table->decimal('nightly_rate', 12, 2);
            $table->decimal('cleaning_fee', 12, 2)->default(0);
            $table->unsignedTinyInteger('bedrooms')->default(1);
            $table->unsignedTinyInteger('beds')->default(1);
            $table->unsignedTinyInteger('bathrooms')->default(1);
            $table->unsignedSmallInteger('max_guests')->default(2);
            $table->unsignedSmallInteger('min_nights')->default(1);
            $table->unsignedSmallInteger('max_nights')->nullable();
            $table->text('house_rules')->nullable();
            $table->timestamps();
            $table->index('max_guests');
            $table->index('nightly_rate');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vacation_rental_details');
    }
};
