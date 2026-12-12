# Booking cancellation and refunds

## Customer request

Customers can submit a cancellation request from their booking details. The request is owner-scoped and stored in the booking's existing `booking_data` JSON field. It does not directly change a confirmed booking to cancelled and does not trigger a refund.

## Supplier verification

The current supplier adapters do not expose documented cancellation endpoints. Staff must verify the outcome directly with the supplier and record the supplier cancellation reference and review note. Only a recorded `confirmed` outcome changes the booking status to `cancelled` and makes a paid Stripe booking eligible for a refund.

`App\Contracts\SupplierBookingCancellation` is the optional adapter capability for a future supplier API integration. An adapter must not implement it until the provider's cancellation rules, fees, and status lookup are confirmed. Pending or unknown outcomes must be reconciled before another cancellation request.

Managed hotel inventory is excluded from this new flow and remains on its existing reservation process.

## Stripe refunds

The admin can request a full refund only after cancellation is confirmed and the original payment is a Stripe PaymentIntent. The refund amount and currency come from the saved booking, never from the browser. A stable Stripe idempotency key prevents duplicate refund creation.

- `processing` and `unknown` are not resubmitted automatically.
- A signed `refund.updated` webhook updates the refund status.
- Payment status changes to `refunded` only after Stripe reports `succeeded`.
- Failed or unknown refunds require gateway reconciliation before further action.
- Partial refunds and non-Stripe gateway refunds are not implemented in this milestone.

No supplier cancellation or refund is sent during tests. No credentials are stored in Git.
