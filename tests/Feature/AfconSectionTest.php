<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The Pamoja AFCON 2027 section on the homepage: a call to action and a small travel pack of links.
 * It counts down to the opening match (19 June 2027), says "on now" until the final (17 July 2027)
 * and then disappears by itself. The days are counted in Tanzania time.
 */
class AfconSectionTest extends TestCase
{
    private const TZ = 'Africa/Dar_es_Salaam';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function at(string $moment): void
    {
        $this->travelTo(Carbon::parse($moment, self::TZ));
    }

    public function test_it_counts_the_days_to_the_opening_match(): void
    {
        $this->at('2027-06-09 15:00');

        $this->get('/')->assertOk()
            ->assertSee('id="afcon-2027"', false)
            ->assertSee('data-afcon-phase="upcoming"', false)
            ->assertSee('data-afcon-days="10"', false)
            ->assertSee('days to go')
            ->assertSee('Come <em>together</em> for AFCON 2027', false)
            ->assertSee('19 June 2027')
            ->assertSee('17 July 2027');
    }

    public function test_the_last_day_says_day_not_days(): void
    {
        // Late evening before the opening match: still one day to go, even though it is nearly midnight.
        $this->at('2027-06-18 23:30');

        $this->get('/')->assertOk()
            ->assertSee('data-afcon-days="1"', false)
            ->assertSee('day to go')
            ->assertDontSee('days to go');
    }

    public function test_it_says_on_now_while_the_tournament_runs(): void
    {
        foreach (['2027-06-19 09:00', '2027-07-01 12:00', '2027-07-17 22:00'] as $moment) {
            $this->at($moment);

            $this->get('/')->assertOk()
                ->assertSee('data-afcon-phase="live"', false)
                ->assertSee('On now')
                ->assertDontSee('class="afcon-days"', false);
        }
    }

    public function test_it_disappears_after_the_final(): void
    {
        $this->at('2027-07-18 08:00');

        $this->get('/')->assertOk()
            ->assertDontSee('id="afcon-2027"', false)
            ->assertDontSee('PAMOJA AFCON 2027');
    }

    public function test_it_can_be_switched_off(): void
    {
        $this->at('2027-06-09 15:00');
        config(['umepata.afcon.enabled' => false]);

        $this->get('/')->assertOk()->assertDontSee('id="afcon-2027"', false);
    }

    public function test_a_broken_date_in_the_settings_does_not_break_the_homepage(): void
    {
        config(['umepata.afcon.start' => 'not a date']);

        $this->get('/')->assertOk()->assertDontSee('id="afcon-2027"', false);
    }

    public function test_the_pack_links_to_the_modules_and_the_search(): void
    {
        $this->at('2027-06-09 15:00');

        $page = $this->get('/')->assertOk();

        foreach (['hotels', 'vacation-rentals', 'tours'] as $module) {
            $page->assertSee('class="afcon-item" href="'.route('travel.module', $module).'"', false);
        }

        $page->assertSee('class="afcon-item" href="#search"', false)
            ->assertSee('class="afcon-btn afcon-btn-primary" href="#search"', false)
            ->assertSee('YOUR AFCON TRAVEL PACK');
    }

    public function test_it_sits_at_the_bottom_of_the_homepage_after_the_featured_sections(): void
    {
        $this->at('2027-06-09 15:00');

        $this->get('/')->assertOk()
            ->assertSeeInOrder(['id="search"', 'id="featured"', 'id="afcon-2027"'], false);
    }

    public function test_it_names_only_what_is_confirmed_and_does_not_pretend_to_sell_tickets(): void
    {
        $this->at('2027-06-09 15:00');

        $this->get('/')->assertOk()
            ->assertSee('Kenya, Tanzania and Uganda')
            ->assertSee('Dar es Salaam')
            ->assertSee('Arusha')
            ->assertSee('Zanzibar')
            ->assertSee('does not sell match tickets')
            ->assertSee('not affiliated with CAF');
    }
}
