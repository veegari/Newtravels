<?php

namespace App\Http\Controllers\Admin;

use App\Models\LegacyUser;
use App\Models\LegacyUserRole;
use App\Repositories\LegacyBookingRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class CustomerController extends \Illuminate\Routing\Controller
{
    public function index(Request $request): View
    {
        $this->authorizeUsers('page_access');

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        $customers = LegacyUser::query()
            ->where('user_type', 'Customer')
            ->when($filters['q'] ?? null, function ($query, string $term): void {
                $query->where(function ($search) use ($term): void {
                    $search->where('first_name', 'like', '%'.$term.'%')
                        ->orWhere('last_name', 'like', '%'.$term.'%')
                        ->orWhere('email', 'like', '%'.$term.'%')
                        ->orWhere('user_id', 'like', '%'.$term.'%')
                        ->orWhere('phone', 'like', '%'.$term.'%');
                });
            })
            ->when(($filters['status'] ?? null) === 'active', fn ($query) => $query->where('status', '1'))
            ->when(($filters['status'] ?? null) === 'inactive', fn ($query) => $query->where('status', '0'))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.customers.index', compact('customers', 'filters'));
    }

    public function show(string $userId, LegacyBookingRepository $bookings): View
    {
        $this->authorizeUsers('page_access');

        $customer = LegacyUser::query()
            ->where('user_type', 'Customer')
            ->where('user_id', $userId)
            ->firstOrFail();

        $customerBookings = $bookings->forCustomer($customer->user_id);
        $customerBookings->each(fn ($booking) => $booking->setAttribute(
            'booking_module',
            str_replace('_bookings', '', $booking->getTable()),
        ));

        return view('admin.customers.show', [
            'customer' => $customer,
            'bookings' => $customerBookings->take(20),
            'bookingCount' => $customerBookings->count(),
        ]);
    }

    public function updateStatus(Request $request, string $userId): RedirectResponse
    {
        $this->authorizeUsers('edit');

        $validated = $request->validate([
            'status' => ['required', 'in:0,1'],
        ]);

        $customer = LegacyUser::query()
            ->where('user_type', 'Customer')
            ->where('user_id', $userId)
            ->firstOrFail();

        $customer->forceFill(['status' => $validated['status']])->save();

        return redirect()
            ->route('admin.customers.show', $customer->user_id)
            ->with('status', $validated['status'] === '1'
                ? 'Customer account activated.'
                : 'Customer account deactivated.');
    }

    private function authorizeUsers(string $permission): void
    {
        abort_unless(Auth::check() && Auth::user()->user_type !== 'Customer', 403);

        $rawPermissions = LegacyUserRole::query()
            ->where('type_name', Auth::user()->user_type)
            ->value('permissions');
        $permissions = is_string($rawPermissions) ? json_decode($rawPermissions, true) : null;
        $value = is_array($permissions) ? ($permissions['users'][$permission] ?? null) : null;

        // Legacy role records use the presence of a permission key (often an empty string).
        abort_unless(array_key_exists($permission, is_array($permissions['users'] ?? null) ? $permissions['users'] : [])
            && $value !== false && $value !== null, 403);
    }
}
