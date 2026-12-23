{{-- Sidebar for a hotel that publishes a rate sheet: guests ask the Umepata team, nothing is booked on the page. --}}
@php
    $phone = $contact['phone'] ?? '';
    $email = $contact['email'] ?? '';
    $subject = 'Enquiry about '.$item->name;
    $body = "Hello Umepata team,\n\nI would like to ask about ".$item->name.".\n\nRoom category:\nCheck-in date:\nCheck-out date:\nAdults:\nChildren (with ages):\nBoard plan (Bed & Breakfast or Half Board):\n\nThank you.";
@endphp
<div class="hrc-enquiry" id="enquire">
    <h2>Ask about this hotel</h2>
    <p>Tell us your dates, the room category and who is travelling. Our team will confirm availability and the rate for your stay.</p>
    <a class="hrc-jump" href="#rooms">See rooms and rates</a>
    @if ($phone !== '' || $email !== '')
        <div class="hrc-contact">
            @if ($phone !== '')<a class="hrc-call" href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}">Call {{ $phone }}</a>@endif
            @if ($email !== '')<a class="hrc-mail" href="mailto:{{ $email }}?subject={{ rawurlencode($subject) }}&body={{ rawurlencode($body) }}">Email {{ $email }}</a>@endif
        </div>
    @endif
    <p class="hrc-fine">Rates are in {{ $item->room_categories->first()->currency ?? 'USD' }}. Please share the ages of any children when you ask.</p>
</div>
