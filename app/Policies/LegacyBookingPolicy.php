<?php

namespace App\Policies;

use App\Models\LegacyBooking;
use App\Models\LegacyUser;
use App\Models\LegacyUserRole;

class LegacyBookingPolicy
{
    public function viewAny(LegacyUser $user): bool
    {
        if (! $this->isActive($user)) {
            return false;
        }

        if ($user->user_type === 'Customer') {
            return true;
        }

        return $this->hasBookingPermission($user, 'page_access');
    }

    public function view(LegacyUser $user, LegacyBooking $booking): bool
    {
        if (! $this->isActive($user)) {
            return false;
        }

        if ($user->user_type === 'Customer') {
            $ownerId = in_array($booking->getTable(), ['tours_bookings', 'cars_bookings'], true)
                ? ($user->getKey() ?? $user->user_id)
                : $user->user_id;

            return $ownerId !== null && (string) $booking->user_id === (string) $ownerId;
        }

        return $this->hasBookingPermission($user, 'page_access');
    }

    public function update(LegacyUser $user, LegacyBooking $booking): bool
    {
        return $this->isActive($user)
            && $user->user_type !== 'Customer'
            && $this->hasBookingPermission($user, 'page_access')
            && $this->hasBookingPermission($user, 'edit');
    }

    private function isActive(LegacyUser $user): bool
    {
        return (string) $user->status === '1';
    }

    private function hasBookingPermission(LegacyUser $user, string $permission): bool
    {
        if (! $user->user_type) {
            return false;
        }

        $rawPermissions = LegacyUserRole::query()
            ->where('type_name', $user->user_type)
            ->value('permissions');

        if (! is_string($rawPermissions) || $rawPermissions === '') {
            return false;
        }

        $permissions = json_decode($rawPermissions);

        if (! is_object($permissions)
            || ! isset($permissions->bookings)
            || ! is_object($permissions->bookings)
            || ! property_exists($permissions->bookings, $permission)) {
            return false;
        }

        // The legacy roles table stores granted permissions as empty strings,
        // not booleans. Match the legacy permission-key semantics while still
        // rejecting explicit false/null values.
        $value = $permissions->bookings->{$permission};

        return $value !== false && $value !== null;
    }
}
