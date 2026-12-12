<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LegacySchemaMigrationSmokeTest extends TestCase
{
    public function test_additive_migrations_preserve_legacy_mysql_schema_types(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('This schema smoke test runs only in the MariaDB CI job.');
        }

        $this->assertTrue(Schema::hasColumn('hotels_bookings', 'phone_e164'));
        $this->assertTrue(Schema::hasColumn('tours_bookings', 'phone_e164'));
        $this->assertTrue(Schema::hasColumn('cars_bookings', 'phone_e164'));

        $this->assertSame('varchar', Schema::getColumnType('hotels_bookings', 'address'));
        $this->assertSame('varchar', Schema::getColumnType('tours_bookings', 'address'));
        $this->assertSame('text', Schema::getColumnType('cars_bookings', 'address'));

        $this->assertTrue(Schema::hasTable('booking_audit_events'));
        $this->assertTrue(Schema::hasTable('booking_quote_claims'));
        $this->assertTrue(Schema::hasTable('password_reset_tokens'));
    }
}
