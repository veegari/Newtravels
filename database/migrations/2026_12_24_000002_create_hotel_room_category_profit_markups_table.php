<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-room-category selling markup added to the hotel's STO rate.
 * The amount follows the category's rate basis (per room or per person).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('hotel_room_category_profit_markups')) {
            Schema::create('hotel_room_category_profit_markups', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('category_id')->unique();
                $table->decimal('markup_amount', 10, 2)->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_room_category_profit_markups');
    }
};
