<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Houses for rent and for sale, plus their photos. Both tables are new: no existing
 * table is changed. Rent is always a monthly price; a sale price is the full price.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('houses')) {
            Schema::create('houses', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->string('title', 150);
                $table->string('purpose', 10); // rent | sale
                $table->string('property_type', 40)->default('House');
                $table->decimal('price', 14, 2);
                $table->string('currency', 3)->default('TZS');
                $table->unsignedTinyInteger('bedrooms')->default(1);
                $table->unsignedTinyInteger('bathrooms')->default(1);
                $table->unsignedSmallInteger('parking_spaces')->default(0);
                $table->decimal('floor_area_sqm', 10, 2)->nullable();
                $table->decimal('plot_area_sqm', 12, 2)->nullable();
                $table->string('furnishing', 20)->nullable(); // unfurnished | semi | furnished (rent)
                $table->string('title_status', 80)->nullable(); // for sale, for example "Title deed"
                $table->date('available_from')->nullable();
                $table->string('city', 100);
                $table->string('area', 150)->nullable();
                $table->string('address', 255)->nullable();
                $table->text('description')->nullable();
                $table->text('features')->nullable(); // JSON list of feature names
                $table->string('cover_image')->nullable();
                $table->string('status', 12)->default('draft'); // draft | published | closed
                $table->boolean('featured')->default(false);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->index(['status', 'purpose', 'city']);
                $table->index('price');
            });
        }

        if (! Schema::hasTable('house_images')) {
            Schema::create('house_images', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('house_id')->index();
                $table->string('path');
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('house_images');
        Schema::dropIfExists('houses');
    }
};
