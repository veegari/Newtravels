# External hotel supplier adapters

This directory is the extension point for external hotel-provider APIs.

For each external provider:

1. Add a class implementing `App\Contracts\HotelSupplier`.
2. Implement `details(array $criteria): array` and `book(array $bookingData, string $idempotencyKey): array`.
3. `details()` must return a normalized array with `hotel` and `rooms` keys. Each room contains an `id`, `name` and `options` array. Each option contains its native `id`, total-stay `price`, `currency` and original `booking_data` array. The hotel object should include `id`, `name`, `city`, `country`, `address`, `stars`, `phone`, `email`, `website`, `image` and `location_cords` when supplied by the provider.
4. `book()` must use the supplied stable idempotency key with the provider whenever supported. Return a normalized `status` of `confirmed`, `pending` or `failed`, and optional `pnr`, `raw_response` and `error` fields. Only return `failed` when the provider definitively rejected the reservation; uncertain timeouts must throw so the platform records an unknown outcome.
5. Put provider-specific HTTP calls, authentication, timeouts and response mapping in that adapter.
6. Register the adapter in `config/hotel_suppliers.php`; keep it disabled until credentials and integration tests are ready.
7. Store provider credentials in environment variables, never in source control.

Preserve the provider's native hotel, room, rate and offer identifiers, together
with the original booking payload in the quote snapshot. The booking adapter
must submit the provider-specific payload required to complete that reservation.

The registry is `App\Services\HotelSuppliers\HotelSupplierRegistry`.

## Keep managed inventory separate

The legacy managed-hotel inventory workflow (including `hotel_twc`) is not an
external supplier. Its room availability checks, database row locks, capacity
validation and reservation writes must remain in the dedicated managed
inventory workflow. Do not register managed inventory in this registry or
route its bookings through an external supplier adapter.

Manual hotel catalogue handling also remains distinct from external provider
adapters. The authenticated `POST /quotes/hotels` endpoint asks the configured
adapter for fresh hotel details, selects the requested native room/rate IDs,
converts the supplier's total-stay price into the requested platform currency,
applies the configured hotel markup and issues a customer-bound encrypted quote.
At booking creation the quote is revalidated by fetching the offer again and
comparing its price, room/rate identifiers and supplier booking payload.

The `HotelSupplierBookingService` coordinates payment and provider booking. A trusted payment-gateway integration must call `confirmPayment()` only after independently verifying the gateway event. It checks the paid amount and currency against the saved booking, records the transaction, marks payment as paid and submits the native provider payload.

The platform booking reference is passed as the provider idempotency key where the provider supports one. For Hotelbeds, it is sent as `clientReference` for tracking and reconciliation; Hotelbeds documentation does not promise that this field deduplicates repeated booking requests. Repeated payment callbacks do not submit the provider booking twice at the platform layer. Provider outcomes are stored as `confirmed`, `pending`, `failed` or `unknown`; ambiguous timeouts are never automatically retried. Only definitive provider rejections can use `retryFailedBooking()`, reusing the same reference. Unknown Hotelbeds outcomes must be reconciled with Hotelbeds using the client reference before any retry.

Payment remains `paid` if a supplier rejects or cannot confirm the reservation; refund handling is a separate payment workflow and is not automated here. No public payment callback route is added until a concrete gateway integration can verify signatures and settlement details.

No external hotel supplier is enabled by default.