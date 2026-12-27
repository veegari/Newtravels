<?php

namespace Tests\Feature;

use App\Services\FlightSuppliers\NuiteeClient;
use Illuminate\Support\Facades\Crypt;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Walks the four-page flight checkout (details, seats and extras, review) with a pretend airline, so the pages,
 * validation and what is sent to the airline are all covered without calling the real Nuitee service.
 */
class FlightCheckoutPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['umepata.contact.phone' => '+255 695 350 970', 'umepata.contact.email' => 'info@umepata.com']);
    }

    private function token(array $overrides = []): string
    {
        return Crypt::encryptString(json_encode(array_replace([
            'offer_id' => 'offer-1',
            'session_id' => 'sess-1',
            'expires_at' => now()->addMinutes(15)->timestamp,
            'original_amount' => 420.0,
            'original_currency' => 'USD',
            'travellers' => 2,
            'flight' => [
                'airline' => 'Kilimanjaro Air',
                'currency' => 'USD',
                'amount' => 420.0,
                'slices' => [
                    ['label' => 'Outbound', 'from' => 'JRO', 'to' => 'DAR', 'departure' => '2027-02-10T07:30:00+03:00', 'arrival' => '2027-02-10T09:05:00+03:00', 'duration' => 'PT1H35M', 'stops' => 0],
                ],
            ],
        ], $overrides), JSON_THROW_ON_ERROR));
    }

    /** The search token with an airline logo address added to the flight, as the results page now does. */
    private function tokenWithLogo(string $logo): string
    {
        $quote = json_decode(Crypt::decryptString($this->token()), true);
        $quote['flight']['logo'] = $logo;

        return Crypt::encryptString(json_encode($quote, JSON_THROW_ON_ERROR));
    }

    /** What the details form posts back: the search token plus everything select() adds once the airline has verified the fare. */
    private function verifiedToken(float $total = 420.0, bool $passport = true, array $overrides = []): string
    {
        $quote = json_decode(Crypt::decryptString($this->token()), true);

        return Crypt::encryptString(json_encode(array_replace($quote, [
            'back_url' => route('travel.module', 'flights'),
            'verified_amount' => $total,
            'verified_currency' => 'USD',
            'price_changed' => $total !== 420.0,
            'changes' => [],
            'requires_acceptance' => $total !== 420.0,
            'verified_at' => now()->timestamp,
            'fare' => ['family' => 'Economy Light', 'mixed_cabin' => false, 'mixed_fare_family' => false, 'seats_remaining' => 4],
            'baggage' => [['bagType' => 'CABIN', 'pieces' => 1, 'weightKg' => 7]],
            'terms' => [['message' => 'Changes cost USD 50.']],
            'booking_requirements' => ['document' => $passport ? 'required' : 'none'],
            'segments' => [['segment_key' => 'SEG1', 'from' => 'JRO', 'to' => 'DAR', 'direction' => 'OUTBOUND', 'departure' => '2027-02-10T07:30:00+03:00', 'arrival' => '2027-02-10T09:05:00+03:00']],
        ], $overrides), JSON_THROW_ON_ERROR));
    }

    private function verified(float $total = 420.0, bool $passport = true): array
    {
        return ['data' => [[
            'journey' => [
                'pricing' => ['display' => ['total' => $total, 'currency' => 'USD']],
                'fare' => ['family' => 'Economy Light', 'seatsRemaining' => 4],
                'baggage' => ['included' => [['bagType' => 'CABIN', 'pieces' => 1, 'weightKg' => 7]]],
                'terms' => ['summary' => [['message' => 'Changes cost USD 50.']]],
                'bookingRequirements' => ['document' => $passport ? 'required' : 'none'],
                'segments' => [['segmentKey' => 'SEG1', 'originCode' => 'JRO', 'destinationCode' => 'DAR', 'direction' => 'OUTBOUND', 'departureTime' => '2027-02-10T07:30:00+03:00', 'arrivalTime' => '2027-02-10T09:05:00+03:00']],
            ],
        ]]];
    }

    private function seatGroup(): array
    {
        $seats = [];
        foreach ([12, 13, 14] as $row) {
            foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $column) {
                $seats[] = [
                    'serviceId' => "seat-{$row}{$column}",
                    'name' => "Seat {$row}{$column}",
                    'pricing' => ['display' => ['amount' => $row === 12 ? 25.0 : 10.0, 'currency' => 'USD']],
                    'metadata' => ['seat' => ['seatRow' => $row, 'seatColumn' => $column, 'seatNumber' => "{$row}{$column}", 'available' => ! ($row === 13 && $column === 'B'), 'seatType' => $row === 12 ? 'EXIT_ROW' : 'STANDARD']],
                ];
            }
        }

        return ['type' => 'SEAT', 'segmentKey' => 'SEG1', 'services' => $seats];
    }

    private function baggageGroup(): array
    {
        return ['type' => 'BAGGAGE', 'segmentKey' => 'SEG1', 'services' => [
            ['serviceId' => 'bag-23', 'name' => 'Extra bag 23 kg', 'pricing' => ['display' => ['amount' => 30.0, 'currency' => 'USD']]],
            ['serviceId' => 'bag-32', 'name' => 'Extra bag 32 kg', 'pricing' => ['display' => ['amount' => 45.0, 'currency' => 'USD']]],
        ]];
    }

    private function prebooked(array $groups, array $payment = []): array
    {
        return ['data' => [['prebookId' => 'pre-1', 'price' => 420.0, 'currency' => 'USD', 'servicesAttachable' => ['groups' => $groups]] + $payment]];
    }

    private function fakeAirline(array $verified, array $prebook, ?array $attached = null): MockInterface
    {
        return $this->mock(NuiteeClient::class, function (MockInterface $mock) use ($verified, $prebook, $attached): void {
            $mock->shouldReceive('verify')->andReturn($verified);
            $mock->shouldReceive('prebook')->andReturn($prebook);
            if ($attached !== null) {
                $mock->shouldReceive('attachServices')->andReturn($attached);
            }
        });
    }

    private function details(array $overrides = []): array
    {
        $traveller = fn (string $first, string $last): array => [
            'first_name' => $first, 'last_name' => $last, 'birthday' => '1990-05-04', 'gender' => 'F', 'nationality' => 'TZ',
            'document_number' => 'TAB123456', 'document_expiry' => now()->addYears(3)->toDateString(), 'document_issue_country' => 'TZ',
        ];

        return array_replace_recursive([
            'verified_token' => $this->verifiedToken(),
            'contact' => ['first_name' => 'Amina', 'last_name' => 'Juma', 'email' => 'amina@example.com', 'phone_country_code' => '255', 'phone_number' => '0712 345 678'],
            'passengers' => [$traveller('Amina', 'Juma'), $traveller('Baraka', 'Juma')],
        ], $overrides);
    }

    public function test_details_page_shows_the_ticket_steps_timer_and_one_form_card_per_traveller(): void
    {
        $this->fakeAirline($this->verified(), $this->prebooked([]));

        $response = $this->post(route('customer.flights.nuitee.select'), ['checkout_token' => $this->token()]);

        $response->assertOk()
            ->assertSee('Kilimanjaro Air')
            ->assertSee('Economy Light')
            ->assertSee('Contact details')
            ->assertSee('Traveller 1')
            ->assertSee('Traveller 2')
            ->assertSee('Lead traveller')
            ->assertSee('Tanzania (+255)', false)
            ->assertSee('passengers[1][document_number]', false)
            ->assertSee('data-ck-timer', false)
            ->assertSee('Seats &amp; extras', false)
            ->assertDontSee('Pay now');
    }

    public function test_the_ticket_shows_the_airline_logo_and_keeps_the_letters_if_it_cannot_load(): void
    {
        $this->fakeAirline($this->verified(), $this->prebooked([]));
        $logo = 'https://assets.duffel.com/img/airlines/for-light-background/full-color-logo/QM.svg';

        $this->post(route('customer.flights.nuitee.select'), ['checkout_token' => $this->tokenWithLogo($logo)])
            ->assertOk()
            ->assertSee('<img src="'.$logo.'" alt="" referrerpolicy="no-referrer" onerror="this.remove()">', false)
            ->assertSee('<span>KA</span>', false);
    }

    public function test_a_ticket_without_a_logo_or_with_an_insecure_one_shows_only_the_letters(): void
    {
        $this->fakeAirline($this->verified(), $this->prebooked([]));

        // The default token has no logo at all (as tokens made before logos existed).
        $this->post(route('customer.flights.nuitee.select'), ['checkout_token' => $this->token()])
            ->assertOk()
            ->assertDontSee('ck-airline-mark"><span>KA</span><img', false)
            ->assertSee('<span>KA</span>', false);

        $this->fakeAirline($this->verified(), $this->prebooked([]));
        $this->post(route('customer.flights.nuitee.select'), ['checkout_token' => $this->tokenWithLogo('http://insecure.example/x.svg')])
            ->assertOk()
            ->assertDontSee('insecure.example', false);
    }

    public function test_passport_fields_only_appear_when_the_airline_asks_for_a_document(): void
    {
        $this->fakeAirline($this->verified(420.0, false), $this->prebooked([]));

        $this->post(route('customer.flights.nuitee.select'), ['checkout_token' => $this->token()])
            ->assertOk()
            ->assertDontSee('passengers[0][document_number]', false);
    }

    public function test_a_changed_price_must_be_accepted_before_going_on(): void
    {
        $this->fakeAirline($this->verified(465.0), $this->prebooked([]));

        $page = $this->post(route('customer.flights.nuitee.select'), ['checkout_token' => $this->token()]);
        $page->assertOk()->assertSee('accept_price_change', false)->assertSee('465.00');
    }

    public function test_the_back_link_only_ever_points_at_our_own_search_page(): void
    {
        $this->fakeAirline($this->verified(), $this->prebooked([]));

        $own = url('/search/flights').'?origin=JRO&destination=DAR';
        $this->from($own)->post(route('customer.flights.nuitee.select'), ['checkout_token' => $this->token()])
            ->assertSee(e($own), false);

        $this->from('https://evil.example/phish')->post(route('customer.flights.nuitee.select'), ['checkout_token' => $this->token()])
            ->assertDontSee('evil.example')
            ->assertSee(route('travel.module', 'flights'), false);
    }

    public function test_mistakes_are_explained_in_plain_words_and_what_was_typed_is_kept(): void
    {
        $this->fakeAirline($this->verified(), $this->prebooked([]));

        $page = $this->post(route('customer.flights.nuitee.passengers'), $this->details([
            'contact' => ['email' => 'not-an-email'],
            'passengers' => [1 => ['birthday' => '2020-01-01']],
        ]));

        $page->assertOk()
            ->assertSee('contact email', false)
            ->assertSee('Online booking is for travellers aged 12 and over')
            ->assertDontSee('passengers.1.birthday')
            ->assertSee('not-an-email', false)
            ->assertSee('Baraka', false);
    }

    public function test_the_phone_number_is_cleaned_before_it_goes_to_the_airline_and_seats_are_offered(): void
    {
        $this->mock(NuiteeClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('prebook')->withArgs(function (array $payload): bool {
                return $payload['contact']['phoneNumber'] === '712345678'
                    && $payload['contact']['phoneCountryCode'] === '255'
                    && $payload['passengers'][0]['documentType'] === 'passport'
                    && $payload['passengers'][1]['firstName'] === 'Baraka';
            })->once()->andReturn($this->prebooked([$this->seatGroup(), $this->baggageGroup()]));
        });

        $page = $this->post(route('customer.flights.nuitee.passengers'), $this->details());

        $page->assertOk()
            ->assertSee('Make the trip yours')
            ->assertSee('data-ck-seat', false)
            ->assertSee('data-id="seat-12A"', false)
            ->assertSee('Amina Juma', false)
            ->assertSee('Baraka Juma', false)
            ->assertSee('Extra bag 23 kg')
            ->assertSee('Skip extras');
        // A seat the airline marks unavailable is drawn as taken, so it can never be picked.
        $this->assertStringNotContainsString('data-id="seat-13B"', $page->getContent());
        $this->assertSame(17, preg_match_all('/<button[^>]*\sdata-ck-seat[\s>]/', $page->getContent()));
    }

    /** Seats and bags in the format Nuitee documents: one bundle, each service carrying its own category and segmentKey. */
    public function test_the_cabin_is_drawn_when_the_airline_bundles_seats_and_bags_in_one_group(): void
    {
        $seats = collect($this->seatGroup()['services'])->map(function (array $seat) {
            $seat['category'] = 'seat';
            $seat['segmentKey'] = 'SEG1';
            $seat['passengerType'] = 'ADT';
            $seat['metadata']['seat']['seatType'] = $seat['metadata']['seat']['seatType'] === 'EXIT_ROW' ? 'exit_row' : 'standard';
            $seat['metadata']['seat']['position'] = in_array($seat['metadata']['seat']['seatColumn'], ['A', 'F'], true) ? 'window' : (in_array($seat['metadata']['seat']['seatColumn'], ['C', 'D'], true) ? 'aisle' : 'middle');

            return $seat;
        })->all();
        $bags = collect($this->baggageGroup()['services'])->map(fn (array $bag) => $bag + ['category' => 'baggage', 'segmentKey' => 'SEG1'])->all();
        $bundle = ['services' => array_merge($bags, $seats)]; // no group type at all

        $this->fakeAirline($this->verified(), $this->prebooked([$bundle]));

        $page = $this->post(route('customer.flights.nuitee.passengers'), $this->details());

        $page->assertOk()
            ->assertSee('Choose your seats')
            ->assertSee('Extra baggage')
            ->assertSee('data-id="seat-14C"', false)
            ->assertSee('ck-plane', false)
            ->assertSee('JRO')
            ->assertDontSee('<select', false);
        $this->assertSame(17, preg_match_all('/<button[^>]*\sdata-ck-seat[\s>]/', $page->getContent()));
    }

    public function test_a_fare_without_extras_goes_straight_to_the_review(): void
    {
        $this->fakeAirline($this->verified(), $this->prebooked([]));

        $response = $this->post(route('customer.flights.nuitee.passengers'), $this->details());

        $response->assertRedirect();
        $this->get($response->headers->get('Location'))
            ->assertOk()
            ->assertSee('Review your booking')
            ->assertSee('This fare has no seats or extras to add online.');
    }

    public function test_the_airline_refusing_the_fare_keeps_the_traveller_on_the_form_with_a_clear_message(): void
    {
        $this->mock(NuiteeClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('prebook')->andThrow(new \RuntimeException('supplier said no'));
        });

        $this->post(route('customer.flights.nuitee.passengers'), $this->details())
            ->assertOk()
            ->assertSee('The airline could not reserve this fare')
            ->assertSee('Amina', false);
    }

    public function test_choosing_a_seat_and_a_bag_sends_them_to_the_airline_and_shows_them_on_the_review(): void
    {
        $mock = $this->fakeAirline($this->verified(), $this->prebooked([$this->seatGroup(), $this->baggageGroup()]));
        $mock->shouldReceive('attachServices')->withArgs(function (string $prebookId, array $services): bool {
            $picked = collect($services)->map(fn (array $service): string => $service['passengerIndex'].':'.$service['serviceId'])->sort()->values()->all();

            return $prebookId === 'pre-1' && $picked === ['0:bag-23', '0:seat-14C', '1:seat-14D'];
        })->once()->andReturn(['data' => [['price' => 490.0, 'currency' => 'USD']]]);

        $this->post(route('customer.flights.nuitee.passengers'), $this->details());
        $key = array_key_first(session('nuitee_checkout'));

        $response = $this->post(route('customer.flights.nuitee.services'), [
            'checkout_key' => $key,
            'services' => [0 => [0 => 'seat-14C', 1 => 'seat-14D'], 1 => [0 => 'bag-23']],
        ]);
        $response->assertRedirect(route('customer.flights.nuitee.payment-choice', $key));

        $this->get($response->headers->get('Location'))
            ->assertOk()
            ->assertSee('Seat: 14C')
            ->assertSee('Seat: 14D')
            ->assertSee('Extra baggage: Extra bag 23 kg')
            ->assertSee('Traveller 2')
            ->assertSee('USD 490.00')
            ->assertSee('Nothing has been charged')
            ->assertSee('mailto:info@umepata.com', false)
            ->assertDontSee('Pay now');
    }

    public function test_skip_extras_ignores_whatever_was_picked_and_never_calls_the_airline(): void
    {
        $mock = $this->fakeAirline($this->verified(), $this->prebooked([$this->seatGroup()]));
        $mock->shouldNotReceive('attachServices');

        $this->post(route('customer.flights.nuitee.passengers'), $this->details());
        $key = array_key_first(session('nuitee_checkout'));

        $response = $this->post(route('customer.flights.nuitee.services'), ['checkout_key' => $key, 'skip' => '1', 'services' => [0 => [0 => 'seat-14C']]]);

        $this->get($response->headers->get('Location'))
            ->assertOk()
            ->assertSee('No seats or extras chosen')
            ->assertSee('USD 420.00');
    }

    public function test_the_airline_refusing_the_extras_keeps_the_traveller_on_the_seat_page(): void
    {
        $mock = $this->fakeAirline($this->verified(), $this->prebooked([$this->seatGroup()]));
        $mock->shouldReceive('attachServices')->andThrow(new \RuntimeException('seat taken'));

        $this->post(route('customer.flights.nuitee.passengers'), $this->details());
        $key = array_key_first(session('nuitee_checkout'));

        $this->post(route('customer.flights.nuitee.services'), ['checkout_key' => $key, 'services' => [0 => [0 => 'seat-14C']]])
            ->assertOk()
            ->assertSee('We could not add those extras')
            ->assertSee('data-ck-seat', false);
    }

    public function test_a_service_that_was_never_offered_is_refused(): void
    {
        $this->fakeAirline($this->verified(), $this->prebooked([$this->seatGroup()]));

        $this->post(route('customer.flights.nuitee.passengers'), $this->details());
        $key = array_key_first(session('nuitee_checkout'));

        $this->post(route('customer.flights.nuitee.services'), ['checkout_key' => $key, 'services' => [0 => [0 => 'seat-99Z']]])->assertStatus(422);
        $this->post(route('customer.flights.nuitee.services'), ['checkout_key' => $key, 'services' => [0 => [5 => 'seat-14C']]])->assertStatus(422);
    }

    public function test_an_unknown_or_expired_checkout_is_refused(): void
    {
        $this->get(route('customer.flights.nuitee.payment-choice', 'nope'))->assertStatus(422);

        $this->fakeAirline($this->verified(), $this->prebooked([$this->seatGroup()]));
        $this->post(route('customer.flights.nuitee.passengers'), $this->details());
        $key = array_key_first(session('nuitee_checkout'));
        session(['nuitee_checkout.'.$key.'.expires_at' => now()->subMinute()->timestamp]);

        $this->get(route('customer.flights.nuitee.payment-choice', $key))->assertStatus(422);
    }
    public function test_the_stripe_payment_from_the_prebook_is_kept_on_the_server_and_replaced_after_every_change_of_extras(): void
    {
        $mock = $this->fakeAirline($this->verified(), $this->prebooked([$this->seatGroup()], ['transactionId' => 'txn-1', 'secretKey' => 'pi_1_secret_a', 'publishableKey' => 'pk_test_abc']));
        $mock->shouldReceive('attachServices')->once()->andReturn(['data' => [['price' => 445.0, 'currency' => 'USD', 'transactionId' => 'txn-2', 'secretKey' => 'pi_2_secret_b']]]);

        $this->post(route('customer.flights.nuitee.passengers'), $this->details());
        $key = array_key_first(session('nuitee_checkout'));
        $this->assertSame(['txn-1', 'pi_1_secret_a', 'pk_test_abc'], [session("nuitee_checkout.$key.transaction_id"), session("nuitee_checkout.$key.secret_key"), session("nuitee_checkout.$key.publishable_key")]);

        $this->post(route('customer.flights.nuitee.services'), ['checkout_key' => $key, 'services' => [0 => [0 => 'seat-12A']]]);

        // The newest payment wins; the public key is kept because the extras answer did not repeat it.
        $this->assertSame(['txn-2', 'pi_2_secret_b', 'pk_test_abc'], [session("nuitee_checkout.$key.transaction_id"), session("nuitee_checkout.$key.secret_key"), session("nuitee_checkout.$key.publishable_key")]);
        $this->assertSame(445.0, session("nuitee_checkout.$key.price"));
    }

    public function test_an_answer_for_the_extras_without_a_payment_switches_card_payment_off_instead_of_using_the_old_one(): void
    {
        $mock = $this->fakeAirline($this->verified(), $this->prebooked([$this->seatGroup()], ['transactionId' => 'txn-1', 'secretKey' => 'pi_1_secret_a', 'publishableKey' => 'pk_test_abc']));
        $mock->shouldReceive('attachServices')->once()->andReturn(['data' => [['price' => 445.0, 'currency' => 'USD']]]);

        $this->post(route('customer.flights.nuitee.passengers'), $this->details());
        $key = array_key_first(session('nuitee_checkout'));
        $this->post(route('customer.flights.nuitee.services'), ['checkout_key' => $key, 'services' => [0 => [0 => 'seat-12A']]]);

        $this->assertNull(session("nuitee_checkout.$key.secret_key"));
        $this->assertNull(session("nuitee_checkout.$key.transaction_id"));
    }

    public function test_taking_the_extras_off_again_tells_the_airline_so_the_payment_matches_the_new_total(): void
    {
        $mock = $this->fakeAirline($this->verified(), $this->prebooked([$this->seatGroup()], ['transactionId' => 'txn-1', 'secretKey' => 'pi_1_secret_a', 'publishableKey' => 'pk_test_abc']));
        $mock->shouldReceive('attachServices')->twice()->andReturn(
            ['data' => [['price' => 445.0, 'currency' => 'USD', 'transactionId' => 'txn-2', 'secretKey' => 'pi_2_secret_b']]],
            ['data' => [['price' => 420.0, 'currency' => 'USD', 'transactionId' => 'txn-3', 'secretKey' => 'pi_3_secret_c']]],
        );

        $this->post(route('customer.flights.nuitee.passengers'), $this->details());
        $key = array_key_first(session('nuitee_checkout'));
        $this->post(route('customer.flights.nuitee.services'), ['checkout_key' => $key, 'services' => [0 => [0 => 'seat-12A']]]);
        $this->post(route('customer.flights.nuitee.services'), ['checkout_key' => $key, 'skip' => '1']);

        $this->assertSame('txn-3', session("nuitee_checkout.$key.transaction_id"));
        $this->assertSame(420.0, session("nuitee_checkout.$key.price"));
    }
}
