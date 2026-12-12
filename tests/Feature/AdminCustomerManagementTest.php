<?php

namespace Tests\Feature;

use App\Models\LegacyUser;
use App\Models\LegacyUserRole;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminCustomerManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users_roles', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('type_name');
            $table->text('permissions')->nullable();
        });

        Schema::create('users', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('user_id')->unique();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email');
            $table->string('phone_country_code')->nullable();
            $table->string('phone')->nullable();
            $table->string('password');
            $table->string('status')->default('0');
            $table->string('country_code')->nullable();
            $table->string('address1')->nullable();
            $table->string('address2')->nullable();
            $table->string('created_at')->nullable();
            $table->string('currency_id')->nullable();
            $table->string('balance')->nullable();
            $table->string('user_type')->nullable();
            $table->string('state')->nullable();
            $table->string('city')->nullable();
            $table->string('postal_code')->nullable();
        });

        foreach (['flights_bookings', 'hotels_bookings', 'tours_bookings', 'cars_bookings'] as $table) {
            Schema::create($table, function (Blueprint $blueprint): void {
                $blueprint->increments('booking_id');
                $blueprint->string('booking_ref_no')->unique();
                $blueprint->string('user_id');
                $blueprint->date('booking_date')->nullable();
                $blueprint->string('booking_status')->nullable();
                $blueprint->string('payment_status')->nullable();
            });
        }
    }

    public function test_staff_with_legacy_users_page_access_can_search_and_filter_customers(): void
    {
        $this->grant('page_access');
        $this->customer('CUS-100', 'Asha', 'Mushi', 'asha@example.com', '1');
        $this->customer('CUS-101', 'Juma', 'Mushi', 'juma@example.com', '0');
        $this->staffAccount('STAFF-1');

        $this->actingAs($this->staff());

        $this->get('/admin/customers?q=asha&status=active')
            ->assertOk()
            ->assertSee('asha@example.com')
            ->assertDontSee('juma@example.com')
            ->assertDontSee('staff@example.com');
    }

    public function test_customer_details_show_legacy_profile_and_cross_module_booking_history(): void
    {
        $this->grant('page_access');
        $this->customer('CUS-100', 'Asha', 'Mushi', 'asha@example.com', '1');
        DB::table('hotels_bookings')->insert([
            'booking_ref_no' => 'HT-CUS-100',
            'user_id' => 'CUS-100',
            'booking_date' => '2026-12-12',
            'booking_status' => 'pending',
            'payment_status' => 'paid',
        ]);

        $this->actingAs($this->staff());

        $this->get('/admin/customers/CUS-100')
            ->assertOk()
            ->assertSee('Asha Mushi')
            ->assertSee('asha@example.com')
            ->assertSee('HT-CUS-100')
            ->assertSee('Hotels')
            ->assertSee('Booking history');
    }

    public function test_staff_with_users_edit_permission_can_activate_and_deactivate_customer_without_deleting_it(): void
    {
        $this->grant('page_access', 'edit');
        $this->customer('CUS-100', 'Asha', 'Mushi', 'asha@example.com', '0');
        $this->actingAs($this->staff());

        $this->patch('/admin/customers/CUS-100/status', ['status' => '1'])
            ->assertRedirect('/admin/customers/CUS-100')
            ->assertSessionHas('status', 'Customer account activated.');
        $this->assertSame('1', DB::table('users')->where('user_id', 'CUS-100')->value('status'));

        $this->patch('/admin/customers/CUS-100/status', ['status' => '0'])
            ->assertRedirect('/admin/customers/CUS-100')
            ->assertSessionHas('status', 'Customer account deactivated.');
        $this->assertSame('0', DB::table('users')->where('user_id', 'CUS-100')->value('status'));
        $this->assertDatabaseHas('users', ['user_id' => 'CUS-100', 'email' => 'asha@example.com']);
    }

    public function test_users_edit_permission_is_required_to_change_customer_status(): void
    {
        $this->grant('page_access');
        $this->customer('CUS-100', 'Asha', 'Mushi', 'asha@example.com', '1');
        $this->actingAs($this->staff());

        $this->patch('/admin/customers/CUS-100/status', ['status' => '0'])->assertForbidden();
        $this->assertSame('1', DB::table('users')->where('user_id', 'CUS-100')->value('status'));
    }

    public function test_customer_and_staff_without_users_page_access_are_denied(): void
    {
        $this->customer('CUS-100', 'Asha', 'Mushi', 'asha@example.com', '1');

        $this->actingAs($this->user('Customer', 'CUS-100'));
        $this->get('/admin/customers')->assertForbidden();

        $this->actingAs($this->staff());
        $this->get('/admin/customers')->assertForbidden();
    }

    public function test_customer_administration_cannot_change_staff_accounts(): void
    {
        $this->grant('page_access', 'edit');
        $this->staffAccount('STAFF-1');
        $this->actingAs($this->staff());

        $this->get('/admin/customers/STAFF-1')->assertNotFound();
        $this->patch('/admin/customers/STAFF-1/status', ['status' => '0'])->assertNotFound();
        $this->assertSame('1', DB::table('users')->where('user_id', 'STAFF-1')->value('status'));
    }

    private function grant(string ...$permissions): void
    {
        $users = [];
        foreach ($permissions as $permission) {
            $users[$permission] = '';
        }
        LegacyUserRole::query()->forceCreate([
            'type_name' => 'Support',
            'permissions' => json_encode(['users' => $users]),
        ]);
    }

    private function customer(string $id, string $first, string $last, string $email, string $status): void
    {
        DB::table('users')->insert([
            'user_id' => $id,
            'first_name' => $first,
            'last_name' => $last,
            'email' => $email,
            'password' => 'not-a-login-secret',
            'status' => $status,
            'user_type' => 'Customer',
            'currency_id' => 'USD',
            'created_at' => '2026-12-01 10:00:00',
            'phone' => '255700000000',
            'city' => 'Arusha',
        ]);
    }

    private function staffAccount(string $id): void
    {
        DB::table('users')->insert([
            'user_id' => $id,
            'first_name' => 'Support',
            'last_name' => 'Agent',
            'email' => 'staff@example.com',
            'password' => 'not-a-login-secret',
            'status' => '1',
            'user_type' => 'Support',
            'currency_id' => 'USD',
        ]);
    }

    private function staff(): LegacyUser
    {
        return $this->user('Support', 'STAFF-1');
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
