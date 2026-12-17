<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The green footer with rounded top corners that rises over the end of every storefront page.
 * (The rising itself is CSS and a small script, so here we check the parts the page is built from.)
 */
class SiteFooterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_the_page_sits_in_its_own_layer_above_the_footer(): void
    {
        foreach (['/', '/houses', '/flights'] as $url) {
            $page = $this->get($url)->assertOk();

            // The header and the page content live in the layer that stays in place; the shade and the footer follow it.
            $page->assertSeeInOrder(['data-footer-under', 'class="site-header"', 'class="uf-shade"', 'id="site-footer"', 'data-back-to-top'], false);
            $this->assertSame(1, substr_count($page->getContent(), 'data-footer-under'), $url.' has one page layer');
            $this->assertSame(1, substr_count($page->getContent(), '<footer'), $url.' has one footer');
        }

        $this->get('/')->assertSeeInOrder(['data-footer-under', 'Featured vacation rentals', 'class="uf-shade"', 'id="site-footer"'], false);
    }

    public function test_the_old_footer_is_gone(): void
    {
        $this->get('/')->assertOk()
            ->assertDontSee('class="site-footer"', false)
            ->assertDontSee('footer-cta-wrap', false);
    }

    public function test_footer_links_reach_every_module_page(): void
    {
        $footer = $this->footer($this->get('/')->assertOk()->getContent());

        foreach (['vacation-rentals', 'houses', 'hotels', 'flights', 'tours'] as $module) {
            $this->assertStringContainsString('href="'.route('travel.module', $module).'"', $footer, 'Footer link for '.$module);
        }

        $this->assertStringContainsString('href="'.route('home').'#search"', $footer);
        $this->assertStringContainsString('href="'.route('customer.signup').'"', $footer);
        $this->assertStringContainsString('href="'.route('login').'"', $footer);
        // Links in the footer are plain links: the "you are here" mark belongs to the header menu only.
        $this->assertStringNotContainsString('aria-current', $footer);
    }

    public function test_contact_details_in_the_footer_come_from_the_site_settings(): void
    {
        $footer = $this->footer($this->get('/')->assertOk()->getContent());

        $this->assertStringContainsString('Talk to us', $footer);
        $this->assertStringContainsString('href="tel:+255695350970"', $footer);
        $this->assertStringContainsString('+255 695 350 970', $footer);
        $this->assertStringContainsString('href="mailto:info@umepata.com"', $footer);

        config(['umepata.contact.phone' => '+255700000000', 'umepata.contact.email' => 'sales@example.test']);
        $footer = $this->footer($this->get('/')->assertOk()->getContent());

        $this->assertStringContainsString('href="tel:+255700000000"', $footer);
        $this->assertStringContainsString('+255 700 000 000', $footer);
        $this->assertStringContainsString('href="mailto:sales@example.test"', $footer);
        $this->assertStringNotContainsString('695350970', $footer);
    }

    public function test_a_phone_number_in_another_shape_is_shown_as_it_was_saved(): void
    {
        config(['umepata.contact.phone' => '+1 (202) 555-0100', 'umepata.contact.email' => '']);
        $footer = $this->footer($this->get('/')->assertOk()->getContent());

        $this->assertStringContainsString('href="tel:+12025550100"', $footer);
        $this->assertStringContainsString('+1 (202) 555-0100', $footer);
        $this->assertStringNotContainsString('mailto:', $footer, 'No email saved, so no email card');
    }

    public function test_without_contact_details_the_footer_leaves_out_the_contact_card(): void
    {
        config(['umepata.contact.phone' => '', 'umepata.contact.email' => '']);
        $footer = $this->footer($this->get('/')->assertOk()->getContent());

        $this->assertStringNotContainsString('Talk to us', $footer);
        $this->assertStringNotContainsString('tel:', $footer);
        $this->assertStringContainsString('Explore', $footer, 'The rest of the footer is still there');
    }

    public function test_the_footer_styles_and_script_are_part_of_the_build(): void
    {
        $this->assertStringContainsString('@import "./site-footer.css";', file_get_contents(resource_path('css/app.css')));
        $this->assertStringContainsString("import './site-footer';", file_get_contents(resource_path('js/app.js')));
        $this->assertFileExists(resource_path('css/site-footer.css'));
        $this->assertFileExists(resource_path('js/site-footer.js'));
    }

    /** The footer element alone. */
    private function footer(string $html): string
    {
        $start = strpos($html, '<footer');
        $this->assertNotFalse($start, 'The page has a footer');

        return substr($html, $start, strpos($html, '</footer>', $start) - $start);
    }
}
