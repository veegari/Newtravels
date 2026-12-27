<?php

namespace Tests\Feature;

use App\Models\LegacyUser;
use App\Models\LegacyUserRole;
use App\Notifications\BookingInvoiceNotification;
use App\Services\ModuleSuppliers\ModuleSupplierBookingService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Notification;
use Mockery;
use Tests\TestCase;

class BookingStatusManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users_roles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type_name');
            $table->text('permissions')->nullable();
        });

        foreach (['flights_bookings', 'hotels_bookings', 'tours_bookings', 'cars_bookings'] as $table) {
            Schema::create($table, function (Blueprint $blueprint): void {
                $blueprint->increments('booking_id');
                $blueprint->string('booking_ref_no')->unique();
                $blueprint->string('user_id');
                $blueprint->string('supplier')->nullable();
                $blueprint->string('booking_status')->default('pending');
                $blueprint->string('payment_status')->default('unpaid');
                $blueprint->string('payment_gateway')->nullable();
                $blueprint->string('transaction_id')->nullable();
                $blueprint->date('payment_date')->nullable();
                $blueprint->date('booking_date')->nullable();
                $blueprint->string('price_markup')->nullable();
                $blueprint->string('currency_markup')->nullable();
                $blueprint->text('booking_data')->nullable();
                $blueprint->text('user_data')->nullable();
                $blueprint->text('guest')->nullable();
                $blueprint->string('first_name')->nullable();
                $blueprint->string('last_name')->nullable();
                $blueprint->string('email')->nullable();
                $blueprint->string('phone')->nullable();
                $blueprint->string('phone_e164')->nullable();
                $blueprint->string('pnr')->nullable();
                $blueprint->string('checkin')->nullable();
                $blueprint->string('checkout')->nullable();
                $blueprint->string('hotel_name')->nullable();
                $blueprint->string('tours_name')->nullable();
                $blueprint->string('cars_name')->nullable();
            });
        }
    }

    public function test_customer_booking_details_show_payment_and_supplier_states_without_provider_error_internals(): void
    {
        $this->insertBooking('flights_bookings', 'FL-CUSTOMER', 'customer-1', 'paid', 'pending', [
            'supplier_booking_status' => 'failed',
            'supplier_booking_error' => 'Internal provider timeout details',
        ]);

        $customer = $this->user('Customer', 'customer-1');
        $this->actingAs($customer);

        $this->get('/bookings/flights/FL-CUSTOMER')
            ->assertOk()
            ->assertSee('Payment status')
            ->assertSee('Paid')
            ->assertSee('Supplier status')
            ->assertSee('Failed')
            ->assertSee('Our team will review it')
            ->assertDontSee('Internal provider timeout details')
            ->assertDontSee('Pay securely with Stripe');
    }

    public function test_customer_sees_payment_coming_soon_notice_when_booking_is_unpaid_and_pending(): void
    {
        $this->insertBooking('cars_bookings', 'CAR-UNPAID', 'customer-1', 'unpaid', 'pending', []);
        $this->actingAs($this->user('Customer', 'customer-1'));

        $this->get('/bookings/cars/CAR-UNPAID')
            ->assertOk()
            ->assertSee('Online payment is coming soon')
            ->assertSee('Payment not confirmed')
            ->assertDontSee('Pay securely with Stripe')
            ->assertDontSee('/bookings/cars/CAR-UNPAID/pay/stripe');
    }

    public function test_managed_hotel_booking_does_not_show_external_stripe_checkout(): void
    {
        $this->insertBooking('hotels_bookings', 'HT-MANAGED', 'customer-1', 'unpaid', 'pending', [
            'source' => 'hotel_twc_managed_inventory',
            'managed_inventory' => true,
        ]);
        \Illuminate\Support\Facades\DB::table('hotels_bookings')
            ->where('booking_ref_no', 'HT-MANAGED')
            ->update(['supplier' => 'hotels']);

        $this->actingAs($this->user('Customer', 'customer-1'));

        $this->get('/bookings/hotels/HT-MANAGED')
            ->assertOk()
            ->assertSee('existing managed-inventory process')
            ->assertDontSee('Pay securely with Stripe');
    }

    public function test_customer_cannot_open_admin_booking_management(): void
    {
        $this->actingAs($this->user('Customer', 'customer-1'));
        $this->get('/admin/bookings')->assertForbidden();
    }

    public function test_staff_without_booking_page_permission_cannot_open_admin_management(): void
    {
        $this->actingAs($this->user('Support', 'staff-1'));
        $this->get('/admin/bookings')->assertForbidden();
    }

    public function test_authorized_booking_manager_can_filter_and_open_admin_booking_details(): void
    {
        LegacyUserRole::query()->forceCreate([
            'type_name' => 'BookingsManager',
            'permissions' => json_encode(['bookings' => ['page_access' => true, 'edit' => true]]),
        ]);
        $this->insertBooking('flights_bookings', 'FL-FAILED', 'customer-1', 'paid', 'pending', [
            'supplier_booking_status' => 'failed',
            'supplier_booking_error' => 'Provider rejected reservation',
            'supplier_booking_attempts' => 1,
        ]);
        $this->insertBooking('hotels_bookings', 'HT-PENDING', 'customer-2', 'paid', 'pending', [
            'supplier_booking_status' => 'pending',
        ]);

        $this->actingAs($this->user('BookingsManager', 'manager-1'));

        $this->get('/admin/bookings?supplier_booking_status=failed')
            ->assertOk()
            ->assertSee('FL-FAILED')
            ->assertDontSee('HT-PENDING')
            ->assertSee('Supplier failures');

        $this->get('/admin/bookings/flights/FL-FAILED')
            ->assertOk()
            ->assertSee('Payment record')
            ->assertSee('Gateway transaction ID')
            ->assertSee('Provider rejected reservation')
            ->assertSee('Retry supplier booking');
    }

    public function test_authorized_booking_manager_can_open_admin_dashboard_with_cross_module_operational_summary(): void
    {
        LegacyUserRole::query()->forceCreate([
            'type_name' => 'BookingsManager',
            'permissions' => json_encode(['bookings' => ['page_access' => true, 'edit' => true]]),
        ]);
        $this->insertBooking('flights_bookings', 'FL-DASH-PAID', 'customer-1', 'paid', 'confirmed', [
            'supplier_booking_status' => 'confirmed',
        ]);
        $this->insertBooking('hotels_bookings', 'HT-DASH-FAILED', 'customer-2', 'paid', 'pending', [
            'supplier_booking_status' => 'failed',
            'cancellation_status' => 'requested',
            'refund_status' => 'eligible',
        ]);
        $this->insertBooking('cars_bookings', 'CA-DASH-UNPAID', 'customer-3', 'unpaid', 'pending', [
            'supplier_booking_status' => 'pending',
        ]);

        $this->actingAs($this->user('BookingsManager', 'manager-1'));

        $this->get('/admin')
            ->assertOk()
            ->assertSee('Administration dashboard')
            ->assertSee('Total bookings')
            ->assertSee('3')
            ->assertSee('Payments received')
            ->assertSee('Awaiting payment')
            ->assertSee('Supplier failures')
            ->assertSee('Open cancellations')
            ->assertSee('Open refunds')
            ->assertSee('FL-DASH-PAID')
            ->assertSee('HT-DASH-FAILED')
            ->assertSee('CA-DASH-UNPAID');
    }

    public function test_customer_and_staff_without_booking_access_cannot_open_admin_dashboard(): void
    {
        $this->actingAs($this->user('Customer', 'customer-1'));
        $this->get('/admin')->assertForbidden();

        $this->actingAs($this->user('Support', 'staff-1'));
        $this->get('/admin')->assertForbidden();
    }

    public function test_supplier_retry_is_only_exposed_to_staff_with_edit_permission_and_failure_state(): void
    {
        LegacyUserRole::query()->forceCreate([
            'type_name' => 'BookingsManager',
            'permissions' => json_encode(['bookings' => ['page_access' => true, 'edit' => true]]),
        ]);
        $this->insertBooking('flights_bookings', 'FL-FAILED', 'customer-1', 'paid', 'failed', [
            'supplier_booking_status' => 'failed',
            'supplier_booking_attempt_key' => 'FL-FAILED',
        ]);

        $service = Mockery::mock(ModuleSupplierBookingService::class);
        $service->shouldReceive('retryFailedBooking')
            ->once()
            ->with('flights', 'FL-FAILED')
            ->andReturn([
                'module' => 'flights',
                'booking_reference' => 'FL-FAILED',
                'payment_status' => 'paid',
                'booking_status' => 'confirmed',
                'supplier_booking_status' => 'confirmed',
                'supplier_reference' => 'PNR-100',
            ]);
        $this->app->instance(ModuleSupplierBookingService::class, $service);

        $this->actingAs($this->user('BookingsManager', 'manager-1'));
        $this->post('/admin/bookings/flights/FL-FAILED/retry-supplier')
            ->assertRedirect('/admin/bookings/flights/FL-FAILED')
            ->assertSessionHas('status', 'Supplier booking confirmed successfully.');
    }


    public function test_booking_manager_can_manually_mark_hotel_booking_paid_and_customer_receives_confirmation_email(): void
    {
        LegacyUserRole::query()->forceCreate([
            'type_name' => 'BookingsManager',
            'permissions' => json_encode(['bookings' => ['page_access' => true, 'edit' => true]]),
        ]);
        $this->insertBooking('hotels_bookings', 'HT-MANUAL-PAID', 'customer-1', 'unpaid', 'pending', [
            'managed_inventory' => true,
        ]);
        Notification::fake();

        $this->actingAs($this->user('BookingsManager', 'manager-1'))
            ->post('/admin/bookings/hotels/HT-MANUAL-PAID/mark-accommodation-paid', [
                'payment_status' => 'paid',
            ])
            ->assertRedirect('/admin/bookings/hotels/HT-MANUAL-PAID')
            ->assertSessionHas('status');

        $this->assertDatabaseHas('hotels_bookings', [
            'booking_ref_no' => 'HT-MANUAL-PAID',
            'payment_status' => 'paid',
            'booking_status' => 'confirmed',
            'payment_gateway' => 'manual',
        ]);

        Notification::assertSentOnDemand(BookingInvoiceNotification::class);
    }

    public function test_booking_manager_can_confirm_availability_and_customer_gets_payment_instructions_by_email(): void
    {
        LegacyUserRole::query()->forceCreate([
            'type_name' => 'BookingsManager',
            'permissions' => json_encode(['bookings' => ['page_access' => true, 'edit' => true]]),
        ]);
        $this->insertBooking('hotels_bookings', 'HT-AVAILABLE', 'customer-1', 'unpaid', 'pending', [
            'source' => 'hotel_room_category_rate_sheet',
        ]);
        Notification::fake();

        $this->actingAs($this->user('BookingsManager', 'manager-1'))
            ->post('/admin/bookings/hotels/HT-AVAILABLE/confirm-accommodation-availability', [
                'payment_instructions' => 'Pay by bank transfer and quote the booking reference.',
            ])
            ->assertRedirect('/admin/bookings/hotels/HT-AVAILABLE')
            ->assertSessionHas('status');

        $saved = json_decode((string) \Illuminate\Support\Facades\DB::table('hotels_bookings')
            ->where('booking_ref_no', 'HT-AVAILABLE')->value('booking_data'), true);
        $this->assertNotEmpty($saved['availability_confirmed_at']);
        $this->assertSame('Pay by bank transfer and quote the booking reference.', $saved['payment_instructions']);
        $this->assertDatabaseHas('hotels_bookings', ['booking_ref_no' => 'HT-AVAILABLE', 'payment_status' => 'unpaid']);

        Notification::assertSentOnDemand(
            \App\Notifications\AccommodationAvailabilityConfirmedNotification::class,
            fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'jane@example.com',
        );

        // The booking page itself opens for a hotel request that has had its availability confirmed.
        $this->actingAs($this->user('BookingsManager', 'manager-1'))
            ->get('/admin/bookings/hotels/HT-AVAILABLE')
            ->assertOk();
    }

    private function insertBooking(
        string $table,
        string $reference,
        string $userId,
        string $paymentStatus,
        string $bookingStatus,
        array $bookingData,
    ): void {
        \Illuminate\Support\Facades\DB::table($table)->insert([
            'booking_ref_no' => $reference,
            'user_id' => $userId,
            'supplier' => $table === 'flights_bookings' ? 'externalair' : 'hotelbeds',
            'payment_status' => $paymentStatus,
            'booking_status' => $bookingStatus,
            'payment_gateway' => $paymentStatus === 'paid' ? 'stripe' : null,
            'transaction_id' => $paymentStatus === 'paid' ? 'pi_'.$reference : null,
            'payment_date' => $paymentStatus === 'paid' ? '2026-12-12' : null,
            'booking_date' => '2026-12-12',
            'price_markup' => '200.00',
            'currency_markup' => 'EUR',
            'booking_data' => json_encode($bookingData, JSON_THROW_ON_ERROR),
            'user_data' => json_encode(['first_name' => 'Jane', 'last_name' => 'Doe', 'email' => 'jane@example.com']),
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'email' => 'jane@example.com',
        ]);
    }

    private function user(string $type, string $id): LegacyUser
    {
        return (new LegacyUser())->forceFill([
            'user_type' => $type,
            'status' => '1',
            'user_id' => $id,
            'email' => strtolower($type).'@example.com',
        ]);
    }
}
