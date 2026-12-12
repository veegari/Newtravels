# Database compatibility audit

Updated: 12 December 2026

## Scope and safety

This is a static schema-to-code audit using `patikana_backup.sql`, which the project owner previously confirmed matches the connected Laravel Cloud database. The backup itself was not copied into this repository. Only schema definitions and aggregate structure were reviewed; account and booking values were not reproduced.

No connection to the live Laravel Cloud database was opened from this audit. No migration, seeder, schema write, reset, import, or application write was executed against the connected database.

The live database still needs a read-only `information_schema` confirmation before any migration is approved.

## Confirmed legacy schema conventions

| Area | Existing schema | Application handling |
|---|---|---|
| Customer identity | `users.id` is the integer primary key; `users.user_id` is a separate unique public string identifier. | `LegacyUser` retains `id` as its Eloquent key and uses `user_id` as the public customer reference. |
| Staff roles | `users_roles` contains `id`, `type_name`, and JSON `permissions`; there is no `user_id` column. | Role lookup uses `type_name`. |
| Role permission values | The legacy Admin permission JSON stores granted keys as empty strings, e.g. `"page_access": ""`, not boolean `true`. | Booking policy now treats a present key as granted unless its value is explicitly `false` or `null`. |
| Flight/hotel booking ownership | `flights_bookings.user_id` and `hotels_bookings.user_id` are string columns. | Customer booking ownership uses `users.user_id`. |
| Tour/car booking ownership | `tours_bookings.user_id` and `cars_bookings.user_id` are integer columns. | Booking creation, listing, detail lookup, cancellation and policy checks use `users.id` for these two modules. |
| Hotel confirmation reference | `hotels_bookings` stores the confirmation value in `booking_pnr`; the other booking modules use `pnr`. | `HotelBooking` exposes the stable application property `pnr` while reading/writing whichever legacy hotel column exists. |

## Existing tables reused without recreation

The backup already contains the core tables used by the migrated application, including:

- Identity and configuration: `users`, `users_roles`, `countries`, `currencies`, `languages`, `locations`, `modules`, `markups`.
- Bookings and transactions: `flights_bookings`, `hotels_bookings`, `tours_bookings`, `cars_bookings`, `transactions`.
- Managed inventory: `hotels`, `hotels_rooms`, `hotels_settings`, `hotels_images`, `tours`, `tours_types`, `tours_images`, `tours_itinerary`, `cars`.
- Existing content: `hotels_translations`, `tours_translations`, `hotels_amenties_fk`, `rooms_amenties_fk`, `tours_inclusions`, `tours_exclusions`, `tours_inclusions_rel`, `tours_exclusions_rel`.
- Existing hotel contracts: `hotel_rate_contracts`, `hotel_contract_rates`.

The application uses these tables as they exist; the additive inventory migration does not recreate the hotel/tour content or hotel rate-contract tables.

## Additive tables not present in the backup schema

The following are new application support tables. Their migrations create only these new tables:

- `password_reset_tokens`
- `booking_audit_events`
- `booking_quote_claims`
- `car_images`
- `cars_translations`
- `hotel_room_blocked_dates`

These migrations have not been run against the connected database.

## Contact-field migration

The existing hotel, tour and car booking schemas contain undersized legacy contact fields (including numeric phone columns). The additive `phone_e164` migration widens those fields and adds `phone_e164` to those three booking tables. It does not change the flight booking table.

The migration rollback was adjusted so it drops only the newly added `phone_e164` fields. It deliberately leaves widened legacy fields in place rather than narrowing them and risking data truncation.

## Storage engines and transaction assumptions

The backup shows the booking tables and `hotels_rooms` using InnoDB. The main `hotels` and `tours` catalogue tables use MyISAM. Transactions and row locks must therefore be relied on only for InnoDB-backed tables; writes to MyISAM catalogue rows are not transactionally rolled back.

The existing schema has few foreign-key constraints. The application does not add broad foreign keys or rewrite legacy relationships as part of this transfer.

## Fixes made during this audit

1. Corrected staff booking authorization for the legacy empty-string permission format.
2. Corrected the tour/car booking owner mapping to use the integer `users.id` rather than the public `users.user_id` string.
3. Updated customer booking lists, detail lookups, cancellation ownership and policy checks to follow each module's real owner-key type.
4. Added a hotel PNR compatibility mapping for `booking_pnr`.
5. Made the contact-field migration rollback non-narrowing.
6. Added regression coverage for these schema-specific behaviors.

## Verification status

- CI runs against in-memory SQLite and does not connect to the Laravel Cloud database.
- The schema mapping above is based on the backup schema the owner confirmed matches the connected database.
- A read-only live schema comparison and a migration smoke test against a disposable MySQL/MariaDB clone remain outstanding.
- No migration has been applied to the connected database.

## Read-only live schema confirmation

Before approving any migration, run these read-only queries in the Laravel Cloud database console. They return schema metadata only, not customer or booking records.

```sql
SELECT TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN (
    'users', 'users_roles',
    'flights_bookings', 'hotels_bookings', 'tours_bookings', 'cars_bookings',
    'hotels', 'hotels_rooms', 'tours', 'cars',
    'hotel_rate_contracts', 'hotel_contract_rates',
    'password_reset_tokens', 'booking_audit_events', 'booking_quote_claims',
    'car_images', 'cars_translations', 'hotel_room_blocked_dates'
  )
ORDER BY TABLE_NAME;

SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_KEY
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN (
    'users', 'users_roles',
    'flights_bookings', 'hotels_bookings', 'tours_bookings', 'cars_bookings'
  )
ORDER BY TABLE_NAME, ORDINAL_POSITION;
```

Compare the results with the confirmed conventions above before approving the migrations. Do not run `migrate:fresh`, `db:wipe`, seeders, or any destructive database command against the connected database.
