@extends('layouts.customer')
@section('title', 'My profile')
@section('content')
<div class="container pt-main">
    <div class="row g-4">
        <div class="col-lg-3">@include('customer.partials.sidebar')</div>
        <div class="col-lg-9">
            <div class="mb-4"><div class="pt-eyebrow mb-2">Account settings</div><h1 class="pt-title mb-1">My profile</h1><p class="pt-muted mb-0">Manage your personal and contact information.</p></div>
            <section class="pt-card pt-content">
                <form method="POST" action="{{ route('customer.profile.update') }}">
                    @csrf @method('PUT')
                    <h2 class="h5 fw-bold mb-3">Personal information</h2>
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label" for="first_name">First name</label><input class="form-control" id="first_name" name="first_name" value="{{ old('first_name', $user->first_name) }}" required autocomplete="given-name"></div>
                        <div class="col-md-6"><label class="form-label" for="last_name">Last name</label><input class="form-control" id="last_name" name="last_name" value="{{ old('last_name', $user->last_name) }}" required autocomplete="family-name"></div>
                        <div class="col-12"><label class="form-label" for="email">Email address</label><input class="form-control" id="email" type="email" value="{{ $user->email }}" disabled><div class="form-text">Contact support if you need to change your email address.</div></div>
                        <div class="col-md-5"><label class="form-label" for="phone_country_code">Phone country</label><select class="form-select" id="phone_country_code" name="phone_country_code" required>@foreach ($countries as $country)<option value="{{ $country->id }}" @selected((string) old('phone_country_code', $user->phone_country_code) === (string) $country->id)>{{ $country->nicename }} (+{{ $country->phonecode }})</option>@endforeach</select></div>
                        <div class="col-md-7"><label class="form-label" for="phone">Phone number</label><input class="form-control" id="phone" name="phone" type="tel" value="{{ old('phone', $user->phone) }}" required autocomplete="tel"></div>
                    </div>
                    <hr class="my-4">
                    <h2 class="h5 fw-bold mb-3">Address</h2>
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label" for="country_code">Country of residence</label><select class="form-select" id="country_code" name="country_code"><option value="">Select country</option>@foreach ($countries as $country)<option value="{{ $country->id }}" @selected((string) old('country_code', $user->country_code) === (string) $country->id)>{{ $country->nicename }}</option>@endforeach</select></div>
                        <div class="col-md-6"><label class="form-label" for="state">State / region</label><input class="form-control" id="state" name="state" value="{{ old('state', $user->state) }}"></div>
                        <div class="col-md-6"><label class="form-label" for="city">City</label><input class="form-control" id="city" name="city" value="{{ old('city', $user->city) }}"></div>
                        <div class="col-md-6"><label class="form-label" for="address1">Address line 1</label><input class="form-control" id="address1" name="address1" value="{{ old('address1', $user->address1) }}"></div>
                        <div class="col-12"><label class="form-label" for="address2">Address line 2 <span class="fw-normal text-muted">(optional)</span></label><input class="form-control" id="address2" name="address2" value="{{ old('address2', $user->address2) }}"></div>
                    </div>
                    <hr class="my-4">
                    <h2 class="h5 fw-bold mb-1">Change password</h2><p class="small pt-muted mb-3">Leave these fields blank if you do not want to change your password.</p>
                    <div class="row g-3">
                        <div class="col-12"><label class="form-label" for="current_password">Current password</label><input class="form-control" id="current_password" name="current_password" type="password" autocomplete="current-password"></div>
                        <div class="col-md-6"><label class="form-label" for="new_password">New password</label><input class="form-control" id="new_password" name="new_password" type="password" minlength="8" autocomplete="new-password"></div>
                        <div class="col-md-6"><label class="form-label" for="new_password_confirmation">Confirm new password</label><input class="form-control" id="new_password_confirmation" name="new_password_confirmation" type="password" minlength="8" autocomplete="new-password"></div>
                    </div>
                    <div class="d-flex justify-content-end mt-4"><button class="btn btn-primary" type="submit">Save changes</button></div>
                </form>
            </section>
        </div>
    </div>
</div>
@endsection
