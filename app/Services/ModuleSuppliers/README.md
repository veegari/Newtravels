# Flight, tour and car supplier booking lifecycle

`ModuleSupplierBookingService` handles verified payments and supplier booking outcomes for flights, tours and cars.

## Payment flow

1. The authenticated customer starts Stripe Checkout through `POST /bookings/{module}/{reference}/pay/stripe`.
2. The Checkout Session is created from the saved server-side `price_markup` and `currency_markup`; module and booking reference are included in Stripe metadata.
3. `POST /api/webhooks/stripe` verifies the raw-body Stripe signature and timestamp. Only paid one-time Checkout Sessions are accepted.
4. The webhook dispatches to the hotel booking service for hotels, or `ModuleSupplierBookingService` for flights, tours and cars.
5. The module service locks the booking, validates the paid amount/currency against the saved booking, records the transaction, and only then submits a supplier booking when required.
6. Supplier results are normalized to `confirmed`, `pending`, `failed` or `unknown`; the legacy booking row and its `booking_data` response snapshot are updated.

## Local inventory versus external suppliers

- Laravel's own manual inventory sources (`legacy_manual_flights`, `legacy_manual_tours`, `legacy_manual_cars`) are confirmed locally after verified payment. They are never sent to an external provider.
- An external booking must store the provider's original structured payload in `booking_data.supplier_booking_data`, with the provider's name in the legacy `supplier` column.
- The provider adapter must implement `App\\Contracts\\ModuleBookingSupplier`. Flight adapters also implement `App\\Contracts\\FlightSupplier`; tour adapters implement `TourSupplier`; car adapters implement `CarSupplier`.
- Register adapters under `config/flight_suppliers.php`, `config/tour_suppliers.php`, or `config/car_suppliers.php`. All are disabled by default.

## Retry and reconciliation

- Duplicate payment callbacks for the same gateway transaction do not resubmit a supplier booking.
- A definitive provider rejection is stored as `failed` and can be retried through `retryFailedBooking()`, using the same platform booking reference.
- Timeouts and connection failures after request dispatch are stored as `unknown`; do not retry until reconciled with the provider.
- The platform booking reference is a provider idempotency key only where the provider explicitly supports deduplication. Otherwise it is a correlation reference.
- Payment remains recorded as paid if supplier fulfilment fails. Refunds are a separate payment workflow and are not performed by this service.

No provider credentials or real supplier adapters are enabled by default.
