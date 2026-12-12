<?php

namespace Tests\Feature;

use App\Models\CarBooking;
use App\Models\FlightBooking;
use App\Models\HotelBooking;
use App\Models\LegacyUser;
use App\Models\LegacyUserRole;
use App\Models\TourBooking;
use App\Policies\LegacyBookingPolicy;
use App\Repositories\LegacyBookingRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LegacyBookingRepositoryTest extends TestCase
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
            Schema::create($table, function (Blueprint $table): void {
                $table->increments('booking_id');
                $table->string('booking_ref_no')->nullable();
                $table->string('user_id')->nullable();
                $table->string('module_type')->nullable();
                $table->date('booking_date')->nullable();
                $table->string('booking_status')->default('pending');
                $table->string('payment_status')->default('unpaid');
                $table->string('price_markup')->nullable();
                $table->string('currency_markup')->nullable();
            });
        }
    }

    public function test_customer_repository_returns_only_the_authenticated_customers_bookings(): void
    {
        $customer = (new LegacyUser())->forceFill([
            'id' => 42, 'user_id' => 'customer-1', 'user_type' => 'Customer', 'status' => '1',
        ]);
        FlightBooking::query()->forceCreate($this->booking('FL-OWN', 'customer-1', 'flights'));
        HotelBooking::query()->forceCreate($this->booking('HT-OWN', 'customer-1', 'hotels'));
        TourBooking::query()->forceCreate($this->booking('TO-OTHER', 'customer-2', 'tours'));
        TourBooking::query()->forceCreate($this->booking('TO-OWN', '42', 'tours'));
        CarBooking::query()->forceCreate($this->booking('CA-OWN', '42', 'cars'));

        $bookings = app(LegacyBookingRepository::class)->forCustomer($customer);

        $this->assertCount(4, $bookings);
        $this->assertEqualsCanonicalizing(
            ['FL-OWN', 'HT-OWN', 'TO-OWN', 'CA-OWN'],
            $bookings->pluck('booking_ref_no')->all(),
        );
        $this->assertNotContains('TO-OTHER', $bookings->pluck('booking_ref_no')->all());
    }

    public function test_customer_cannot_find_another_customers_booking_by_reference(): void
    {
        FlightBooking::query()->forceCreate($this->booking('PRIVATE-REF', 'customer-2', 'flights'));

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        app(LegacyBookingRepository::class)->findForCustomer('flights', 'PRIVATE-REF', 'customer-1');
    }

    public function test_tour_and_car_ownership_uses_the_numeric_users_primary_key(): void
    {
        $customer = (new LegacyUser())->forceFill([
            'id' => 42, 'user_id' => 'customer-1', 'user_type' => 'Customer', 'status' => '1',
        ]);
        $repository = app(LegacyBookingRepository::class);

        $this->assertSame('42', $repository->ownerIdFor('tours', $customer));
        $this->assertSame('42', $repository->ownerIdFor('cars', $customer));
        $this->assertSame('customer-1', $repository->ownerIdFor('hotels', $customer));
        $this->assertSame('customer-1', $repository->ownerIdFor('flights', $customer));

        TourBooking::query()->forceCreate($this->booking('TO-OWNED', '42', 'tours'));
        $this->assertSame(
            'TO-OWNED',
            $repository->findForCustomer('tours', 'TO-OWNED', $customer)->booking_ref_no,
        );
    }

    public function test_repository_rejects_unknown_module_instead_of_using_it_as_a_table_name(): void
    {
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        app(LegacyBookingRepository::class)->findForCustomer('users', 'ANY-REF', 'customer-1');
    }

    public function test_booking_policy_requires_an_active_customer_and_matching_legacy_user_id(): void
    {
        $customer = (new LegacyUser())->forceFill([
            'user_type' => 'Customer', 'status' => '1', 'user_id' => 'customer-1',
        ]);
        $inactive = (new LegacyUser())->forceFill([
            'user_type' => 'Customer', 'status' => '0', 'user_id' => 'customer-1',
        ]);
        $staff = (new LegacyUser())->forceFill([
            'user_type' => 'Admin', 'status' => '1', 'user_id' => 'staff-1',
        ]);
        $booking = (new FlightBooking())->forceFill($this->booking('FL-OWN', 'customer-1', 'flights'));
        $otherBooking = (new FlightBooking())->forceFill($this->booking('FL-OTHER', 'customer-2', 'flights'));
        $policy = new LegacyBookingPolicy();

        $this->assertTrue($policy->view($customer, $booking));
        $this->assertFalse($policy->view($customer, $otherBooking));
        $this->assertFalse($policy->view($inactive, $booking));
        $this->assertFalse($policy->view($staff, $booking));

        LegacyUserRole::query()->forceCreate([
            'type_name' => 'BookingsManager',
            'permissions' => json_encode(['bookings' => ['page_access' => true, 'edit' => true]]),
        ]);
        $manager = (new LegacyUser())->forceFill([
            'user_type' => 'BookingsManager', 'status' => '1', 'user_id' => 'manager-1',
        ]);

        $this->assertTrue($policy->viewAny($manager));
        $this->assertTrue($policy->view($manager, $otherBooking));
        $this->assertTrue($policy->update($manager, $otherBooking));

        LegacyUserRole::query()->forceCreate([
            'type_name' => 'EditOnly',
            'permissions' => json_encode(['bookings' => ['edit' => true]]),
        ]);
        $editOnly = (new LegacyUser())->forceFill([
            'user_type' => 'EditOnly', 'status' => '1', 'user_id' => 'editor-1',
        ]);

        $this->assertFalse($policy->viewAny($editOnly));
        $this->assertFalse($policy->update($editOnly, $otherBooking));
    }

    public function test_customer_policy_matches_numeric_owners_for_tours_and_cars(): void
    {
        $customer = (new LegacyUser())->forceFill([
            'id' => 42, 'user_type' => 'Customer', 'status' => '1', 'user_id' => 'customer-1',
        ]);
        $tour = (new TourBooking())->forceFill(['user_id' => '42']);
        $car = (new CarBooking())->forceFill(['user_id' => '42']);
        $policy = new LegacyBookingPolicy();

        $this->assertTrue($policy->view($customer, $tour));
        $this->assertTrue($policy->view($customer, $car));
    }

    public function test_explicit_false_booking_permissions_are_not_granted(): void
    {
        LegacyUserRole::query()->forceCreate([
            'type_name' => 'ReadOnly',
            'permissions' => json_encode(['bookings' => ['page_access' => false, 'edit' => false]]),
        ]);
        $readOnly = (new LegacyUser())->forceFill([
            'user_type' => 'ReadOnly', 'status' => '1', 'user_id' => 'readonly-1',
        ]);
        $booking = (new FlightBooking())->forceFill($this->booking('FL-READONLY', 'customer-1', 'flights'));
        $policy = new LegacyBookingPolicy();

        $this->assertFalse($policy->viewAny($readOnly));
        $this->assertFalse($policy->view($readOnly, $booking));
        $this->assertFalse($policy->update($readOnly, $booking));
    }

    public function test_legacy_empty_string_permission_keys_grant_booking_access(): void
    {
        LegacyUserRole::query()->forceCreate([
            'type_name' => 'Admin',
            'permissions' => json_encode(['bookings' => ['page_access' => '', 'edit' => '']]),
        ]);

        $admin = (new LegacyUser())->forceFill([
            'user_type' => 'Admin', 'status' => '1', 'user_id' => 'admin-1',
        ]);
        $booking = (new FlightBooking())->forceFill($this->booking('FL-LEGACY-ROLE', 'customer-1', 'flights'));
        $policy = new LegacyBookingPolicy();

        $this->assertTrue($policy->viewAny($admin));
        $this->assertTrue($policy->view($admin, $booking));
        $this->assertTrue($policy->update($admin, $booking));
    }

    private function booking(string $reference, string $userId, string $module): array
    {
        return [
            'booking_ref_no' => $reference,
            'user_id' => $userId,
            'module_type' => $module,
            'booking_date' => '2026-12-01',
            'booking_status' => 'pending',
            'payment_status' => 'unpaid',
            'price_markup' => '100.00',
            'currency_markup' => 'USD',
        ];
    }
}
