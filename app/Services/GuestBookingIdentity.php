<?php

namespace App\\Services;

use App\\Models\\LegacyUser;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Hash;
use Illuminate\\Support\\Str;

class GuestBookingIdentity
{
    public function resolve(Request $request): LegacyUser
    {
        $userId = (string) $request->session()->get('guest_booking_user_id', '');
        if ($userId !== '') {
            $existing = LegacyUser::query()
                ->where('user_id', $userId)
                ->where('user_type', 'Customer')
                ->where('status', '1')
                ->first();
            if ($existing) {
                return $existing;
            }
        }

        $guest = DB::transaction(function (): LegacyUser {
            $uuid = (string) Str::uuid();
            return LegacyUser::query()->create([
                'user_id' => 'guest-'.Str::lower(Str::random(32)),
                'first_name' => 'Guest',
                'last_name' => 'Traveller',
                'email' => 'guest+'.str_replace('-', '', $uuid).'@guest.umepata.invalid',
                'password' => Hash::make(Str::random(64)),
                'status' => '1',
                'user_type' => 'Customer',
                'created_at' => now(),
                'currency_id' => DB::table('currencies')->where('default', 1)->value('name'),
            ]);
        });

        $request->session()->put('guest_booking_user_id', (string) $guest->user_id);
        return $guest;
    }
}
