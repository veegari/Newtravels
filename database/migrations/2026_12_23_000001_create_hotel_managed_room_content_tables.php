<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotel_room_category_amenities', function (Blueprint $table): void {
            $table->unsignedBigInteger('category_id');
            $table->unsignedInteger('amenity_id');
            $table->primary(['category_id', 'amenity_id']);
            $table->index('amenity_id');
        });

        Schema::create('hotel_managed_room_details', function (Blueprint $table): void {
            $table->unsignedInteger('room_id')->primary();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('hotel_managed_room_images', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedInteger('room_id');
            $table->string('img', 255);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['room_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_managed_room_images');
        Schema::dropIfExists('hotel_room_category_amenities');
        Schema::dropIfExists('hotel_managed_room_details');
    }
};
