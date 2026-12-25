@extends('layouts.storefront')

@section('title', 'Traveller details | Umepata')

@php
    $input = fn (string $key, $default = '') => request()->input($key, $default);
    $has = fn (string $key) => $errors->has($key);
    $classFor = fn (string $key) => $errors->has($key) ? ' has-error' : '';
    $documentRequired = data_get($quote, 'booking_requirements.document') === 'required';
    $travellers = (int) $quote['travellers'];
    $countries = \App\Support\CountryList::names();
    $dialing = \App\Support\CountryList::dialing();
    $dialValue = fn (string $code) => \App\Support\CountryList::dialCode($code);
    $selectedCountry = \App\Support\CountryList::codeForDial(preg_replace('/\D+/', '', (string) $input('contact.phone_country_code', '255'))) ?? 'TZ';
    $backUrl = $quote['back_url'] ?? route('travel.module', 'flights');
    $oldestAllowed = now()->subYears(12)->subDay()->format('Y-m-d');
    $money = fn ($amount) => number_format((float) $amount, 2);
@endphp

@section('content')
@include('travel.flights.partials.checkout-icons')
<main class="ck" data-ck>
    <div class="ck-wrap">
        @include('travel.flights.partials.checkout-head', ['step' => 3, 'title' => 'Traveller details', 'quote' => $quote, 'expiresAt' => $expiresAt, 'backUrl' => $backUrl])

        <div class="ck-grid">
            <div class="ck-main">
                @include('travel.flights.partials.checkout-ticket', ['quote' => $quote])

                @if($quote['price_changed'])
                    <div class="ck-alert is-warn" role="alert">
                        <svg class="ck-i" aria-hidden="true"><use href="#ck-alert"/></svg>
                        <div>
                            <strong>The airline updated this fare.</strong>
                            <p>It was {{ $quote['original_currency'] }} {{ $money($quote['original_amount']) }} in the results and is now <b>{{ $quote['verified_currency'] }} {{ $money($quote['verified_amount']) }}</b>. Please accept the new fare below to continue.</p>
                        </div>
                    </div>
                @endif
                @if(! empty($quote['changes']))
                    <div class="ck-alert is-warn" role="alert">
                        <svg class="ck-i" aria-hidden="true"><use href="#ck-alert"/></svg>
                        <div>
                            <strong>The airline reported changes to this offer.</strong>
                            <p>Check the times, route and fare details above before you continue.</p>
                        </div>
                    </div>
                @endif

                <form method="POST" action="{{ route('customer.flights.nuitee.passengers') }}" class="ck-form" data-ck-form autocomplete="on">
                    @csrf
                    <input type="hidden" name="verified_token" value="{{ $quoteToken }}">

                    <section class="ck-card">
                        <header class="ck-card-head">
                            <span class="ck-badge" aria-hidden="true"><svg class="ck-i"><use href="#ck-mail"/></svg></span>
                            <div>
                                <h2>Contact details</h2>
                                <p>We use these to reach you about this booking.</p>
                            </div>
                        </header>
                        <div class="ck-fields">
                            <div class="ck-field{{ $classFor('contact.first_name') }}">
                                <label for="contact-first">First name</label>
                                <input id="contact-first" required name="contact[first_name]" value="{{ $input('contact.first_name') }}" autocomplete="given-name" data-ck-contact="first">
                                @if($has('contact.first_name'))<p class="ck-error">{{ $errors->first('contact.first_name') }}</p>@endif
                            </div>
                            <div class="ck-field{{ $classFor('contact.last_name') }}">
                                <label for="contact-last">Last name</label>
                                <input id="contact-last" required name="contact[last_name]" value="{{ $input('contact.last_name') }}" autocomplete="family-name" data-ck-contact="last">
                                @if($has('contact.last_name'))<p class="ck-error">{{ $errors->first('contact.last_name') }}</p>@endif
                            </div>
                            <div class="ck-field ck-span-2{{ $classFor('contact.email') }}">
                                <label for="contact-email">Email</label>
                                <input id="contact-email" required type="email" name="contact[email]" value="{{ $input('contact.email') }}" autocomplete="email" placeholder="you@example.com">
                                @if($has('contact.email'))<p class="ck-error">{{ $errors->first('contact.email') }}</p>@endif
                            </div>
                            <div class="ck-field ck-span-2{{ $classFor('contact.phone_number') }}{{ $classFor('contact.phone_country_code') }}">
                                <label for="contact-phone">Phone</label>
                                <div class="ck-phone">
                                    <select name="contact[phone_country_code]" aria-label="Country calling code" required>
                                        @foreach($dialing as $code => $label)
                                            <option value="{{ $dialValue($code) }}" @selected($code === $selectedCountry)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <input id="contact-phone" required name="contact[phone_number]" value="{{ $input('contact.phone_number') }}" inputmode="tel" autocomplete="tel-national" placeholder="712 345 678">
                                </div>
                                <p class="ck-hint">Without the country code. A leading 0 is fine, we remove it for you.</p>
                                @if($has('contact.phone_number'))<p class="ck-error">{{ $errors->first('contact.phone_number') }}</p>@endif
                                @if($has('contact.phone_country_code'))<p class="ck-error">{{ $errors->first('contact.phone_country_code') }}</p>@endif
                            </div>
                        </div>
                    </section>

                    @for($i = 0; $i < $travellers; $i++)
                        <section class="ck-card" aria-labelledby="traveller-{{ $i }}-title">
                            <header class="ck-card-head">
                                <span class="ck-badge is-number" aria-hidden="true">{{ $i + 1 }}</span>
                                <div>
                                    <h2 id="traveller-{{ $i }}-title">Traveller {{ $i + 1 }} <small>Adult</small>@if($i === 0)<span class="ck-pill is-lead">Lead traveller</span>@endif</h2>
                                    <p>{{ $documentRequired ? 'Enter the details exactly as they appear on the passport.' : 'Enter the name exactly as it appears on the travel document.' }}</p>
                                </div>
                            </header>

                            @if($i === 0)
                                <label class="ck-check ck-same">
                                    <input type="checkbox" data-ck-same>
                                    <span>I am the lead traveller. Use my contact name.</span>
                                </label>
                            @endif

                            <div class="ck-fields">
                                <div class="ck-field{{ $classFor("passengers.$i.first_name") }}">
                                    <label for="p{{ $i }}-first">First name</label>
                                    <input id="p{{ $i }}-first" required name="passengers[{{ $i }}][first_name]" value="{{ $input("passengers.$i.first_name") }}" autocomplete="off" data-ck-pax="{{ $i }}-first">
                                    @if($has("passengers.$i.first_name"))<p class="ck-error">{{ $errors->first("passengers.$i.first_name") }}</p>@endif
                                </div>
                                <div class="ck-field{{ $classFor("passengers.$i.last_name") }}">
                                    <label for="p{{ $i }}-last">Last name</label>
                                    <input id="p{{ $i }}-last" required name="passengers[{{ $i }}][last_name]" value="{{ $input("passengers.$i.last_name") }}" autocomplete="off" data-ck-pax="{{ $i }}-last">
                                    @if($has("passengers.$i.last_name"))<p class="ck-error">{{ $errors->first("passengers.$i.last_name") }}</p>@endif
                                </div>
                                <p class="ck-hint ck-span-2 ck-hint-flush">Use English (Latin) letters only. A spelling mistake can mean the airline refuses boarding.</p>

                                <fieldset class="ck-field{{ $classFor("passengers.$i.gender") }}">
                                    <legend>Gender on the document</legend>
                                    <div class="ck-seg">
                                        <label><input type="radio" required name="passengers[{{ $i }}][gender]" value="M" @checked($input("passengers.$i.gender") === 'M')><span>Male</span></label>
                                        <label><input type="radio" required name="passengers[{{ $i }}][gender]" value="F" @checked($input("passengers.$i.gender") === 'F')><span>Female</span></label>
                                    </div>
                                    @if($has("passengers.$i.gender"))<p class="ck-error">{{ $errors->first("passengers.$i.gender") }}</p>@endif
                                </fieldset>
                                <div class="ck-field{{ $classFor("passengers.$i.birthday") }}">
                                    <label for="p{{ $i }}-dob">Date of birth</label>
                                    <input id="p{{ $i }}-dob" required type="date" name="passengers[{{ $i }}][birthday]" value="{{ $input("passengers.$i.birthday") }}" max="{{ $oldestAllowed }}" autocomplete="off">
                                    @if($has("passengers.$i.birthday"))<p class="ck-error">{{ $errors->first("passengers.$i.birthday") }}</p>@else<p class="ck-hint">Travellers must be 12 or older.</p>@endif
                                </div>
                                <div class="ck-field ck-span-2{{ $classFor("passengers.$i.nationality") }}">
                                    <label for="p{{ $i }}-nat">Nationality</label>
                                    <select id="p{{ $i }}-nat" required name="passengers[{{ $i }}][nationality]">
                                        <option value="">Select a country</option>
                                        @foreach($countries as $code => $name)<option value="{{ $code }}" @selected(strtoupper((string) $input("passengers.$i.nationality")) === $code)>{{ $name }}</option>@endforeach
                                    </select>
                                    @if($has("passengers.$i.nationality"))<p class="ck-error">{{ $errors->first("passengers.$i.nationality") }}</p>@endif
                                </div>

                                @if($documentRequired)
                                    <div class="ck-divider ck-span-2"><span><svg class="ck-i" aria-hidden="true"><use href="#ck-ticket"/></svg>Passport</span></div>
                                    <div class="ck-field{{ $classFor("passengers.$i.document_number") }}">
                                        <label for="p{{ $i }}-doc">Passport number</label>
                                        <input id="p{{ $i }}-doc" required name="passengers[{{ $i }}][document_number]" value="{{ $input("passengers.$i.document_number") }}" autocomplete="off" autocapitalize="characters" placeholder="e.g. A1234567">
                                        @if($has("passengers.$i.document_number"))<p class="ck-error">{{ $errors->first("passengers.$i.document_number") }}</p>@endif
                                    </div>
                                    <div class="ck-field{{ $classFor("passengers.$i.document_expiry") }}">
                                        <label for="p{{ $i }}-exp">Passport expiry date</label>
                                        <input id="p{{ $i }}-exp" required type="date" name="passengers[{{ $i }}][document_expiry]" value="{{ $input("passengers.$i.document_expiry") }}" min="{{ now()->addDay()->format('Y-m-d') }}">
                                        @if($has("passengers.$i.document_expiry"))<p class="ck-error">{{ $errors->first("passengers.$i.document_expiry") }}</p>@endif
                                    </div>
                                    <div class="ck-field ck-span-2{{ $classFor("passengers.$i.document_issue_country") }}">
                                        <label for="p{{ $i }}-iss">Passport issuing country</label>
                                        <select id="p{{ $i }}-iss" required name="passengers[{{ $i }}][document_issue_country]">
                                            <option value="">Select a country</option>
                                            @foreach($countries as $code => $name)<option value="{{ $code }}" @selected(strtoupper((string) $input("passengers.$i.document_issue_country")) === $code)>{{ $name }}</option>@endforeach
                                        </select>
                                        @if($has("passengers.$i.document_issue_country"))<p class="ck-error">{{ $errors->first("passengers.$i.document_issue_country") }}</p>@endif
                                    </div>
                                @endif
                            </div>
                        </section>
                    @endfor

                    @if($errors->has('passengers'))<p class="ck-error ck-error-block">{{ $errors->first('passengers') }}</p>@endif

                    @if($quote['requires_acceptance'] ?? false)
                        <label class="ck-card ck-accept{{ $classFor('accept_price_change') }}">
                            <input type="checkbox" name="accept_price_change" value="1" required @checked(request()->boolean('accept_price_change'))>
                            <span><strong>I accept the updated fare and airline changes.</strong> I have reviewed the new price and flight details above.</span>
                        </label>
                        @if($has('accept_price_change'))<p class="ck-error ck-error-block">{{ $errors->first('accept_price_change') }}</p>@endif
                    @endif

                    <div class="ck-bar">
                        <div class="ck-bar-total">
                            <span>Total</span>
                            <strong>{{ $quote['verified_currency'] }} {{ $money($quote['verified_amount']) }}</strong>
                        </div>
                        <button type="submit" class="ck-btn ck-btn-primary" data-ck-submit data-busy-label="Reserving your fare…">
                            Continue <svg class="ck-i" aria-hidden="true"><use href="#ck-arrow-right"/></svg>
                        </button>
                    </div>
                    <p class="ck-fine">When you continue we reserve this fare with the airline, then you can pick seats and extras. Nothing is charged yet.</p>
                </form>

                @if(! empty($quote['terms']))
                    <details class="ck-card ck-fold">
                        <summary><span>Fare conditions</span><svg class="ck-i" aria-hidden="true"><use href="#ck-chevron"/></svg></summary>
                        <ul>
                            @foreach($quote['terms'] as $term)@if(! empty($term['message']))<li>{{ $term['message'] }}</li>@endif @endforeach
                        </ul>
                    </details>
                @endif
            </div>

            @include('travel.flights.partials.checkout-aside', ['quote' => $quote, 'currency' => $quote['verified_currency'], 'fareTotal' => $quote['verified_amount']])
        </div>
    </div>
</main>
@endsection
