<?php

namespace App\Http\Controllers;

use App\Models\FlightBooking;
use App\Services\BookingCancellationService;
use App\Repositories\LegacyBookingRepository;
use App\Services\HotelSuppliers\HotelSupplierQuoteService;
use App\Services\LegacyBookingCreationService;
use App\Services\LegacyManualQuoteService;
use App\Services\ManagedHotelReservationService;
use App\Services\BookingQuoteService;
use App\Services\GuestBookingIdentity;
use Illuminate\Support\Facades\Gate;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Illuminate\View\View;

class CustomerBookingController extends \Illuminate\Routing\Controller
{
    public function show(string $module, string $reference, LegacyBookingRepository $bookings): View
    {
        $customer = $this->bookingCustomer(request());
        $booking = $bookings->findForCustomer($module, $reference, $customer);
        Gate::forUser($customer)->authorize('view', $booking);

        $bookingData = $booking->booking_data ?? [];
        if (is_string($bookingData)) {
            $bookingData = json_decode($bookingData, true) ?: [];
        }

        $roomCategoryRequest = ($bookingData['source'] ?? null) === 'hotel_room_category_rate_sheet';

        return view('customer.bookings.show', [
            'customer' => $customer,
            'booking' => $booking,
            'module' => $module,
            'bookingData' => is_array($bookingData) ? $bookingData : [],
            'canPay' => (string) $booking->payment_status !== 'paid'
                && (string) $booking->booking_status === 'pending'
                && ! ($module === 'hotels' && (
                    (string) $booking->supplier === 'hotels'
                    || ($bookingData['managed_inventory'] ?? false) === true
                    || ($bookingData['source'] ?? null) === 'hotel_twc_managed_inventory'
                )),
            'managedHotelPayment' => ! $roomCategoryRequest && $module === 'hotels' && (
                (string) $booking->supplier === 'hotels'
                || ($bookingData['managed_inventory'] ?? false) === true
                || ($bookingData['source'] ?? null) === 'hotel_twc_managed_inventory'
            ),
        ]);
    }

    public function invoice(string $module, string $reference, LegacyBookingRepository $bookings): View
    {
        $customer = $this->bookingCustomer(request());
        $booking = $bookings->findForCustomer($module, $reference, $customer);
        Gate::forUser($customer)->authorize('view', $booking);

        return view('customer.bookings.invoice', [
            'customer' => $customer,
            'booking' => $booking,
            'module' => $module,
        ]);
    }
    public function store(string $module, Request $request, LegacyBookingCreationService $creator, \App\Services\BookingLifecycleNotifier $notifier): RedirectResponse
    {
        $customer = $this->bookingCustomer($request);

        $rules = [
            'quote' => ['required', 'string', 'max:20000'],
            'guests' => ['required', 'array', 'min:1', 'max:20'],
            'guests.*' => ['required', 'array'],
            'guests.*.first_name' => ['required', 'string', 'max:100'],
            'guests.*.last_name' => ['required', 'string', 'max:100'],
            'booking_details' => ['sometimes', 'array'],
            'booking_details.notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];

        if ($module === 'cars') {
            $rules += [
                'booking_details.pickup_location' => ['required', 'string', 'max:255'],
                'booking_details.pickup_time' => ['required', 'date_format:H:i'],
                'booking_details.return_location' => ['required', 'string', 'max:255'],
                'booking_details.return_time' => ['required', 'date_format:H:i'],
            ];
        }

        if ($module !== 'flights') {
            $rules += [
                'contact.first_name' => ['required', 'string', 'max:50'],
                'contact.last_name' => ['required', 'string', 'max:50'],
                'contact.email' => ['required', 'email', 'max:225'],
                'contact.address' => ['required', 'string', 'max:500'],
                'contact.phone_country_code' => ['required', 'integer', 'min:1', 'max:999', 'exists:countries,id'],
                'contact.phone' => ['required', 'string', 'max:25'],
                'contact.country' => ['required', 'string', 'max:100'],
            ];
        }

        $validated = $request->validate($rules);

        try {
            $booking = $creator->create(
                $module,
                $validated['quote'],
                $customer,
                $validated['contact'] ?? [],
                $validated['guests'],
                $validated['booking_details'] ?? [],
            );
        } catch (InvalidArgumentException|LogicException $exception) {
            throw ValidationException::withMessages(['quote' => $exception->getMessage()]);
        }

        if ($module === 'hotels') {
            $notifier->sendOrderReceived($module, (string) $booking->booking_ref_no);
        }

        return redirect()->route('customer.bookings.show', [$module, $booking->booking_ref_no])
            ->with('status', 'Your booking request has been saved. Payment is not yet confirmed.');
    }


    public function storeRoomCategory(Request $request, \App\Services\HotelRoomCategoryBookingService $bookings, \App\Services\BookingLifecycleNotifier $notifier): RedirectResponse
    {
        $customer = $this->bookingCustomer($request);
        $validated = $request->validate([
            'hotel_id' => ['required', 'integer', 'min:1'],
            'category_id' => ['required', 'integer', 'min:1'],
            'board' => ['required', 'string', 'max:60'],
            'occupancy' => ['required', 'string', 'max:80'],
            'quantity' => ['required', 'integer', 'min:1', 'max:20'],
            'checkin' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'checkout' => ['required', 'date_format:Y-m-d', 'after:checkin'],
            'contact.first_name' => ['required', 'string', 'max:50'],
            'contact.last_name' => ['required', 'string', 'max:50'],
            'contact.email' => ['required', 'email', 'max:225'],
            'contact.address' => ['required', 'string', 'max:500'],
            'contact.phone_country_code' => ['required', 'integer', 'exists:countries,id'],
            'contact.phone' => ['required', 'string', 'max:25'],
            'contact.country' => ['required', 'string', 'max:100'],
            'guests' => ['required', 'array', 'min:1', 'max:20'],
            'guests.*.first_name' => ['required', 'string', 'max:100'],
            'guests.*.last_name' => ['required', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $booking = $bookings->create($validated, $customer, $validated['contact'], $validated['guests']);
        } catch (\InvalidArgumentException $exception) {
            throw \Illuminate\Validation\ValidationException::withMessages(['booking' => $exception->getMessage()]);
        }

        $roomDetails = json_decode((string) $booking->room_data, true) ?: [];
        $roomName = $roomDetails[0]['room_name'] ?? 'Selected room';
        $guestRows = json_decode((string) $booking->guest, true) ?: [];
        $guestNames = collect($guestRows)->map(fn ($guest) => trim(($guest['first_name'] ?? '').' '.($guest['last_name'] ?? '')))->filter()->implode(', ');
        try {
            \Illuminate\Support\Facades\Mail::raw(
                "New Umepata hotel booking request\n\nReference: {$booking->booking_ref_no}\nHotel: {$booking->hotel_name}\nRoom: {$roomName}\nOccupancy: {$validated['occupancy']}\nMeal plan: {$validated['board']}\nQuantity: {$validated['quantity']}\nCheck-in: {$booking->checkin}\nCheck-out: {$booking->checkout}\nGuests: {$booking->adults} adults, {$booking->childs} children\nGuest: {$booking->first_name} {$booking->last_name}\nEmail: {$booking->email}\nPhone: {$booking->phone_e164}\nTotal estimate: {$booking->currency_markup} {$booking->price_markup}\n\nThis request is pending hotel availability confirmation. No payment has been taken.",
                function ($message) use ($booking): void {
                    $message->to('info@umepata.com')->subject('New hotel booking request '.$booking->booking_ref_no);
                    if (filter_var($booking->email, FILTER_VALIDATE_EMAIL)) $message->replyTo($booking->email, $booking->first_name.' '.$booking->last_name);
                }
            );
        } catch (\Throwable $exception) {
            report($exception);
        }

        $notifier->sendOrderReceived('hotels', (string) $booking->booking_ref_no);

        return redirect()->route('customer.bookings.show', ['hotels', $booking->booking_ref_no])
            ->with('status', 'Your booking request has been received. We will confirm availability before arranging payment.');
    }

    public function requestCancellation(string $module, string $reference, Request $request, BookingCancellationService $cancellations, LegacyBookingRepository $bookings, \App\Services\BookingLifecycleNotifier $notifier): RedirectResponse
    {
        $customer = $this->bookingCustomer($request);
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        try {
            $cancellations->request($module, $reference, $bookings->ownerIdFor($module, $customer), $validated['reason']);
            $notifier->send($module, $reference, 'Cancellation request received', 'We have received your cancellation request. Your booking remains active until the cancellation is reviewed and confirmed.');
        } catch (InvalidArgumentException $exception) {
            return back()->withErrors(['cancellation' => $exception->getMessage()]);
        }

        return back()->with('status', 'Your cancellation request has been received. It is not yet cancelled; our team will review supplier terms and eligibility.');
    }

    public function quoteHotel(Request $request, HotelSupplierQuoteService $quotes): JsonResponse
    {
        $customer = $this->bookingCustomer($request);
        $validated = $request->validate([
            'supplier' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/'],
            'hotel_id' => ['required', 'string', 'max:255'],
            'room_id' => ['required', 'string', 'max:255'],
            'option_id' => ['required', 'string', 'max:255'],
            'checkin' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'checkout' => ['required', 'date_format:Y-m-d', 'after:checkin'],
            'adults' => ['required', 'integer', 'min:1', 'max:30'],
            'childs' => ['sometimes', 'integer', 'min:0', 'max:30'],
            'child_age' => ['sometimes', 'array', 'max:30'],
            'child_age.*' => ['integer', 'min:0', 'max:17'],
            'rooms' => ['required', 'integer', 'min:1', 'max:20'],
            'language' => ['sometimes', 'string', 'max:10'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'nationality' => ['required', 'string', 'size:2', 'alpha'],
        ]);

        $validated['supplier'] = strtolower($validated['supplier']);
        $validated['currency'] = strtoupper($validated['currency']);
        $validated['nationality'] = strtoupper($validated['nationality']);

        try {
            $result = $quotes->quote($customer, $validated);
        } catch (InvalidArgumentException|LogicException $exception) {
            throw ValidationException::withMessages(['quote' => $exception->getMessage()]);
        }

        return response()->json(['quote' => $result['quote_token'], 'summary' => $result['quote']]);
    }


    public function quoteManagedHotel(Request $request, ManagedHotelReservationService $managed, BookingQuoteService $quotes): JsonResponse
    {
        $customer = $this->bookingCustomer($request);
        $validated = $request->validate([
            'hotel_id' => ['required', 'integer', 'min:1'],
            'room_id' => ['required', 'integer', 'min:1'],
            'checkin' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'checkout' => ['required', 'date_format:Y-m-d', 'after:checkin'],
            'rooms' => ['required', 'integer', 'min:1', 'max:20'],
            'adults' => ['required', 'integer', 'min:1', 'max:30'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'nationality' => ['sometimes', 'string', 'size:2', 'alpha'],
        ]);
        $validated['currency'] = strtoupper($validated['currency']);
        $validated['nationality'] = strtoupper($validated['nationality'] ?? '');

        try {
            $result = $managed->quote($customer, $validated, $quotes);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['quote' => $exception->getMessage()]);
        }

        return response()->json(['quote' => $result['quote_token'], 'summary' => $result['quote']]);
    }

    public function quoteTour(Request $request, LegacyManualQuoteService $quotes): JsonResponse
    {
        $customer = $this->bookingCustomer($request);
        $validated = $request->validate([
            'tour_id' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'adults' => ['required', 'integer', 'min:1', 'max:30'],
            'childs' => ['sometimes', 'integer', 'min:0', 'max:30'],
            'infants' => ['sometimes', 'integer', 'min:0', 'max:20'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
        ]);

        try {
            $result = $quotes->quoteTour($customer, $validated);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['quote' => $exception->getMessage()]);
        }

        return response()->json(['quote' => $result['quote_token'], 'summary' => $result['quote']]);
    }

    public function quoteCar(Request $request, LegacyManualQuoteService $quotes): JsonResponse
    {
        $customer = $this->bookingCustomer($request);
        $validated = $request->validate([
            'car_id' => ['required', 'integer', 'min:1'],
            'from_airport' => ['required', 'string', 'max:255'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'return_date' => ['required', 'date_format:Y-m-d', 'after:date'],
            'adults' => ['required', 'integer', 'min:1', 'max:30'],
            'childs' => ['sometimes', 'integer', 'min:0', 'max:30'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
        ]);

        try {
            $result = $quotes->quoteCar($customer, $validated);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['quote' => $exception->getMessage()]);
        }

        return response()->json(['quote' => $result['quote_token'], 'summary' => $result['quote']]);
    }

    public function quoteFlight(Request $request, LegacyManualQuoteService $quotes): JsonResponse
    {
        $customer = $this->bookingCustomer($request);
        $validated = $request->validate([
            'flight_id' => ['required', 'integer', 'min:1'],
            'origin' => ['required', 'string', 'size:3', 'alpha'],
            'destination' => ['required', 'string', 'size:3', 'alpha', 'different:origin'],
            'departure_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'trip_type' => ['sometimes', 'string', 'in:oneway,round'],
            'return_flight_id' => ['required_if:trip_type,round', 'nullable', 'integer', 'min:1'],
            'return_date' => ['required_if:trip_type,round', 'nullable', 'date_format:Y-m-d', 'after:departure_date'],
            'adults' => ['required', 'integer', 'min:1', 'max:9'],
            'childs' => ['sometimes', 'integer', 'min:0', 'max:9'],
            'infants' => ['sometimes', 'integer', 'min:0', 'max:9'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'class_type' => ['sometimes', 'string', 'in:economy,economy_premium,business,first'],
        ]);

        $validated['origin'] = strtoupper($validated['origin']);
        $validated['destination'] = strtoupper($validated['destination']);
        try {
            $result = $quotes->quoteFlight($customer, $validated);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['quote' => $exception->getMessage()]);
        }

        return response()->json(['quote' => $result['quote_token'], 'summary' => $result['quote']]);
    }

    private function bookingCustomer(Request $request): \App\Models\LegacyUser
    {
        $authenticated = $request->user();

        // Admin/staff sessions (or inactive customer accounts) must not own customer bookings.
        if ($authenticated instanceof \App\Models\LegacyUser
            && (string) $authenticated->status === '1'
            && $authenticated->user_type === 'Customer'
            && filled($authenticated->user_id)) {
            return $authenticated;
        }

        return app(GuestBookingIdentity::class)->resolve($request);
    }
}
