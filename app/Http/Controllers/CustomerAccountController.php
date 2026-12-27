<?php

namespace App\Http\Controllers;

use App\Models\LegacyUser;
use App\Models\FlightBooking;
use App\Repositories\LegacyBookingRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class CustomerAccountController extends \Illuminate\Routing\Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route(
                Auth::user()->user_type === 'Customer' ? 'customer.dashboard' : 'admin.dashboard'
            );
        }

        return view('customer.auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:250'],
            'password' => ['required', 'string'],
        ]);

        $credentials['email'] = mb_strtolower(trim($credentials['email']));

        if (! Auth::attempt($credentials, false)) {
            return back()->withErrors([
                'email' => 'The email address or password is incorrect, or this account is not active.',
            ])->onlyInput('email');
        }

        $request->session()->regenerate();

        $destination = Auth::user()->user_type === 'Customer'
            ? route('customer.dashboard')
            : route('admin.dashboard');

        return redirect()->intended($destination);
    }

    public function showSignup(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('customer.dashboard');
        }

        $countries = DB::table('countries')->where('country_status', '1')->orderBy('nicename')->get(['id', 'nicename', 'phonecode']);

        return view('customer.auth.signup', compact('countries'));
    }

    public function signup(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:250'],
            'last_name' => ['required', 'string', 'max:250'],
            'phone_country_code' => ['required', 'integer', 'exists:countries,id'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+() .-]+$/'],
            'user_email' => ['required', 'email', 'max:250'],
            'password' => ['required', 'string', 'min:8', 'max:128'],
        ]);

        if (config('services.recaptcha.site_key') && config('services.recaptcha.secret')) {
            $captcha = $request->input('g-recaptcha-response');
            $response = \Illuminate\Support\Facades\Http::asForm()->timeout(8)->post(
                'https://www.google.com/recaptcha/api/siteverify',
                [
                    'secret' => config('services.recaptcha.secret'),
                    'response' => $captcha,
                    'remoteip' => $request->ip(),
                ]
            );

            if (! $response->successful() || ! $response->json('success')) {
                return back()->withErrors(['captcha' => 'Please complete the security check.'])->withInput(
                    $request->except('password')
                );
            }
        }

        $email = mb_strtolower(trim($validated['user_email']));

        if (LegacyUser::query()->where('email', $email)->exists()) {
            return back()->withErrors(['user_email' => 'An account with this email address already exists.'])
                ->withInput($request->except('password'));
        }

        $currency = DB::table('currencies')->where('default', 1)->value('name');

        if (! $currency) {
            Log::error('Customer registration is unavailable: no default currency is configured.');
            return back()->withErrors(['registration' => 'Registration is temporarily unavailable. Please try again later.'])
                ->withInput($request->except('password'));
        }

        $phone = preg_replace('/\\D+/', '', $validated['phone']);
        $userCode = (string) now()->format('YmdHis').random_int(100, 999);
        $emailCode = (string) random_int(100000, 999999);

        $user = DB::transaction(function () use ($validated, $email, $currency, $phone, $userCode, $emailCode) {
            return LegacyUser::query()->create([
                'user_id' => $userCode,
                'first_name' => trim($validated['first_name']),
                'last_name' => trim($validated['last_name']),
                'email' => $email,
                'phone_country_code' => (string) $validated['phone_country_code'],
                'phone' => $phone,
                'email_code' => $emailCode,
                'password' => Hash::make($validated['password']),
                'status' => '0',
                'currency_id' => $currency,
                'user_type' => 'Customer',
                'created_at' => now(),
            ]);
        });

        $activationUrl = route('customer.activation', [
            'user_id' => $user->user_id,
            'email_code' => $emailCode,
        ]);

        try {
            Mail::send('emails.customer-activation', [
                'user' => $user,
                'activationUrl' => $activationUrl,
                'ignoreMessage' => 'If you did not create this account, you can ignore this email.',
            ], function ($message) use ($user) {
                $message->to($user->email)->subject('Activate your Umepata account');
            });
        } catch (\Throwable $exception) {
            Log::error('Customer activation email could not be sent.', [
                'user_id' => $user->user_id,
                'exception' => $exception->getMessage(),
            ]);
        }

        return redirect()->route('customer.signup.success');
    }

    public function signupSuccess(): View
    {
        return view('customer.auth.signup-success');
    }

    public function resendActivation(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:250'],
        ]);

        $email = mb_strtolower(trim($validated['email']));
        $user = LegacyUser::query()
            ->where('email', $email)
            ->where('user_type', 'Customer')
            ->where('status', '0')
            ->first();

        if ($user) {
            $emailCode = (string) random_int(100000, 999999);
            $user->forceFill(['email_code' => $emailCode])->save();

            $activationUrl = route('customer.activation', [
                'user_id' => $user->user_id,
                'email_code' => $emailCode,
            ]);

            try {
                Mail::send('emails.customer-activation', [
                    'user' => $user,
                    'activationUrl' => $activationUrl,
                    'ignoreMessage' => 'If you did not request this email, you can ignore it.',
                ], function ($message) use ($user): void {
                    $message->to($user->email)->subject('Activate your Umepata account');
                });
            } catch (\Throwable $exception) {
                Log::error('Customer activation email could not be resent.', [
                    'user_id' => $user->user_id,
                    'exception' => $exception->getMessage(),
                ]);
            }
        }

        return back()->with('status', 'If a pending customer account matches that email address, a new activation link will be sent.');
    }

    public function activate(string $user_id, string $email_code): View
    {
        $user = LegacyUser::query()
            ->where('user_id', $user_id)
            ->where('email_code', $email_code)
            ->where('user_type', 'Customer')
            ->where('status', '0')
            ->first();

        if (! $user) {
            return view('customer.auth.activation-result', [
                'activated' => false,
                'message' => 'This activation link is invalid or has already been used.',
            ]);
        }

        $user->forceFill(['status' => '1'])->save();

        return view('customer.auth.activation-result', [
            'activated' => true,
            'message' => 'Your account has been activated. You can now sign in.',
        ]);
    }


    public function showForgotPassword(): View
    {
        return view('customer.auth.forgot-password');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:250'],
        ]);

        $email = mb_strtolower(trim($validated['email']));
        $customer = LegacyUser::query()
            ->where('email', $email)
            ->where('user_type', 'Customer')
            ->where('status', '1')
            ->exists();

        if ($customer) {
            $status = Password::sendResetLink(['email' => $email]);

            if ($status !== Password::RESET_LINK_SENT) {
                Log::warning('Customer password reset notification could not be dispatched.', [
                    'broker_status' => $status,
                ]);
            }
        }

        return back()->with('status', 'If an active customer account matches that email address, a password reset link will be sent.');
    }

    public function showResetForm(Request $request, string $token): View
    {
        return view('customer.auth.reset-password', [
            'token' => $token,
            'email' => $request->query('email', ''),
        ]);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:250'],
            'password' => ['required', 'string', 'min:8', 'max:128', 'confirmed'],
        ]);

        $email = mb_strtolower(trim($validated['email']));
        $customer = LegacyUser::query()
            ->where('email', $email)
            ->where('user_type', 'Customer')
            ->where('status', '1')
            ->exists();

        if (! $customer) {
            return back()->withErrors(['email' => 'This password reset link is invalid or expired.']);
        }

        $status = Password::reset(
            [
                'email' => $email,
                'token' => $validated['token'],
                'password' => $validated['password'],
                'password_confirmation' => $request->input('password_confirmation'),
            ],
            function (LegacyUser $user, string $password): void {
                $user->forceFill(['password' => Hash::make($password)])->save();
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')->with('status', 'Your password has been updated. Please sign in.');
        }

        return back()->withErrors(['email' => 'This password reset link is invalid or expired.']);
    }


    public function profile(): View
    {
        $user = Auth::user();
        $countries = DB::table('countries')
            ->where('country_status', '1')
            ->orderBy('nicename')
            ->get(['id', 'iso', 'nicename', 'phonecode']);

        return view('customer.profile', compact('user', 'countries'));
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:250'],
            'last_name' => ['required', 'string', 'max:250'],
            'phone_country_code' => ['required', 'integer', 'exists:countries,id'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+() .-]+$/'],
            'country_code' => ['nullable', 'integer', 'exists:countries,id'],
            'state' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'address1' => ['nullable', 'string', 'max:255'],
            'address2' => ['nullable', 'string', 'max:255'],
            'current_password' => ['required_with:new_password', 'current_password'],
            'new_password' => ['nullable', 'string', 'min:8', 'max:128', 'confirmed'],
        ]);

        $user = Auth::user();
        $user->forceFill([
            'first_name' => trim($validated['first_name']),
            'last_name' => trim($validated['last_name']),
            'phone_country_code' => (string) $validated['phone_country_code'],
            'phone' => preg_replace('/\\D+/', '', $validated['phone']),
            'country_code' => $validated['country_code'] ?? null,
            'state' => $validated['state'] ?? null,
            'city' => $validated['city'] ?? null,
            'address1' => $validated['address1'] ?? null,
            'address2' => $validated['address2'] ?? null,
        ]);

        if (! empty($validated['new_password'])) {
            $user->password = Hash::make($validated['new_password']);
        }

        $user->save();

        return back()->with('status', 'Your profile has been updated.');
    }

    public function bookings(LegacyBookingRepository $bookingsRepository): View
    {
        Gate::authorize('viewAny', FlightBooking::class);

        $bookings = $bookingsRepository
            ->forCustomer(Auth::user());

        return view('customer.bookings', compact('bookings'));
    }

    public function wallet(): View
    {
        return view('customer.wallet', ['user' => Auth::user()]);
    }

    public function dashboard(LegacyBookingRepository $bookingsRepository): View
    {
        $user = Auth::user();
        $bookings = $bookingsRepository->forCustomer($user);

        $summary = [
            'currency' => $user->currency_id ?: '—',
            'balance' => (float) ($user->balance ?? 0),
            'total_bookings' => $bookings->count(),
            'pending_payments' => $bookings->filter(fn ($booking): bool => in_array(
                strtolower((string) ($booking->payment_status ?? '')),
                ['pending', 'unpaid', 'initiated'],
                true
            ))->count(),
        ];

        $recentBookings = $bookings->take(5);

        return view('customer.dashboard', compact('summary', 'recentBookings'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
