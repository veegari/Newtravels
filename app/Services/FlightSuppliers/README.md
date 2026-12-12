# External flight supplier adapters

This directory is the extension point for external flight-provider APIs.

For each provider:

1. Add a class implementing `App\Contracts\FlightSupplier`.
2. Implement `search(array $criteria): array` and `book(array $bookingData): array`.
3. Put provider-specific HTTP calls, authentication, timeouts and response mapping in that class.
4. Register the adapter in `config/flight_suppliers.php`; keep it disabled until credentials and integration tests are ready.
5. Store provider credentials in environment variables, never in source control.

The adapter receives provider criteria/payloads and returns arrays. Preserve provider offer identifiers and the original booking payload in the quote snapshot so a later booking request can submit the correct provider data.

The registry is `App\Services\FlightSuppliers\FlightSupplierRegistry`.

No supplier is enabled by default. Manual flights continue to use the existing legacy inventory and quote path. External suppliers must not be routed through manual inventory revalidation.

## Payment and booking confirmation

After a verified Stripe Checkout payment, `ModuleSupplierBookingService` submits external flight bookings using the saved `supplier_booking_data` and stable platform booking reference. Supplier adapters return a normalized `confirmed`, `pending` or `failed` result, plus optional `pnr`, `raw_response` and `error`.

Manual inventory created by the Laravel quote flow (source `legacy_manual_flights`) is confirmed locally after payment and is never sent to an external flight API. External supplier adapters must not be enabled until the provider's quote/search and booking payload contract has been tested. The booking reference is a provider idempotency key only if that provider explicitly guarantees deduplication; otherwise it is a correlation reference. Unknown outcomes are not automatically retried.
