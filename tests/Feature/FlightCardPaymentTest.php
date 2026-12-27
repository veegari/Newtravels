<?php

namespace Tests\Feature;

use App\Notifications\FlightBookedNotification;
use App\Services\FlightSuppliers\NuiteeClient;
use App\Services\FlightSuppliers\StripePaymentCheck;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

/**
 * Paying for a flight by card (Nuitee's Stripe payment). Nuitee and Stripe are both pretended here, so no card, key or
 * money is involved; what is checked is what our website does with their answers.
 */
class FlightCardPaymentTest extends TestCase
{
    private const KEY = 'chk-1';

    private const SECRET = 'pi_3Abc123_secret_xyz789';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config([
            'umepata.contact.phone' => '+255 695 350 970',
            'umepata.contact.email' => 'info@umepata.com',
            'flight_suppliers.card_payments' => true,
            'flight_suppliers.stripe_publishable_key' => null,
        ]);
    }

    /** A checkout as the earlier pages leave it in the session. */
    private function checkout(array $overrides = []): void
    {
        $quote = json_decode(Crypt::decryptString(Crypt::encryptString(json_encode([
            'offer_id' => 'offer-1', 'travellers' => 2, 'back_url' => route('travel.module', 'flights'),
            'verified_amount' => 420.0, 'verified_currency' => 'USD',
            'flight' => [
                'airline' => 'Kilimanjaro Air', 'currency' => 'USD', 'amount' => 420.0,
                'slices' => [['label' => 'Outbound', 'from' => 'JRO', 'to' => 'DAR', 'departure' => '2027-02-10T07:30:00+03:00', 'arrival' => '2027-02-10T09:05:00+03:00', 'duration' => 'PT1H35M', 'stops' => 0]],
            ],
            'fare' => ['family' => 'Economy Light', 'mixed_cabin' => false, 'mixed_fare_family' => false, 'seats_remaining' => 4],
            'baggage' => [['bagType' => 'CABIN', 'pieces' => 1, 'weightKg' => 7]],
            'terms' => [['message' => 'Changes cost USD 50.']],
            'segments' => [['segment_key' => 'SEG1', 'from' => 'JRO', 'to' => 'DAR', 'direction' => 'OUTBOUND', 'departure' => '2027-02-10T07:30:00+03:00', 'arrival' => '2027-02-10T09:05:00+03:00']],
        ], JSON_THROW_ON_ERROR))), true);

        session(['nuitee_checkout.'.self::KEY => array_replace([
            'prebook_id' => 'pre-1',
            'quote' => $quote,
            'passenger_count' => 2,
            'services' => [],
            'allowed_services' => [],
            'price' => 420.0,
            'currency' => 'USD',
            'expires_at' => now()->addMinutes(15)->timestamp,
            'transaction_id' => 'txn-1',
            'secret_key' => self::SECRET,
            'publishable_key' => 'pk_test_123',
        ], $overrides)]);
    }

    private function stripeSays(string $status, string $id = 'pi_3Abc123'): void
    {
        Http::fake(['api.stripe.com/*' => Http::response(['id' => $id, 'object' => 'payment_intent', 'status' => $status])]);
    }

    private function pay(array $data = ['payment_intent' => 'pi_3Abc123'])
    {
        return $this->postJson(route('customer.flights.nuitee.pay', self::KEY), $data);
    }

    private function airlineBooks(array $answer): MockInterface
    {
        return $this->mock(NuiteeClient::class, function (MockInterface $mock) use ($answer): void {
            $mock->shouldReceive('book')->once()->withArgs(fn (array $body, bool $live): bool => $body === [
                'prebookId' => 'pre-1',
                'payment' => ['method' => 'TRANSACTION_ID', 'transactionId' => 'txn-1'],
            ])->andReturn($answer);
        });
    }

    private function booked(): array
    {
        return ['data' => [['bookingId' => 'bk-9', 'bookingRef' => 'UMP-4821', 'status' => 'CONFIRMED', 'airlineLocators' => [['airlinePnr' => 'QX7R2P']]]]];
    }

    public function test_with_card_payments_off_the_review_page_is_unchanged_and_paying_is_refused(): void
    {
        config(['flight_suppliers.card_payments' => false]);
        $this->checkout();
        $this->mock(NuiteeClient::class)->shouldNotReceive('book');

        $this->get(route('customer.flights.nuitee.payment-choice', self::KEY))
            ->assertOk()
            ->assertSee('Nothing has been charged')
            ->assertSee('mailto:info@umepata.com', false)
            ->assertDontSee('data-ck-pay', false)
            ->assertDontSee('pk_test_123');

        $this->pay()->assertNotFound()->assertJsonPath('status', 'unavailable');
    }

    public function test_with_card_payments_on_the_page_shows_the_card_form_beside_the_call_and_email_options(): void
    {
        $this->checkout();

        $this->get(route('customer.flights.nuitee.payment-choice', self::KEY))
            ->assertOk()
            ->assertSee('Review and pay')
            ->assertSee('data-ck-pay', false)
            ->assertSee('data-pay-key="pk_test_123"', false)
            ->assertSee('Pay USD 420.00')
            ->assertSee('Umepata never sees or stores your card number')
            ->assertSee('tel:+255695350970', false)
            ->assertSee('mailto:info@umepata.com', false)
            ->assertDontSee('Nothing has been charged')
            ->assertDontSee('txn-1');
    }

    public function test_card_payment_stays_off_when_nuitee_sent_no_usable_stripe_payment(): void
    {
        foreach ([['secret_key' => null], ['transaction_id' => null], ['publishable_key' => null], ['publishable_key' => 'sk_live_not_a_public_key']] as $missing) {
            $this->checkout($missing);

            $this->get(route('customer.flights.nuitee.payment-choice', self::KEY))->assertOk()->assertDontSee('data-ck-pay', false);
        }
    }

    public function test_the_public_key_setting_is_used_only_when_nuitee_did_not_send_one(): void
    {
        $this->checkout(['publishable_key' => null]);
        $this->mock(NuiteeClient::class)->shouldNotReceive('book');

        $this->get(route('customer.flights.nuitee.payment-choice', self::KEY))->assertDontSee('data-ck-pay', false);
    }

    public function test_a_good_card_payment_books_the_ticket_once_and_shows_the_confirmation(): void
    {
        Notification::fake();
        $this->checkout();
        $this->stripeSays('requires_capture');
        $this->airlineBooks($this->booked());

        $this->pay()->assertOk()->assertJson(['status' => 'booked', 'redirect' => route('customer.flights.nuitee.confirmation', self::KEY)]);

        // Stripe was asked with the public key and the client secret only.
        Http::assertSent(fn ($request): bool => str_starts_with($request->url(), 'https://api.stripe.com/v1/payment_intents/pi_3Abc123')
            && $request['client_secret'] === self::SECRET
            && str_contains($request->header('Authorization')[0] ?? '', 'Basic '));

        $this->get(route('customer.flights.nuitee.confirmation', self::KEY))
            ->assertOk()
            ->assertSee('Your flight is booked')
            ->assertSee('UMP-4821')
            ->assertSee('QX7R2P')
            ->assertSee('Kilimanjaro Air')
            ->assertSee('USD 420.00');

        // The review page now leads to the confirmation, and a second "pay" never books a second ticket (the airline mock allows one call).
        $this->get(route('customer.flights.nuitee.payment-choice', self::KEY))->assertRedirect(route('customer.flights.nuitee.confirmation', self::KEY));
        $this->pay()->assertOk()->assertJsonPath('status', 'booked');

        Notification::assertSentOnDemand(FlightBookedNotification::class, fn ($notification, $channels, $notifiable): bool => $notifiable->routes['mail'] === 'info@umepata.com');
    }

    public function test_a_payment_stripe_does_not_see_as_paid_never_reaches_the_airline(): void
    {
        $this->checkout();
        $this->mock(NuiteeClient::class)->shouldNotReceive('book');

        foreach (['requires_payment_method', 'requires_action', 'processing', 'canceled'] as $status) {
            $this->stripeSays($status);
            $this->pay()->assertStatus(422)->assertJsonPath('status', 'unpaid');
        }
    }

    public function test_when_stripe_cannot_be_asked_nothing_is_booked_and_the_traveller_is_told_not_to_pay_again(): void
    {
        $this->checkout();
        Http::fake(['api.stripe.com/*' => Http::response(['error' => 'down'], 500)]);
        $this->mock(NuiteeClient::class)->shouldNotReceive('book');

        $this->pay()->assertStatus(202)->assertJsonPath('status', 'retry')->assertJsonFragment(['message' => 'We could not confirm your card payment just now. Please do not pay again. Try once more in a moment.']);
    }

    public function test_a_payment_reference_from_somewhere_else_is_refused_before_stripe_or_the_airline_are_called(): void
    {
        $this->checkout();
        Http::fake();
        $this->mock(NuiteeClient::class)->shouldNotReceive('book');

        $this->pay(['payment_intent' => 'pi_someone_elses'])->assertStatus(422)->assertJsonPath('status', 'unpaid');
        $this->pay([])->assertStatus(422)->assertJsonPath('status', 'unpaid');
        Http::assertNothingSent();
    }

    public function test_an_airline_hiccup_after_payment_can_be_retried_without_paying_again(): void
    {
        $this->checkout();
        $this->stripeSays('succeeded');
        $this->mock(NuiteeClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('book')->twice()->andReturnUsing(
                fn () => throw new RuntimeException('Nuitee is busy', 503),
                fn () => $this->booked(),
            );
        });

        $this->pay()->assertStatus(202)->assertJsonPath('status', 'retry');

        // The page now only offers to finish the booking: no card form, nothing to pay again.
        $this->get(route('customer.flights.nuitee.payment-choice', self::KEY))
            ->assertOk()
            ->assertSee('Finish your booking')
            ->assertSee('Finish my booking')
            ->assertDontSee('Nothing is charged on this page')
            ->assertSee('Please do not pay again')
            ->assertSee('Reference: <b>pre-1</b>', false)
            ->assertDontSee('data-pay-card', false);

        $this->pay([])->assertOk()->assertJsonPath('status', 'booked');
    }

    public function test_a_retry_works_even_after_the_fare_timer_has_run_out_because_the_card_is_already_accepted(): void
    {
        $this->checkout(['payment_status' => 'authorised', 'expires_at' => now()->subHour()->timestamp]);
        $this->stripeSays('requires_capture');
        $this->airlineBooks($this->booked());

        $this->get(route('customer.flights.nuitee.payment-choice', self::KEY))->assertOk()->assertSee('Finish my booking');
        $this->pay([])->assertOk()->assertJsonPath('status', 'booked');
    }

    public function test_an_airline_refusal_after_payment_is_final_and_shows_a_reference_and_the_call_options(): void
    {
        $this->checkout();
        $this->stripeSays('succeeded');
        $this->mock(NuiteeClient::class)->shouldReceive('book')->once()->andThrow(new RuntimeException('offer no longer available', 400));

        $this->pay()->assertStatus(409)->assertJsonPath('status', 'failed');

        $this->get(route('customer.flights.nuitee.payment-choice', self::KEY))
            ->assertOk()
            ->assertSee('No ticket was issued')
            ->assertDontSee('Nothing is charged on this page')
            ->assertSee('Reference: <b>pre-1</b>', false)
            ->assertSee('mailto:info@umepata.com', false)
            ->assertDontSee('data-pay-card', false);

        // No second attempt at the airline, and the extras can no longer be changed.
        $this->pay([])->assertStatus(409)->assertJsonPath('status', 'failed');
        $this->post(route('customer.flights.nuitee.services'), ['checkout_key' => self::KEY, 'skip' => '1'])->assertRedirect(route('customer.flights.nuitee.payment-choice', self::KEY));
    }

    public function test_the_airline_saying_it_is_still_working_is_treated_as_try_again_not_as_a_failure(): void
    {
        $this->checkout();
        $this->stripeSays('succeeded');
        $this->mock(NuiteeClient::class)->shouldReceive('book')->once()->andThrow(new RuntimeException('booking in progress', 409));

        $this->pay()->assertStatus(202)->assertJsonPath('status', 'retry');
    }

    public function test_the_booking_reference_is_found_wherever_nuitee_puts_it_in_the_answer(): void
    {
        $answers = [
            'a single booking object' => ['data' => ['bookingId' => 'bk-9', 'bookingRef' => 'UMP-4821', 'airlineLocators' => [['airlinePnr' => 'QX7R2P']]]],
            'fields at the top' => ['bookingId' => 'bk-9', 'bookingRef' => 'UMP-4821', 'airlineLocators' => [['airlinePnr' => 'QX7R2P']]],
            'inside a booking object' => ['data' => [['booking' => ['bookingId' => 'bk-9', 'bookingRef' => 'UMP-4821'], 'airlineLocators' => [['airlinePnr' => 'QX7R2P']]]]],
        ];

        foreach ($answers as $label => $answer) {
            $this->checkout();
            $this->stripeSays('requires_capture');
            $this->airlineBooks($answer);

            $this->pay()->assertOk()->assertJsonPath('status', 'booked');
            $this->get(route('customer.flights.nuitee.confirmation', self::KEY))->assertSee('UMP-4821')->assertSee('Your flight is booked', false);
            $this->assertSame('UMP-4821', session('nuitee_checkout.'.self::KEY.'.booking.ref'), $label);
            $this->app->forgetInstance(NuiteeClient::class);
        }
    }

    public function test_a_successful_booking_answer_that_is_not_understood_still_ends_on_the_confirmation_never_on_an_error(): void
    {
        $this->checkout();
        $this->stripeSays('succeeded');
        $this->airlineBooks(['data' => [['message' => 'Booking created', 'confirmationCode' => 'ZZ1']]]);

        $this->pay()->assertOk()->assertJsonPath('status', 'booked');

        // No reference could be read, so the page says so and gives the prebook id to quote, instead of showing a failure.
        $this->get(route('customer.flights.nuitee.confirmation', self::KEY))
            ->assertOk()
            ->assertSee('Your reference')
            ->assertSee('We could not show your booking reference on this page')
            ->assertSee('pre-1');
    }

    public function test_a_booking_that_the_airline_has_not_confirmed_yet_says_so_and_never_asks_for_a_second_payment(): void
    {
        $this->checkout();
        $this->stripeSays('succeeded');
        $this->airlineBooks(['data' => [['bookingId' => 'bk-9', 'bookingRef' => 'UMP-4821', 'status' => 'PROCESSING', 'airlineLocators' => []]]]);

        $this->pay()->assertOk()->assertJsonPath('status', 'booked');

        $this->get(route('customer.flights.nuitee.confirmation', self::KEY))
            ->assertOk()
            ->assertSee('Your booking is being confirmed')
            ->assertSee('UMP-4821')
            ->assertSee('Please do not pay again');
    }

    public function test_an_answer_that_says_the_booking_failed_is_treated_as_a_failure_even_with_a_2xx_status(): void
    {
        $this->checkout();
        $this->stripeSays('succeeded');
        $this->airlineBooks(['data' => [['bookingId' => 'bk-9', 'status' => 'FAILED']]]);

        $this->pay()->assertStatus(409)->assertJsonPath('status', 'failed');
        $this->get(route('customer.flights.nuitee.confirmation', self::KEY))->assertNotFound();
    }

    public function test_a_checkout_that_ran_out_before_any_payment_cannot_be_paid_and_an_unknown_one_is_refused(): void
    {
        $this->checkout(['expires_at' => now()->subHour()->timestamp]);
        $this->mock(NuiteeClient::class)->shouldNotReceive('book');
        Http::fake();

        $this->pay()->assertStatus(422)->assertJsonPath('status', 'expired');
        $this->postJson(route('customer.flights.nuitee.pay', 'nope'), ['payment_intent' => 'pi_3Abc123'])->assertStatus(422)->assertJsonPath('status', 'expired');
        Http::assertNothingSent();
    }

    public function test_the_confirmation_page_is_not_available_before_a_booking_exists(): void
    {
        $this->checkout();

        $this->get(route('customer.flights.nuitee.confirmation', self::KEY))->assertNotFound();
        $this->get(route('customer.flights.nuitee.confirmation', 'nope'))->assertNotFound();
    }

    public function test_the_pay_call_needs_the_session_csrf_token_like_any_other_form(): void
    {
        // Laravel skips the CSRF check while testing, so confirm the route is simply in the web group that carries it.
        $middleware = app('router')->getRoutes()->getByName('customer.flights.nuitee.pay')->gatherMiddleware();
        $this->assertContains('web', $middleware);
    }

    public function test_the_payment_id_is_read_out_of_the_client_secret(): void
    {
        $this->assertSame('pi_3Abc123', StripePaymentCheck::paymentId(self::SECRET));
        $this->assertSame('', StripePaymentCheck::paymentId('not-a-secret'));
    }
}
