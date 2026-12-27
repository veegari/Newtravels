<?php

namespace Tests\Unit;

use App\Services\FlightSuppliers\NuiteeBookingAnswer;
use PHPUnit\Framework\TestCase;

class NuiteeBookingAnswerTest extends TestCase
{
    public function test_reads_the_documented_fields_from_a_list_answer(): void
    {
        $answer = NuiteeBookingAnswer::from(['data' => [['bookingId' => 'bk-1', 'bookingRef' => 'R-1', 'status' => 'CONFIRMED', 'airlineLocators' => [['airlinePnr' => 'ABC123'], ['airlinePnr' => 'ABC123'], ['airlinePnr' => 'XYZ789']]]]]);

        $this->assertSame(['id' => 'bk-1', 'ref' => 'R-1', 'status' => 'CONFIRMED', 'state' => 'confirmed', 'pnrs' => ['ABC123', 'XYZ789']], $answer);
    }

    public function test_the_shallowest_field_wins_over_ones_nested_inside_segments_or_passengers(): void
    {
        $answer = NuiteeBookingAnswer::from(['data' => [['bookingId' => 'top', 'status' => 'CONFIRMED', 'segments' => [['status' => 'HK', 'bookingId' => 'deep']]]]]);

        $this->assertSame('top', $answer['id']);
        $this->assertSame('CONFIRMED', $answer['status']);
    }

    public function test_status_words_are_sorted_into_confirmed_pending_and_failed(): void
    {
        $this->assertSame('confirmed', NuiteeBookingAnswer::from(['bookingId' => 'x'])['state']);
        $this->assertSame('confirmed', NuiteeBookingAnswer::from(['bookingId' => 'x', 'status' => 'success'])['state']);
        $this->assertSame('pending', NuiteeBookingAnswer::from(['bookingId' => 'x', 'status' => 'PENDING'])['state']);
        $this->assertSame('failed', NuiteeBookingAnswer::from(['bookingId' => 'x', 'status' => 'Cancelled'])['state']);
    }

    public function test_an_answer_with_nothing_recognisable_gives_empty_values_and_the_shape_shows_names_but_never_values(): void
    {
        $response = ['data' => [['message' => 'secret-looking text', 'items' => [1, 2]]]];
        $answer = NuiteeBookingAnswer::from($response);

        $this->assertSame(['', '', []], [$answer['id'], $answer['ref'], $answer['pnrs']]);
        $shape = NuiteeBookingAnswer::shape($response);
        $this->assertSame(['data' => [['message' => 'string', 'items' => ['int', 'int']]]], $shape);
        $this->assertStringNotContainsString('secret-looking', json_encode($shape));
    }
}
