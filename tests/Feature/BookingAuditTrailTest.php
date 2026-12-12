<?php

namespace Tests\Feature;

use App\Services\BookingAuditTrail;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BookingAuditTrailTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('booking_audit_events', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('module', 20);
            $table->string('booking_reference', 64);
            $table->string('event', 80);
            $table->string('actor_type', 20)->default('system');
            $table->string('actor_id', 64)->nullable();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32)->nullable();
            $table->string('summary', 255);
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function test_records_booking_lifecycle_event_with_status_and_safe_metadata(): void
    {
        app(BookingAuditTrail::class)->record(
            'hotels',
            'HT-AUDIT-100',
            'payment.verified',
            'Payment verified by gateway.',
            'unpaid',
            'paid',
            [
                'gateway' => 'stripe',
                'transaction_id' => 'pi_test_123',
                'amount' => 250.50,
                'currency' => 'USD',
                'card_number' => '4242424242424242',
                'guest_email' => 'guest@example.com',
                'supplier_payload' => ['secret' => 'do-not-store'],
            ],
            'system',
        );

        $event = DB::table('booking_audit_events')->first();
        $this->assertSame('hotels', $event->module);
        $this->assertSame('HT-AUDIT-100', $event->booking_reference);
        $this->assertSame('payment.verified', $event->event);
        $this->assertSame('unpaid', $event->from_status);
        $this->assertSame('paid', $event->to_status);

        $metadata = json_decode($event->metadata, true);
        $this->assertSame('stripe', $metadata['gateway']);
        $this->assertSame('pi_test_123', $metadata['transaction_id']);
        $this->assertArrayNotHasKey('card_number', $metadata);
        $this->assertArrayNotHasKey('guest_email', $metadata);
        $this->assertArrayNotHasKey('supplier_payload', $metadata);
    }

    public function test_records_multiple_events_in_separate_rows_for_a_booking(): void
    {
        $audit = app(BookingAuditTrail::class);
        $audit->record('flights', 'FL-AUDIT-200', 'booking.created', 'Booking created.', null, 'pending');
        $audit->record('flights', 'FL-AUDIT-200', 'payment.verified', 'Payment verified.', 'unpaid', 'paid');
        $audit->record('flights', 'FL-AUDIT-200', 'supplier.confirmed', 'Supplier confirmed booking.', 'processing', 'confirmed');

        $this->assertSame(3, DB::table('booking_audit_events')
            ->where('module', 'flights')
            ->where('booking_reference', 'FL-AUDIT-200')
            ->count());
    }

    public function test_missing_audit_table_does_not_break_booking_workflows(): void
    {
        Schema::drop('booking_audit_events');

        $this->expectNotToPerformAssertions();
        app(BookingAuditTrail::class)->record('cars', 'CAR-AUDIT-300', 'payment.verified', 'Payment verified.');
    }
}
