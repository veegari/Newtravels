@extends('layouts.admin')
@section('title', 'Supplier integrations')
@section('content')
<div class="container main">
    <div class="mb-4">
        <div class="eyebrow mb-2">Connectivity and credentials</div>
        <h1 class="page-title mb-1">Supplier integrations</h1>
        <p class="muted mb-0">Configure external inventory providers. API secrets are encrypted before being stored and are never displayed after saving.</p>
    </div>
    <div class="alert alert-info">Use each supplier’s activation switch to control whether the platform may use it. A supplier can only be activated after all required credentials are saved. Test connection, search, pricing, booking and failure handling before using it for customer bookings.</div>


    @if (session('flightota_test_search'))
        @php($flightOtaSearch = session('flightota_test_search'))
        <section class="card-panel p-4 mt-4">
            <div class="d-flex flex-wrap justify-content-between gap-2 align-items-center">
                <div><div class="eyebrow">FlightOTA sandbox certification</div><h2 class="h5 fw-bold mb-1">Flight search response</h2><p class="small muted mb-0">Search: {{ $flightOtaSearch['search_id'] ?: 'Not supplied' }} · {{ $flightOtaSearch['offer_count'] }} offer(s) returned</p></div>
                <span class="pill pill-success">Search completed</span>
            </div>
            @forelse ($flightOtaSearch['offers'] as $offer)
                <article class="border rounded-3 p-3 mt-3">
                    <div class="d-flex flex-wrap justify-content-between gap-2">
                        <strong>{{ $offer['airline'] ?: 'Airline offer' }}</strong>
                        <strong>{{ $offer['currency'] }} {{ number_format((float) $offer['amount'], 2) }}</strong>
                    </div>
                    @foreach ($offer['slices'] as $slice)
                        <div class="small mt-2">{{ $slice['origin'] }} → {{ $slice['destination'] }} · {{ $slice['departure'] ?: 'Departure time unavailable' }} to {{ $slice['arrival'] ?: 'Arrival time unavailable' }}</div>
                    @endforeach
                    <div class="small muted mt-2">Offer ID: {{ $offer['id'] }} · Expires: {{ $offer['expires_at'] ?: 'Not supplied' }}</div>
                </article>
            @empty
                <p class="muted mt-3 mb-0">FlightOTA accepted the search but returned no matching offers. Try another route or date.</p>
            @endforelse
        </section>
    @endif

    @if (session('duffel_fare_check'))
        @php($fareCheck = session('duffel_fare_check'))
        <section class="card-panel p-4 mt-4">
            <div class="eyebrow">Duffel fare refresh</div>
            <h2 class="h5 fw-bold mb-2">Latest offer verification</h2>
            <p class="small muted mb-2">{{ $fareCheck['owner'] ?: 'Airline offer' }} · {{ $fareCheck['offer_id'] }}</p>
            <div class="d-flex flex-wrap gap-3">
                <div><span class="small muted d-block">Search price</span><strong>{{ $fareCheck['expected_currency'] }} {{ $fareCheck['expected_amount'] }}</strong></div>
                <div><span class="small muted d-block">Refreshed price</span><strong>{{ $fareCheck['latest_currency'] }} {{ $fareCheck['latest_amount'] ?: 'Unavailable' }}</strong></div>
                <div><span class="small muted d-block">Expiry</span><strong>{{ $fareCheck['expires_at'] ?: 'Not supplied' }}</strong></div>
            </div>
            <div class="mt-3">
                @if ($fareCheck['expired'])
                    <span class="pill pill-warning">Offer expired — new search required</span>
                @elseif ($fareCheck['price_matches'])
                    <span class="pill pill-success">Fare and currency match</span>
                @else
                    <span class="pill pill-warning">Fare changed — do not book at the old price</span>
                @endif
            </div>
        </section>
    @endif

    @if (session('duffel_test_search'))
        @php($testSearch = session('duffel_test_search'))
        <section class="card-panel p-4 mt-4">
            <div class="d-flex flex-wrap justify-content-between gap-2 align-items-center">
                <div><div class="eyebrow">Duffel sandbox certification</div><h2 class="h5 fw-bold mb-1">Flight search response</h2><p class="small muted mb-0">Offer request: {{ $testSearch['offer_request_id'] ?: 'Not supplied' }} · {{ $testSearch['offer_count'] }} offer(s) returned</p></div>
                <span class="pill pill-success">Search completed</span>
            </div>
            @forelse ($testSearch['offers'] as $offer)
                <article class="border rounded-3 p-3 mt-3">
                    <div class="d-flex flex-wrap justify-content-between gap-2">
                        <strong>{{ $offer['owner'] ?: 'Airline offer' }}</strong>
                        <strong>{{ $offer['total_currency'] }} {{ $offer['total_amount'] }}</strong>
                    </div>
                    @foreach ($offer['slices'] as $slice)
                        <div class="small mt-2">{{ $slice['origin'] }} → {{ $slice['destination'] }} · {{ $slice['departure'] ?: 'Departure time unavailable' }} to {{ $slice['arrival'] ?: 'Arrival time unavailable' }}</div>
                    @endforeach
                    <div class="small muted mt-2">Offer ID: {{ $offer['id'] }} · Expires: {{ $offer['expires_at'] ?: 'Not supplied' }}</div>
                    @if ($offer['id'] && is_numeric($offer['total_amount']) && $offer['total_currency'])
                        <form method="POST" action="{{ route('admin.suppliers.duffel.test-fare') }}" class="mt-3">
                            @csrf
                            <input type="hidden" name="offer_id" value="{{ $offer['id'] }}">
                            <input type="hidden" name="expected_total_amount" value="{{ $offer['total_amount'] }}">
                            <input type="hidden" name="expected_total_currency" value="{{ $offer['total_currency'] }}">
                            <button class="btn btn-sm btn-outline-primary" type="submit">Refresh and verify this fare</button>
                        </form>
                    @endif
                </article>
            @empty
                <p class="muted mt-3 mb-0">Duffel accepted the search but returned no matching offers. Try another route or date.</p>
            @endforelse
        </section>
    @endif
    @if (session('welltravel_test_search'))
        @php($welltravelSearch = session('welltravel_test_search'))
        <section class="card-panel p-4 mt-4">
            <div class="eyebrow">Welltravel inventory test</div>
            <h2 class="h5 fw-bold mb-1">Flight search response</h2>
            <p class="small muted mb-3">Search ID: {{ $welltravelSearch['search_id'] }} · {{ $welltravelSearch['offer_count'] }} result(s) returned. This search used Welltravel's own inventory; no GDS account identifier was supplied and no reservation was created.</p>
            @forelse ($welltravelSearch['offers'] as $offer)
                <article class="border rounded-3 p-3 mt-3">
                    <div class="d-flex flex-wrap justify-content-between gap-2">
                        <strong>{{ $offer['airline'] ?: 'Airline' }}</strong>
                        <strong>{{ $offer['currency'] }} {{ is_numeric($offer['amount']) ? number_format((float) $offer['amount'], 2) : 'Price unavailable' }}</strong>
                    </div>
                    @foreach ($offer['trips'] as $trip)
                        <div class="small mt-2">{{ $trip['origin'] }} → {{ $trip['destination'] }} · {{ $trip['departure'] ?: 'Departure unavailable' }} to {{ $trip['arrival'] ?: 'Arrival unavailable' }} · {{ $trip['stops'] }} stop(s)</div>
                    @endforeach
                    <div class="small muted mt-2">Result ID: {{ $offer['id'] }}</div>
                    @if ($offer['id'])
                        <form method="POST" action="{{ route('admin.suppliers.welltravel.test-select') }}" class="mt-2">
                            @csrf
                            <input type="hidden" name="result_id" value="{{ $offer['id'] }}">
                            <button class="btn btn-sm btn-outline-primary" type="submit">Select and revalidate this result</button>
                        </form>
                    @endif
                </article>
            @empty
                <p class="muted mb-0">Welltravel completed the search but returned no matching flights.</p>
            @endforelse
        </section>
    @endif

    @if (session('welltravel_select'))
        @php($welltravelSelect = session('welltravel_select'))
        <section class="card-panel p-4 mt-4">
            <div class="eyebrow">Welltravel result selection</div>
            <h2 class="h5 fw-bold mb-2">Availability revalidation</h2>
            <p class="small mb-0">Result ID: {{ $welltravelSelect['result_id'] }} · Availability: {{ is_bool($welltravelSelect['available']) ? ($welltravelSelect['available'] ? 'Available' : 'Unavailable') : 'Not explicitly stated by API' }} · Ancillary/service groups: {{ $welltravelSelect['ancillary_count'] }}</p>
            <p class="small muted mt-2 mb-0">No reservation was created. Review the returned services and availability before enabling any booking flow.</p>
        </section>
    @endif


    @if (session('nuitee_test_search'))
        @php($nuiteeSearch = session('nuitee_test_search'))
        <section class="card-panel p-4 mt-4">
            <div class="eyebrow">Nuitee sandbox certification</div>
            <h2 class="h5 fw-bold mb-1">Flight search response</h2>
            <p class="small muted mb-3">Search ID: {{ $nuiteeSearch['search_id'] ?: 'Not supplied' }} · {{ $nuiteeSearch['journey_count'] }} journey(s) · {{ $nuiteeSearch['offer_count'] }} offer(s). No booking was created.</p>
            @forelse ($nuiteeSearch['offers'] as $offer)
                <article class="border rounded-3 p-3 mt-3">
                    <div class="d-flex flex-wrap justify-content-between gap-2">
                        <strong>{{ $offer['airline'] ?: 'Flight offer' }}</strong>
                        <strong>{{ $offer['currency'] }} {{ is_numeric($offer['amount']) ? number_format((float) $offer['amount'], 2) : 'Price unavailable' }}</strong>
                    </div>
                    @foreach ($offer['segments'] as $segment)
                        <div class="small mt-2">{{ $segment['origin'] }} → {{ $segment['destination'] }} · {{ $segment['departure'] ?: 'Departure unavailable' }} to {{ $segment['arrival'] ?: 'Arrival unavailable' }}</div>
                    @endforeach
                    <div class="small muted mt-2">Offer ID: {{ $offer['offer_id'] }} · Expires: {{ $offer['expires_at'] ?: 'Not supplied' }}</div>
                    @if ($offer['offer_id'])
                        <form method="POST" action="{{ route('admin.suppliers.nuitee.test-verify') }}" class="mt-2">
                            @csrf
                            <input type="hidden" name="offer_id" value="{{ $offer['offer_id'] }}">
                            <input type="hidden" name="session_id" value="{{ $nuiteeSearch['session_id'] }}">
                            <button class="btn btn-sm btn-outline-primary" type="submit">Verify live price and availability</button>
                        </form>
                    @endif
                </article>
            @empty
                <p class="muted mb-0">Nuitee accepted the request but returned no journeys. Sandbox inventory can be limited; try another route or use the Nuitee Air test provider.</p>
            @endforelse
        </section>
    @endif

    @if (session('nuitee_verify'))
        @php($nuiteeVerify = session('nuitee_verify'))
        <section class="card-panel p-4 mt-4">
            <div class="eyebrow">Nuitee offer verification</div>
            <h2 class="h5 fw-bold mb-2">Latest price and availability</h2>
            <p class="mb-2">Offer ID: {{ $nuiteeVerify['offer_id'] }}</p>
            <strong>{{ $nuiteeVerify['currency'] }} {{ is_numeric($nuiteeVerify['amount']) ? number_format((float) $nuiteeVerify['amount'], 2) : 'Price not returned' }}</strong>
            @if ($nuiteeVerify['changes'])
                <p class="small text-warning mt-2 mb-0">Nuitee reported changes since the search result. Review the verified response before proceeding.</p>
            @else
                <p class="small muted mt-2 mb-0">No price or fare change block was reported. This is verification only; no seat was held and no payment or booking was created.</p>
            @endif
        </section>
    @endif

    @if (session('nuitee_prebook'))
        @php($nuiteePrebook = session('nuitee_prebook'))
        <section class="card-panel p-4 mt-4">
            <div class="eyebrow">Nuitee sandbox prebook</div>
            <h2 class="h5 fw-bold mb-2">Checkout session created</h2>
            <p class="small mb-1">Prebook ID: <code>{{ $nuiteePrebook['prebook_id'] }}</code></p>
            <p class="small muted mb-3">Payment intent created: {{ $nuiteePrebook['payment_intent_created'] ? 'Yes — not captured' : 'No' }}. This is a Sandbox-only test.</p>
            <form method="POST" action="{{ route('admin.suppliers.nuitee.test-booking') }}">
                @csrf
                <button class="btn btn-outline-primary" type="submit">Complete sandbox booking test</button>
                <span class="small muted ms-2">Uses Nuitee's sandbox ACC_CREDIT_CARD simulation; no real card charge.</span>
            </form>
        </section>
    @endif

    @if (session('nuitee_booking'))
        @php($nuiteeBooking = session('nuitee_booking'))
        <section class="card-panel p-4 mt-4">
            <div class="eyebrow">Nuitee sandbox booking</div>
            <h2 class="h5 fw-bold mb-2">Booking endpoint completed</h2>
            <p class="small mb-1">Booking ID: <code>{{ $nuiteeBooking['booking_id'] }}</code></p>
            <p class="small mb-1">Booking reference: {{ $nuiteeBooking['booking_ref'] ?: 'Not supplied' }}</p>
            <p class="small mb-1">Status: <strong>{{ $nuiteeBooking['status'] }}</strong></p>
            <p class="small mb-0">Airline PNR: {{ $nuiteeBooking['pnr'] ?: 'Not yet supplied' }}</p>
            <p class="small muted mt-2 mb-0">Certification records that Nuitee accepted the sandbox booking and returned a booking ID. Ticket confirmation may be asynchronous.</p>
        </section>
    @endif

    <div class="row g-4">
        @foreach ($integrations as $key => $integration)
            @php($definition = $integration['definition'])
            <div class="col-lg-6">
                <section class="card-panel p-4 h-100">
                    <div class="d-flex justify-content-between align-items-start gap-3 mb-2">
                        <div><div class="eyebrow">{{ $definition['module'] }} supplier</div><h2 class="h4 fw-bold mb-1">{{ $definition['name'] }}</h2></div>
                        <span class="pill {{ $integration['enabled'] ? 'pill-success' : 'pill-warning' }}">{{ $integration['enabled'] ? 'Enabled' : 'Disabled' }}</span>
                    </div>
                    <p class="muted small">{{ $definition['description'] }}</p>
                    @if ($key === 'travel_terminus')
                        <p class="small muted">Configure the exact provider-issued Stage and Production base URLs in Laravel Cloud as <code>TRAVEL_TERMINUS_STAGE_URL</code> and <code>TRAVEL_TERMINUS_PRODUCTION_URL</code>. Credentials are stored separately for each environment.</p>
                    @endif
                    <div class="small mb-2">Status: <strong>{{ str_replace('_', ' ', ucfirst($integration['connection_status'])) }}</strong>
                        @if ($integration['last_tested_at']) <span class="muted">· Last tested {{ $integration['last_tested_at'] }}</span> @endif
                    </div>
                    @if ($key === 'nuitee' && $integration['last_error'])
                        <div class="alert alert-warning small mb-3">
                            <strong>Last Nuitee error:</strong> {{ $integration['last_error'] }}
                        </div>
                    @endif
                    <form method="POST" action="{{ route('admin.suppliers.update', $key) }}">
                        @csrf @method('PUT')
                        <label class="form-label" for="{{ $key }}-environment">Environment</label>
                        <select class="form-select mb-3" id="{{ $key }}-environment" name="environment" @if (in_array($key, ['travel_terminus', 'duffel', 'flightota', 'nuitee'], true)) data-env-select="{{ $key }}" @endif>
                            @foreach ($definition['environment'] as $environment)
                                <option value="{{ $environment }}" @selected($integration['environment'] === $environment)>{{ ucfirst($environment) }}</option>
                            @endforeach
                        </select>
                        @foreach ($definition['fields'] as $field => $label)
                            <label class="form-label" for="{{ $key }}-{{ $field }}">{{ $label }}</label>
                            <input class="form-control mb-3" id="{{ $key }}-{{ $field }}" name="{{ in_array($key, ['travel_terminus', 'duffel', 'flightota', 'nuitee'], true) ? 'credentials['.$integration['environment'].']['.$field.']' : 'credentials['.$field.']' }}" @if (in_array($key, ['travel_terminus', 'duffel', 'flightota', 'nuitee'], true)) data-env-input="{{ $key }}" data-env-field="{{ $field }}" @endif type="password" autocomplete="new-password" placeholder="{{ $integration['has_credentials'] ? 'Saved securely — leave blank to keep current value' : 'Enter '.$label }}">
                        @endforeach
                        <div class="form-check form-switch my-3">
                            <input type="hidden" name="enabled" value="0">
                            <input class="form-check-input" type="checkbox" role="switch" id="{{ $key }}-enabled" name="enabled" value="1" @checked($integration['enabled'])>
                            <label class="form-check-label fw-semibold" for="{{ $key }}-enabled">Activate {{ $definition['name'] }}</label>
                            <div class="small muted">This switch remains available so you can always turn the supplier off. Saving an activation request is validated by the server against the required credentials and certification.</div>
                            @if ($key === 'nuitee' && ! $integration['can_activate'])
                                <div class="small text-warning mt-1">Production activation is locked until Sandbox search, verify, prebook and booking tests pass. After certification, select Production and save the Production key.</div>
                            @endif
                        </div>
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <span class="small muted">{{ $integration['has_credentials'] ? 'Credentials saved' : 'Credentials not yet complete' }}</span>
                            <button class="btn btn-primary px-4" type="submit">Save settings</button>
                        </div>
                    </form>

                    @if ($key === 'nuitee' && $integration['has_credentials'])
                        <form method="POST" action="{{ route('admin.suppliers.test-connection', $key) }}" class="mt-3">
                            @csrf
                            <button class="btn btn-outline-primary px-4" type="submit">Test Nuitee API key</button>
                            <span class="small muted ms-2">Read-only currencies lookup; no booking is created.</span>
                        </form>
                        @if ($integration['environment'] === 'sandbox')
                        <form method="POST" action="{{ route('admin.suppliers.nuitee.test-search') }}" class="mt-3 border rounded-3 p-3">
                            @csrf
                            <div class="fw-semibold mb-2">Test Nuitee Flights search</div>
                            <p class="small muted">Runs a Sandbox search for one adult. Sandbox data can be limited; Nuitee recommends its Nuitee Air test provider. No prebook, payment or airline reservation is created.</p>
                            <div class="row g-2">
                                <div class="col-6"><label class="form-label" for="nuitee-origin">From (IATA)</label><input class="form-control" id="nuitee-origin" name="origin" value="{{ old('origin', 'DAR') }}" maxlength="3" required></div>
                                <div class="col-6"><label class="form-label" for="nuitee-destination">To (IATA)</label><input class="form-control" id="nuitee-destination" name="destination" value="{{ old('destination', 'JRO') }}" maxlength="3" required></div>
                                <div class="col-6"><label class="form-label" for="nuitee-departure">Departure</label><input class="form-control" id="nuitee-departure" type="date" name="departure_date" min="{{ now()->toDateString() }}" value="{{ old('departure_date', now()->addDays(45)->toDateString()) }}" required></div>
                                <div class="col-6"><label class="form-label" for="nuitee-return">Return (optional)</label><input class="form-control" id="nuitee-return" type="date" name="return_date" min="{{ now()->addDays(1)->toDateString() }}" value="{{ old('return_date') }}"></div>
                                <div class="col-4"><label class="form-label" for="nuitee-adults">Adults</label><input class="form-control" id="nuitee-adults" type="number" name="adults" min="1" max="1" value="{{ old('adults', 1) }}" required></div>
                                <div class="col-4"><label class="form-label" for="nuitee-children">Children</label><input class="form-control" id="nuitee-children" type="number" name="children" min="0" max="0" value="0" readonly></div>
                                <div class="col-4"><label class="form-label" for="nuitee-infants">Infants</label><input class="form-control" id="nuitee-infants" type="number" name="infants" min="0" max="0" value="0" readonly></div>
                                <div class="col-6"><label class="form-label" for="nuitee-cabin">Cabin</label><select class="form-select" id="nuitee-cabin" name="cabin_class"><option value="economy">Economy</option><option value="premium_economy">Premium economy</option><option value="business">Business</option><option value="first">First</option></select></div>
                                <div class="col-6"><label class="form-label" for="nuitee-currency">Currency</label><input class="form-control" id="nuitee-currency" name="currency" value="{{ old('currency', 'USD') }}" maxlength="3" required></div>
                            </div>
                            <button class="btn btn-outline-primary mt-3" type="submit">Run Nuitee sandbox search</button>
                        </form>
                        @else
                            <p class="small muted mt-3 mb-0">Switch to Sandbox to run read-only certification searches. Production credentials will not be used by the test form.</p>
                        @endif
                        @if (session('nuitee_verify'))
                            <form method="POST" action="{{ route('admin.suppliers.nuitee.test-prebook') }}" class="mt-3 border rounded-3 p-3">
                                @csrf
                                <div class="fw-semibold mb-2">Test Nuitee Sandbox prebook</div>
                                <p class="small muted">Use one adult test traveller. Do not enter a real customer's passport details. Nuitee requires identity and contact fields to create a prebook.</p>
                                <div class="row g-2">
                                    <div class="col-md-6"><label class="form-label">First name</label><input class="form-control" name="first_name" value="{{ old('first_name', 'Test') }}" required></div>
                                    <div class="col-md-6"><label class="form-label">Last name</label><input class="form-control" name="last_name" value="{{ old('last_name', 'Traveller') }}" required></div>
                                    <div class="col-md-6"><label class="form-label">Email</label><input class="form-control" type="email" name="email" value="{{ old('email', 'sandbox-test@example.com') }}" required></div>
                                    <div class="col-md-3"><label class="form-label">Phone country code</label><input class="form-control" name="phone_country_code" value="{{ old('phone_country_code', '255') }}" required></div>
                                    <div class="col-md-3"><label class="form-label">Phone number</label><input class="form-control" name="phone_number" value="{{ old('phone_number', '700000000') }}" required></div>
                                    <div class="col-md-4"><label class="form-label">Date of birth</label><input class="form-control" type="date" name="birthday" value="{{ old('birthday', '1990-01-01') }}" required></div>
                                    <div class="col-md-2"><label class="form-label">Gender</label><select class="form-select" name="gender"><option value="M">M</option><option value="F">F</option></select></div>
                                    <div class="col-md-3"><label class="form-label">Nationality (ISO)</label><input class="form-control" name="nationality" value="{{ old('nationality', 'TZ') }}" maxlength="2" required></div>
                                    <div class="col-md-3"><label class="form-label">Document number</label><input class="form-control" name="document_number" value="{{ old('document_number', 'TEST123456') }}" required></div>
                                    <div class="col-md-6"><label class="form-label">Document expiry</label><input class="form-control" type="date" name="document_expiry" value="{{ old('document_expiry', now()->addYears(3)->toDateString()) }}" required></div>
                                    <div class="col-md-6"><label class="form-label">Document issue country (ISO)</label><input class="form-control" name="document_issue_country" value="{{ old('document_issue_country', 'TZ') }}" maxlength="2" required></div>
                                </div>
                                <button class="btn btn-outline-primary mt-3" type="submit">Run Nuitee sandbox prebook</button>
                            </form>
                        @endif
                    @endif
                    @if ($key === 'duffel' && $integration['has_credentials'] && $integration['environment'] === 'test')
                        <form method="POST" action="{{ route('admin.suppliers.test-connection', $key) }}" class="mt-3">
                            @csrf
                            <button class="btn btn-outline-primary px-4" type="submit">Test Duffel connection</button>
                            <span class="small muted ms-2">Read-only test; does not enable bookings.</span>
                        </form>
                    @endif
                                        @if ($key === 'welltravel' && $integration['has_credentials'])
                        <form method="POST" action="{{ route('admin.suppliers.test-connection', $key) }}" class="mt-3">
                            @csrf
                            <button class="btn btn-outline-primary px-4" type="submit">Test Welltravel OAuth connection</button>
                            <span class="small muted ms-2">Authenticates only; does not create a booking.</span>
                        </form>
                        <form method="POST" action="{{ route('admin.suppliers.welltravel.test-search') }}" class="mt-3 border rounded-3 p-3">
                            @csrf
                            <div class="fw-semibold mb-2">Test Welltravel flight search</div>
                            <p class="small muted">Searches Welltravel's own supplier inventory. No Galileo, Amadeus, Sabre or other GDS account is required. Search results can be revalidated, but this test does not reserve or ticket flights.</p>
                            <div class="row g-2">
                                <div class="col-6"><label class="form-label" for="welltravel-origin">From (IATA)</label><input class="form-control" id="welltravel-origin" name="origin" value="{{ old('origin', 'DAR') }}" maxlength="3" required></div>
                                <div class="col-6"><label class="form-label" for="welltravel-destination">To (IATA)</label><input class="form-control" id="welltravel-destination" name="destination" value="{{ old('destination', 'JRO') }}" maxlength="3" required></div>
                                <div class="col-6"><label class="form-label" for="welltravel-departure">Departure</label><input class="form-control" id="welltravel-departure" type="date" name="departure_date" min="{{ now()->toDateString() }}" value="{{ old('departure_date', now()->addDays(45)->toDateString()) }}" required></div>
                                <div class="col-6"><label class="form-label" for="welltravel-return">Return (optional)</label><input class="form-control" id="welltravel-return" type="date" name="return_date" min="{{ now()->addDays(1)->toDateString() }}" value="{{ old('return_date') }}"></div>
                                <div class="col-4"><label class="form-label" for="welltravel-adults">Adults</label><input class="form-control" id="welltravel-adults" type="number" name="adults" min="1" max="9" value="{{ old('adults', 1) }}" required></div>
                                <div class="col-4"><label class="form-label" for="welltravel-children">Children</label><input class="form-control" id="welltravel-children" type="number" name="children" min="0" max="8" value="{{ old('children', 0) }}"></div>
                                <div class="col-4"><label class="form-label" for="welltravel-infants">Infants</label><input class="form-control" id="welltravel-infants" type="number" name="infants" min="0" max="8" value="{{ old('infants', 0) }}"></div>
                                <div class="col-6"><label class="form-label" for="welltravel-cabin">Cabin</label><select class="form-select" id="welltravel-cabin" name="cabin_class"><option value="economy">Economy</option><option value="premium_economy">Premium economy</option><option value="business">Business</option><option value="first">First</option></select></div>
                                <div class="col-6"><label class="form-label" for="welltravel-currency">Currency</label><input class="form-control" id="welltravel-currency" name="currency" value="{{ old('currency', 'USD') }}" maxlength="3" required></div>
                            </div>
                            <button class="btn btn-outline-primary mt-3" type="submit">Run Welltravel search</button>
                        </form>
                    @endif
                    @if ($key === 'flightota' && $integration['has_credentials'] && $integration['environment'] === 'sandbox')
                        <form method="POST" action="{{ route('admin.suppliers.test-connection', $key) }}" class="mt-3">
                            @csrf
                            <button class="btn btn-outline-primary px-4" type="submit">Test FlightOTA connection</button>
                            <span class="small muted ms-2">Calls /ping only; no booking is created.</span>
                        </form>
                        <form method="POST" action="{{ route('admin.suppliers.flightota.test-search') }}" class="mt-3 border rounded-3 p-3">
                            @csrf
                            <div class="fw-semibold mb-2">Test flight search</div>
                            <p class="small muted">Runs a read-only FlightOTA Sandbox search. Use three-letter IATA airport codes. No airline booking or ticket is created.</p>
                            <div class="row g-2">
                                <div class="col-6"><label class="form-label" for="flightota-origin">From (IATA)</label><input class="form-control" id="flightota-origin" name="origin" value="{{ old('origin', 'DAR') }}" maxlength="3" required></div>
                                <div class="col-6"><label class="form-label" for="flightota-destination">To (IATA)</label><input class="form-control" id="flightota-destination" name="destination" value="{{ old('destination', 'JRO') }}" maxlength="3" required></div>
                                <div class="col-6"><label class="form-label" for="flightota-departure">Departure</label><input class="form-control" id="flightota-departure" type="date" name="departure_date" min="{{ now()->toDateString() }}" value="{{ old('departure_date', now()->addDays(45)->toDateString()) }}" required></div>
                                <div class="col-6"><label class="form-label" for="flightota-return">Return (optional)</label><input class="form-control" id="flightota-return" type="date" name="return_date" min="{{ now()->addDays(1)->toDateString() }}" value="{{ old('return_date') }}"></div>
                                <div class="col-4"><label class="form-label" for="flightota-adults">Adults</label><input class="form-control" id="flightota-adults" type="number" name="adults" min="1" max="9" value="{{ old('adults', 1) }}" required></div>
                                <div class="col-4"><label class="form-label" for="flightota-children">Children</label><input class="form-control" id="flightota-children" type="number" name="children" min="0" max="8" value="{{ old('children', 0) }}"></div>
                                <div class="col-4"><label class="form-label" for="flightota-infants">Infants</label><input class="form-control" id="flightota-infants" type="number" name="infants" min="0" max="8" value="{{ old('infants', 0) }}"></div>
                                <div class="col-12"><label class="form-label" for="flightota-cabin">Cabin</label><select class="form-select" id="flightota-cabin" name="cabin_class"><option value="economy">Economy</option><option value="premium_economy">Premium economy</option><option value="business">Business</option><option value="first">First</option></select></div>
                            </div>
                            <button class="btn btn-outline-primary mt-3" type="submit">Run FlightOTA test search</button>
                        </form>
                    @endif
                    @if ($key === 'duffel' && $integration['has_credentials'] && $integration['environment'] === 'test')

                        <form method="POST" action="{{ route('admin.suppliers.duffel.test-search') }}" class="mt-3 border rounded-3 p-3">
                            @csrf
                            <div class="fw-semibold mb-2">Test flight search</div>
                            <p class="small muted">Runs a real Duffel sandbox search without enabling the supplier or creating a booking. Use three-letter IATA airport codes.</p>
                            <div class="row g-2">
                                <div class="col-6"><label class="form-label" for="duffel-origin">From (IATA)</label><input class="form-control" id="duffel-origin" name="origin" value="{{ old('origin', 'JFK') }}" maxlength="3" required></div>
                                <div class="col-6"><label class="form-label" for="duffel-destination">To (IATA)</label><input class="form-control" id="duffel-destination" name="destination" value="{{ old('destination', 'LHR') }}" maxlength="3" required></div>
                                <div class="col-6"><label class="form-label" for="duffel-departure">Departure</label><input class="form-control" id="duffel-departure" type="date" name="departure_date" min="{{ now()->toDateString() }}" value="{{ old('departure_date', now()->addDays(45)->toDateString()) }}" required></div>
                                <div class="col-6"><label class="form-label" for="duffel-return">Return (optional)</label><input class="form-control" id="duffel-return" type="date" name="return_date" min="{{ now()->addDays(1)->toDateString() }}" value="{{ old('return_date') }}"></div>
                                <div class="col-6"><label class="form-label" for="duffel-adults">Adults</label><input class="form-control" id="duffel-adults" type="number" name="adults" min="1" max="9" value="{{ old('adults', 1) }}" required></div>
                                <div class="col-6"><label class="form-label" for="duffel-cabin">Cabin</label><select class="form-select" id="duffel-cabin" name="cabin_class"><option value="economy">Economy</option><option value="premium_economy">Premium economy</option><option value="business">Business</option><option value="first">First</option></select></div>
                            </div>
                            <button class="btn btn-outline-primary mt-3" type="submit">Run test search</button>
                        </form>
                    @endif
                </section>
            </div>
        @endforeach
    </div>
</div>
@push('scripts')
<script>
document.querySelectorAll('[data-env-select]').forEach(function (select) {
    function syncCredentialFieldNames() {
        document.querySelectorAll('[data-env-input="' + select.dataset.envSelect + '"]').forEach(function (input) {
            input.name = 'credentials[' + select.value + '][' + input.dataset.envField + ']';
        });
    }
    select.addEventListener('change', syncCredentialFieldNames);
    syncCredentialFieldNames();
});
</script>
@endpush

@endsection
