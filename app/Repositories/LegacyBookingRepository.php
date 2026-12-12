<?php

namespace App\Repositories;

use App\Models\CarBooking;
use App\Models\FlightBooking;
use App\Models\HotelBooking;
use App\Models\LegacyBooking;
use App\Models\LegacyUser;
use App\Models\TourBooking;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;

class LegacyBookingRepository
{
    /**
     * Explicit allowlist: request input is never used as a table name.
     *
     * @var array<string, class-string<LegacyBooking>>
     */
    private const MODULES = [
        'flights' => FlightBooking::class,
        'hotels' => HotelBooking::class,
        'tours' => TourBooking::class,
        'cars' => CarBooking::class,
    ];

    /**
     * Return a customer's bookings across all supported legacy modules.
     * The user ID is always supplied by the authenticated account layer.
     *
     * @return Collection<int, LegacyBooking>
     */
    public function forCustomer(LegacyUser|string|int $customer): Collection
    {
        return collect(self::MODULES)
            ->flatMap(function (string $model, string $module) use ($customer): Collection {
                return $model::query()
                    ->forCustomer($this->ownerIdFor($module, $customer))
                    ->get();
            })
            ->sortByDesc(fn (LegacyBooking $booking) => [
                $booking->booking_date,
                $booking->getKey(),
            ])
            ->values();
    }

    /**
     * Find a booking only inside a known module and only for its owner.
     *
     * @throws ModelNotFoundException
     */
    public function findForCustomer(string $module, string $reference, LegacyUser|string|int $customer): LegacyBooking
    {
        $model = self::MODULES[$module] ?? null;

        if ($model === null) {
            throw (new ModelNotFoundException())->setModel(LegacyBooking::class);
        }

        return $model::query()
            ->forCustomer($this->ownerIdFor($module, $customer))
            ->withReference($reference)
            ->firstOrFail();
    }

    /**
     * The legacy schema is inconsistent: hotel/flight bookings store the
     * public users.user_id string, while tour/car bookings store users.id.
     * Keep that distinction at the repository boundary.
     */
    public function ownerIdFor(string $module, LegacyUser|string|int $customer): string
    {
        if (! isset(self::MODULES[$module])) {
            throw (new ModelNotFoundException())->setModel(LegacyBooking::class);
        }

        if (! $customer instanceof LegacyUser) {
            return (string) $customer;
        }

        if (in_array($module, ['tours', 'cars'], true) && $customer->getKey() !== null) {
            return (string) $customer->getKey();
        }

        return (string) $customer->user_id;
    }

    /**
     * Return all bookings for authorized staff, with filters applied consistently
     * across the four legacy booking tables.
     *
     * @return Collection<int, LegacyBooking>
     */
    public function forAdmin(array $filters = []): Collection
    {
        $modules = isset($filters['module']) && isset(self::MODULES[$filters['module']])
            ? [$filters['module'] => self::MODULES[$filters['module']]]
            : self::MODULES;

        return collect($modules)
            ->flatMap(function (string $model, string $module) use ($filters): Collection {
                $query = $model::query();

                foreach (['booking_status', 'payment_status', 'supplier'] as $field) {
                    if (! empty($filters[$field])) {
                        $query->where($field, $filters[$field]);
                    }
                }

                if (! empty($filters['reference'])) {
                    $query->where('booking_ref_no', 'like', '%'.$filters['reference'].'%');
                }
                if (! empty($filters['booking_date'])) {
                    $query->whereDate('booking_date', $filters['booking_date']);
                }

                return $query->get()->each(function (LegacyBooking $booking) use ($module): void {
                    $booking->setAttribute('booking_module', $module);
                });
            })
            ->when(! empty($filters['supplier_booking_status']), function (Collection $items) use ($filters): Collection {
                return $items->filter(function (LegacyBooking $booking) use ($filters): bool {
                    $data = $this->decodeBookingData($booking->booking_data ?? null);
                    return ($data['supplier_booking_status'] ?? 'not_recorded') === $filters['supplier_booking_status'];
                });
            })
            ->when(! empty($filters['cancellation_status']), function (Collection $items) use ($filters): Collection {
                return $items->filter(fn (LegacyBooking $booking): bool =>
                    ($this->decodeBookingData($booking->booking_data ?? null)['cancellation_status'] ?? 'not_requested') === $filters['cancellation_status']
                );
            })
            ->when(! empty($filters['refund_status']), function (Collection $items) use ($filters): Collection {
                return $items->filter(fn (LegacyBooking $booking): bool =>
                    ($this->decodeBookingData($booking->booking_data ?? null)['refund_status'] ?? 'not_requested') === $filters['refund_status']
                );
            })
            ->sortByDesc(fn (LegacyBooking $booking) => [
                $booking->booking_date,
                $booking->getKey(),
            ])
            ->values();
    }

    public function findForAdmin(string $module, string $reference): LegacyBooking
    {
        $model = self::MODULES[$module] ?? null;
        if ($model === null) {
            throw (new ModelNotFoundException())->setModel(LegacyBooking::class);
        }

        $booking = $model::query()->withReference($reference)->firstOrFail();
        $booking->setAttribute('booking_module', $module);

        return $booking;
    }

    private function decodeBookingData(mixed $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return is_array($value) ? $value : [];
    }

    /**
     * Expose the supported module keys for validation and UI generation.
     *
     * @return list<string>
     */
    public function modules(): array
    {
        return array_keys(self::MODULES);
    }
}
