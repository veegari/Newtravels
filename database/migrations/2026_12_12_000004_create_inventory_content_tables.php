<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('car_images', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedInteger('car_id');
            $table->string('img', 255);
            $table->timestamp('image_created_at')->useCurrent();
            $table->unsignedInteger('sort_order')->default(0);
            $table->index(['car_id', 'sort_order']);
        });

        Schema::create('cars_translations', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedInteger('car_id');
            $table->unsignedInteger('language_id');
            $table->string('name', 255)->nullable();
            $table->text('desc')->nullable();
            $table->text('policy')->nullable();
            $table->unique(['car_id', 'language_id']);
        });

        Schema::create('hotel_room_blocked_dates', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedInteger('hotel_id');
            $table->unsignedInteger('room_id');
            $table->date('blocked_date');
            $table->string('reason', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['room_id', 'blocked_date']);
            $table->index(['hotel_id', 'blocked_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_room_blocked_dates');
        Schema::dropIfExists('cars_translations');
        Schema::dropIfExists('car_images');
    }
};
