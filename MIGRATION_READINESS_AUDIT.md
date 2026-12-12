# Laravel migration transfer status

Updated: 12 December 2026

This document tracks the application code transferred from the `travels/laravel-migration` branch into the root of `Newtravels`.

## Scope transferred

- Customer authentication and account pages using the legacy-compatible user provider.
- Customer booking history, booking details and invoice views.
- Administrator dashboard, booking and customer management.
- Hotel, tour and car managed-inventory administration and detail/search pages.
- Booking quote, lifecycle, audit, cancellation/refund and supplier reconciliation services.
- Hotel, flight, tour and car supplier extension points.
- Payment checkout and webhook handlers.
- Application routes, views, configuration, tests and additive migration files.

## Compatibility work

The destination remains on its Laravel 13 dependency set and Vite Plus tooling. Application bootstrap, provider registration, Composer scripts and test configuration are reconciled for the migrated application. Fortify starter routes are not registered as the application uses the migrated customer authentication flow.

## Database safety

The transfer does not execute migrations, seeders, schema changes, resets or writes against the connected Laravel Cloud database. PHPUnit is configured to use an in-memory SQLite database. Review all additive migrations and certify them against a disposable MySQL copy before any separately approved database operation.

## Verification

The destination branch must pass Composer validation/install, asset compilation, PHP syntax checks and the feature suite before the transfer is considered validated. A green CI run does not by itself certify production readiness or live supplier/payment integrations.
