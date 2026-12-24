<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stores the accommodation classification selected when a hotel listing is created.
 * Nullable so existing legacy hotel records remain unchanged and valid.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hotels') && ! Schema::hasColumn('hotels', 'accommodation_type')) {
            Schema::table('hotels', function (Blueprint $table): void {
                $table->string('accommodation_type', 100)->nullable()->after('hotel_type_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('hotels') && Schema::hasColumn('hotels', 'accommodation_type')) {
            Schema::table('hotels', function (Blueprint $table): void {
                $table->dropColumn('accommodation_type');
            });
        }
    }
};
