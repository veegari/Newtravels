<?php

namespace App\Auth;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable as UserContract;

class LegacyEloquentUserProvider extends EloquentUserProvider
{
    /**
     * Verify legacy MD5 credentials once, then upgrade the password in place.
     * New passwords are always checked with Laravel's configured hasher.
     */
    public function validateCredentials(UserContract $user, #[\SensitiveParameter] array $credentials)
    {
        $plain = $credentials['password'] ?? null;

        if (! is_string($plain) || $plain === '' || (string) ($user->status ?? '') !== '1') {
            return false;
        }

        $stored = (string) $user->getAuthPassword();

        if (preg_match('/\A[a-f0-9]{32}\z/i', $stored) === 1) {
            if (! hash_equals(strtolower($stored), md5($plain))) {
                return false;
            }

            $this->rehashPasswordIfRequired($user, $credentials, true);

            return true;
        }

        return parent::validateCredentials($user, $credentials);
    }
}
