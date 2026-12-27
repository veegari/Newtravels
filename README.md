# Umepata — Laravel travel platform

This repository is the Laravel application for Umepata. It replaces the former PHPTravel runtime with a native Laravel application; the legacy PHPTravel runtime is not part of this repository.

## Application

- Laravel 13 / PHP 8.3+
- Livewire 4 and Flux UI
- Tailwind CSS 4 and Vite Plus
- MySQL through Laravel's standard database connection
- Managed inventory for hotels, tours and cars
- Customer accounts, booking management, supplier adapters, payment lifecycle and administrator tools

## Laravel Cloud database

The application uses Laravel Cloud's injected `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` variables. Keep credentials in the Cloud environment; never commit them.

**Database safety:** the transfer did not execute migrations, seeders, schema changes, resets or writes against the connected database. Do not run `php artisan migrate`, `migrate:fresh`, seeders or destructive schema commands against the connected database without a separately approved database change. **Laravel Cloud runs `php artisan migrate --force` on every deploy (confirmed by the project owner, 17 Dec 2026), so a migration file pushed to `main` is applied to the connected database on the next deploy: get approval before committing one.** CI tests are configured for an isolated in-memory SQLite database.

**Database change (applied by the deploy migration):** `database/migrations/2026_12_15_000001_create_vacation_rental_details_table.php` adds one new table, `vacation_rental_details`, for Vacation Rentals (bnb). It changes no existing table. Until the table exists, Vacation Rentals (bnb) search shows an "opening soon" message and the admin rental fields stay hidden; Hotels keep working as before.

**Database change (applied by the deploy migration):** `database/migrations/2026_12_16_000001_create_houses_tables.php` adds two new tables, `houses` and `house_images`, for Houses (rent and sale). It changes no existing table. Until the tables exist, the Houses search shows an "opening soon" message and the admin Houses screens show a notice; everything else keeps working as before. Approved by the project owner on 17 Dec 2026; it runs with the deploy migration, and it skips a table that already exists, so a retry is safe. Contact buttons on house pages use `config/umepata.php` (phone and email, overridable with `UMEPATA_CONTACT_PHONE` and `UMEPATA_CONTACT_EMAIL`).

## Local development

```sh
composer install
npm ci
cp .env.example .env
php artisan key:generate
npm run dev
```

Set a disposable local database before running tests.

## Build and deployment

```sh
npm run build
php artisan storage:link --force
php artisan test
```

Inventory images are stored on Laravel's public disk under `storage/app/public`. Ensure the deployment process creates or refreshes the public storage symlink.

## Supplier and payment integrations

Supplier adapters are structured for provider credentials and API implementations to be configured later. Do not enable live suppliers until credentials, provider environments, test bookings and reconciliation procedures have been verified. Payment credentials are also configured later; never commit secrets.

### Flight card payments (Nuitee + Stripe)

The flight review page can take a card payment through the Stripe payment that Nuitee creates for each prebook. It is **off by default**; the page then keeps asking travellers to call or email. Settings (environment values only, never in code or Git):

- `FLIGHT_CARD_PAYMENTS=true` shows the card form.
- `NUITEE_STRIPE_PUBLISHABLE_KEY` is only a fallback for the Stripe public key (`pk_test_…` or `pk_live_…`) in case Nuitee's prebook answer does not include one.

Card numbers are typed into Stripe's own fields and never reach this site. After Stripe accepts the card, the server asks Stripe (public key + the payment's client secret, no Stripe secret key) whether the payment is good, and only then asks Nuitee to issue the ticket. Try it with Nuitee's sandbox API key and Stripe test cards before switching it on for the live key. Paid bookings are not stored in the database; they are logged, emailed to `umepata.contact.email`, and visible in the Nuitee dashboard.

## Deployment readiness

A successful code transfer or CI run is not production certification. Complete dependency-lockfile validation, MySQL compatibility testing, staging booking/payment tests, supplier certification and operational rollback planning before production cutover.
