<?php

namespace Tests\Feature;

use App\Models\LegacyUser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerAccountTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('user_id');
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email')->unique();
            $table->string('phone_country_code')->nullable();
            $table->string('phone')->nullable();
            $table->string('email_code')->nullable();
            $table->string('password');
            $table->string('status')->default('0');
            $table->string('currency_id');
            $table->string('user_type')->nullable();
            $table->string('country_code')->nullable();
            $table->string('state')->nullable();
            $table->string('city')->nullable();
            $table->string('address1')->nullable();
            $table->string('address2')->nullable();
            $table->string('balance')->default('0');
            $table->dateTime('created_at')->nullable();
        });

        Schema::create('countries', function (Blueprint $table): void {
            $table->id();
            $table->string('iso')->nullable();
            $table->string('nicename');
            $table->string('phonecode')->nullable();
            $table->string('country_status')->default('1');
        });
        DB::table('countries')->insert(['id' => 1, 'iso' => 'TZ', 'nicename' => 'Tanzania', 'phonecode' => '255', 'country_status' => '1']);

        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        foreach (['flights_bookings', 'hotels_bookings', 'tours_bookings', 'cars_bookings'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table): void {
                $table->increments('booking_id');
                $table->string('user_id');
                $table->string('booking_ref_no')->nullable();
                $table->string('module_type')->nullable();
                $table->string('booking_date')->nullable();
                $table->string('booking_status')->nullable();
                $table->string('payment_status')->nullable();
                $table->string('currency_markup')->nullable();
                $table->string('price_markup')->nullable();
            });
        }

        Schema::create('currencies', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('default')->default(false);
        });

        DB::table('currencies')->insert([
            'name' => 'USD',
            'default' => true,
        ]);
    }

    public function test_customer_can_register_and_receives_an_activation_message(): void
    {
        Mail::shouldReceive('send')->once();

        $response = $this->post(route('customer.signup.submit'), [
            'first_name' => 'Asha',
            'last_name' => 'Mushi',
            'phone_country_code' => '1',
            'phone' => '+255 712 345 678',
            'user_email' => 'ASHA@example.test',
            'password' => 'strong-password',
        ]);

        $response->assertRedirect(route('customer.signup.success'));

        $this->assertDatabaseHas('users', [
            'first_name' => 'Asha',
            'email' => 'asha@example.test',
            'status' => '0',
            'currency_id' => 'USD',
            'user_type' => 'Customer',
        ]);

        $user = LegacyUser::query()->where('email', 'asha@example.test')->firstOrFail();
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $user->email_code);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('strong-password', $user->password));
    }

    public function test_duplicate_customer_email_is_rejected(): void
    {
        LegacyUser::query()->create([
            'user_id' => '20261211123456123',
            'first_name' => 'Existing',
            'last_name' => 'Customer',
            'email' => 'taken@example.test',
            'password' => md5('password123'),
            'status' => '1',
            'currency_id' => 'USD',
            'user_type' => 'Customer',
        ]);

        $response = $this->from(route('customer.signup'))->post(route('customer.signup.submit'), [
            'first_name' => 'Asha',
            'last_name' => 'Mushi',
            'phone_country_code' => '1',
            'phone' => '712345678',
            'user_email' => 'taken@example.test',
            'password' => 'strong-password',
        ]);

        $response->assertRedirect(route('customer.signup'));
        $response->assertSessionHasErrors('user_email');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_customer_activation_changes_only_a_matching_pending_account(): void
    {
        $user = LegacyUser::query()->create([
            'user_id' => '20261211123456124',
            'first_name' => 'Asha',
            'last_name' => 'Mushi',
            'email' => 'pending@example.test',
            'email_code' => '123456',
            'password' => md5('password123'),
            'status' => '0',
            'currency_id' => 'USD',
            'user_type' => 'Customer',
        ]);

        $this->get(route('customer.activation', [
            'user_id' => $user->user_id,
            'email_code' => '000000',
        ]))->assertOk()->assertViewHas('activated', false);

        $this->assertSame('0', $user->fresh()->status);

        $this->get(route('customer.activation', [
            'user_id' => $user->user_id,
            'email_code' => '123456',
        ]))->assertOk()->assertViewHas('activated', true);

        $this->assertSame('1', $user->fresh()->status);
    }

    public function test_customer_can_login_with_a_legacy_md5_password_and_reach_dashboard(): void
    {
        $user = LegacyUser::query()->create([
            'user_id' => '20261211123456125',
            'first_name' => 'Asha',
            'last_name' => 'Mushi',
            'email' => 'active@example.test',
            'password' => md5('password123'),
            'status' => '1',
            'currency_id' => 'USD',
            'user_type' => 'Customer',
        ]);

        $this->post(route('customer.login.submit'), [
            'email' => 'active@example.test',
            'password' => 'password123',
        ])->assertRedirect(route('customer.dashboard'));

        $this->assertAuthenticatedAs($user->fresh());
        $this->assertNotSame(md5('password123'), $user->fresh()->password);
    }

    public function test_pending_customer_cannot_login(): void
    {
        LegacyUser::query()->create([
            'user_id' => '20261211123456126',
            'first_name' => 'Pending',
            'last_name' => 'Customer',
            'email' => 'pending-login@example.test',
            'password' => md5('password123'),
            'status' => '0',
            'currency_id' => 'USD',
            'user_type' => 'Customer',
        ]);

        $this->from(route('login'))->post(route('customer.login.submit'), [
            'email' => 'pending-login@example.test',
            'password' => 'password123',
        ])->assertRedirect(route('login'))->assertSessionHasErrors('email');

        $this->assertGuest();
    }


    public function test_active_customer_can_request_a_password_reset_notification(): void
    {
        Notification::fake();

        $user = LegacyUser::query()->create([
            'user_id' => '20261211123456127',
            'first_name' => 'Asha',
            'last_name' => 'Mushi',
            'email' => 'reset@example.test',
            'password' => md5('old-password'),
            'status' => '1',
            'currency_id' => 'USD',
            'user_type' => 'Customer',
        ]);

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect()
            ->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_customer_can_reset_password_with_a_valid_single_use_token(): void
    {
        $user = LegacyUser::query()->create([
            'user_id' => '20261211123456128',
            'first_name' => 'Asha',
            'last_name' => 'Mushi',
            'email' => 'change-password@example.test',
            'password' => md5('old-password'),
            'status' => '1',
            'currency_id' => 'USD',
            'user_type' => 'Customer',
        ]);

        $token = Password::createToken($user);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-strong-password',
            'password_confirmation' => 'new-strong-password',
        ])->assertRedirect(route('login'))->assertSessionHas('status');

        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('new-strong-password', $user->fresh()->password));
    }


    public function test_customer_can_update_profile_without_changing_email_or_password(): void
    {
        $user = LegacyUser::query()->create([
            'user_id' => '20261211123456129',
            'first_name' => 'Asha',
            'last_name' => 'Mushi',
            'email' => 'profile@example.test',
            'phone_country_code' => '1',
            'phone' => '712345678',
            'password' => md5('password123'),
            'status' => '1',
            'currency_id' => 'USD',
            'user_type' => 'Customer',
        ]);

        $this->actingAs($user)->put(route('customer.profile.update'), [
            'first_name' => 'Asha',
            'last_name' => 'Mushi',
            'phone_country_code' => '1',
            'phone' => '+255 754 123 456',
            'country_code' => '1',
            'state' => 'Arusha',
            'city' => 'Arusha',
            'address1' => 'Njiro',
            'address2' => '',
        ])->assertRedirect();

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => 'profile@example.test',
            'phone' => '255754123456',
            'city' => 'Arusha',
        ]);
    }


    public function test_customer_bookings_are_scoped_to_the_signed_in_user(): void
    {
        $user = LegacyUser::query()->create([
            'user_id' => '20261211123456130',
            'first_name' => 'Asha',
            'last_name' => 'Mushi',
            'email' => 'bookings@example.test',
            'password' => md5('password123'),
            'status' => '1',
            'currency_id' => 'USD',
            'user_type' => 'Customer',
        ]);

        DB::table('flights_bookings')->insert([
            'user_id' => $user->user_id,
            'booking_ref_no' => 'OWN-BOOKING',
            'module_type' => 'flights',
            'booking_date' => '2026-12-10',
            'booking_status' => 'confirmed',
            'payment_status' => 'paid',
            'currency_markup' => 'USD',
            'price_markup' => '450',
        ]);
        DB::table('flights_bookings')->insert([
            'user_id' => 'another-customer',
            'booking_ref_no' => 'OTHER-BOOKING',
            'module_type' => 'flights',
            'booking_date' => '2026-12-10',
            'booking_status' => 'confirmed',
            'payment_status' => 'paid',
        ]);

        $this->actingAs($user)->get(route('customer.bookings'))
            ->assertOk()
            ->assertSee('OWN-BOOKING')
            ->assertDontSee('OTHER-BOOKING');
    }

    public function test_customer_wallet_shows_only_the_signed_in_users_balance(): void
    {
        $user = LegacyUser::query()->create([
            'user_id' => '20261211123456131',
            'first_name' => 'Asha',
            'last_name' => 'Mushi',
            'email' => 'wallet@example.test',
            'password' => md5('password123'),
            'status' => '1',
            'currency_id' => 'USD',
            'user_type' => 'Customer',
        ]);
        $user->forceFill(['balance' => '2500'])->save();

        $this->actingAs($user)->get(route('customer.wallet'))
            ->assertOk()
            ->assertSee('USD 2,500.00');
    }

    public function test_pending_customer_can_request_a_new_activation_email(): void
    {
        Mail::shouldReceive('send')->once();
        $user = LegacyUser::query()->create([
            'user_id' => '20261211123456132', 'first_name' => 'Asha', 'last_name' => 'Mushi',
            'email' => 'resend@example.test', 'email_code' => '123456',
            'password' => md5('password123'), 'status' => '0', 'currency_id' => 'USD', 'user_type' => 'Customer',
        ]);

        $this->post(route('customer.activation.resend'), ['email' => 'RESEND@example.test'])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertNotSame('123456', $user->fresh()->email_code);
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $user->fresh()->email_code);
    }

    public function test_customer_dashboard_shows_booking_and_payment_summary(): void
    {
        $user = LegacyUser::query()->create([
            'user_id' => '20261211123456133', 'first_name' => 'Asha', 'last_name' => 'Mushi',
            'email' => 'dashboard@example.test', 'password' => md5('password123'),
            'status' => '1', 'currency_id' => 'USD', 'user_type' => 'Customer',
        ]);
        DB::table('flights_bookings')->insert([
            'user_id' => $user->user_id, 'booking_ref_no' => 'DASH-PAID', 'payment_status' => 'paid',
        ]);
        DB::table('cars_bookings')->insert([
            'user_id' => $user->user_id, 'booking_ref_no' => 'DASH-UNPAID', 'payment_status' => 'unpaid',
        ]);

        $this->actingAs($user)->get(route('customer.dashboard'))
            ->assertOk()
            ->assertSee('USD 0.00')
            ->assertSee('Total bookings')
            ->assertSee('2')
            ->assertSee('Awaiting payment');
    }

    public function test_dashboard_requires_authentication(): void
    {
        $this->get(route('customer.dashboard'))->assertRedirect(route('login'));
    }
}
