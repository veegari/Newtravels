<?php

namespace Tests\Feature;

use App\Auth\LegacyEloquentUserProvider;
use App\Models\LegacyUser;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;

class LegacyPasswordCompatibilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('user_id')->unique();
            $table->string('first_name')->default('');
            $table->string('last_name')->default('');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('status')->default('1');
            $table->string('user_type')->nullable();
        });
    }

    public function test_valid_legacy_md5_password_is_upgraded_after_login_verification(): void
    {
        $user = LegacyUser::create([
            'user_id' => 'legacy-1001',
            'email' => 'legacy@example.test',
            'password' => md5('correct-horse'),
            'status' => '1',
        ]);

        $provider = new LegacyEloquentUserProvider(app('hash'), LegacyUser::class);

        $this->assertTrue($provider->validateCredentials($user, ['password' => 'correct-horse']));

        $user->refresh();

        $this->assertNotSame(md5('correct-horse'), $user->password);
        $this->assertTrue(Hash::check('correct-horse', $user->password));
    }

    public function test_invalid_legacy_password_is_rejected_without_changing_hash(): void
    {
        $legacyHash = md5('correct-horse');

        $user = LegacyUser::create([
            'user_id' => 'legacy-1002',
            'email' => 'wrong@example.test',
            'password' => $legacyHash,
            'status' => '1',
        ]);

        $provider = new LegacyEloquentUserProvider(app('hash'), LegacyUser::class);

        $this->assertFalse($provider->validateCredentials($user, ['password' => 'wrong-password']));
        $this->assertSame($legacyHash, $user->fresh()->password);
    }

    public function test_inactive_legacy_account_is_rejected(): void
    {
        $user = LegacyUser::create([
            'user_id' => 'legacy-1003',
            'email' => 'inactive@example.test',
            'password' => md5('correct-horse'),
            'status' => '0',
        ]);

        $provider = new LegacyEloquentUserProvider(app('hash'), LegacyUser::class);

        $this->assertFalse($provider->validateCredentials($user, ['password' => 'correct-horse']));
        $this->assertSame(md5('correct-horse'), $user->fresh()->password);
    }

    public function test_laravel_password_hash_remains_supported(): void
    {
        $user = LegacyUser::create([
            'user_id' => 'legacy-1004',
            'email' => 'modern@example.test',
            'password' => Hash::make('modern-password'),
            'status' => '1',
        ]);

        $provider = new LegacyEloquentUserProvider(app('hash'), LegacyUser::class);

        $this->assertTrue($provider->validateCredentials($user, ['password' => 'modern-password']));
    }
    public function test_laravel_session_login_uses_legacy_provider_and_upgrades_hash(): void
    {
        $user = LegacyUser::create([
            'user_id' => 'legacy-1005',
            'email' => 'session-login@example.test',
            'password' => md5('session-password'),
            'status' => '1',
        ]);

        $this->assertTrue(Auth::guard('web')->attempt([
            'email' => 'session-login@example.test',
            'password' => 'session-password',
        ]));

        $this->assertAuthenticatedAs($user->fresh());
        $this->assertTrue(Hash::check('session-password', $user->fresh()->password));
    }

}
