<?php

namespace Tests\Unit;

use App\Support\CountryList;
use PHPUnit\Framework\TestCase;

class CountryListTest extends TestCase
{
    public function test_popular_countries_come_first_and_the_rest_are_alphabetical(): void
    {
        $names = CountryList::names();

        $this->assertSame(['TZ', 'KE', 'UG', 'RW', 'BI', 'ZA', 'GB', 'US'], array_slice(array_keys($names), 0, 8));
        $this->assertSame('Tanzania', $names['TZ']);

        $rest = array_slice(array_values($names), 8);
        $sorted = $rest;
        sort($sorted, SORT_NATURAL | SORT_FLAG_CASE);
        $this->assertSame('Afghanistan', $rest[0]);
        $this->assertSame($sorted, $rest);
        $this->assertCount(count($rest), array_unique($rest));
    }

    public function test_every_code_is_two_letters_and_has_a_dial_code(): void
    {
        foreach (CountryList::names() as $code => $name) {
            $this->assertMatchesRegularExpression('/^[A-Z]{2}$/', $code);
            $this->assertMatchesRegularExpression('/^\d{1,4}$/', (string) CountryList::dialCode($code), $name);
        }
    }

    public function test_the_phone_labels_show_the_dial_code(): void
    {
        $this->assertSame('Tanzania (+255)', CountryList::dialing()['TZ']);
        $this->assertSame('Kenya (+254)', CountryList::dialing()['KE']);
    }

    public function test_lookups_are_case_insensitive_and_forgiving(): void
    {
        $this->assertSame('255', CountryList::dialCode('tz'));
        $this->assertSame('Tanzania', CountryList::name('tz'));
        $this->assertNull(CountryList::dialCode('ZZ'));
        $this->assertNull(CountryList::name('ZZ'));
    }

    public function test_a_shared_dial_code_prefers_the_popular_country(): void
    {
        $this->assertSame('TZ', CountryList::codeForDial('255'));
        $this->assertSame('US', CountryList::codeForDial('1'));
        $this->assertSame('GB', CountryList::codeForDial('44'));
        $this->assertNull(CountryList::codeForDial('99999'));
    }
}
