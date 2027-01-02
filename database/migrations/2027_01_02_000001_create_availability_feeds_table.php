<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * iCal calendar links used only to check whether a hotel, a hotel room category or a vacation
 * rental is free on the dates a guest asks for. One row is one calendar link. The link itself
 * is stored encrypted because many calendar links contain a secret in the address. The blocked
 * nights read from the calendar are kept here so pages never wait for the calendar's server.
 *
 * room_category_id 0 means the calendar is for the whole property.
 *
 * Additive only: it creates one new table and does not touch any existing table.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('availability_feeds')) {
            return;
        }

        Schema::create('availability_feeds', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->unsignedInteger('hotel_id');
            $table->unsignedBigInteger('room_category_id')->default(0);
            $table->text('url');
            $table->boolean('enabled')->default(true);
            $table->longText('ranges')->nullable();
            $table->unsignedInteger('events_count')->default(0);
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->string('notice', 255)->nullable();
            $table->timestamps();
            $table->unique(['hotel_id', 'room_category_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('availability_feeds');
    }
};
