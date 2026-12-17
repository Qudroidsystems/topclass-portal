{{-- resources/views/account/login-details.blade.php — any signed-in user changes their own username / password --}}
@extends('layouts.master')

@section('content')
<div class="main-content">
<div class="page-content">
<div class="container-fluid">
    <x-cb.hero title="Login Details" icon="ri-lock-password-line"
               :subtitle="$forced ? 'You signed in with a password the school gave you. Choose your own password to continue.' : 'Change the username and password you use to sign in.'" />

    @if(session('warning'))<div class="cb-banner warning"><i class="ri-error-warning-line"></i><div>{{ session('warning') }}</div></div>@endif
    @if(session('success'))<div class="cb-banner info"><i class="ri-checkbox-circle-line"></i><div>{{ session('success') }}</div></div>@endif

    @php
        $suggested = $user->username ?: \App\Services\Staff\StaffLoginService::makeUsername($user);
    @endphp

    <div class="row"><div class="col-lg-7 col-xl-6">
        <x-cb.card title="Sign-in details" icon="ri-user-settings-line">
            <form method="POST" action="{{ route('account.login-details.update') }}" autocomplete="off">
                @csrf @method('PUT')

                <div class="mb-3">
                    <label class="form-label" for="username">Username</label>
                    <input type="text" name="username" id="username" class="form-control @error('username') is-invalid @enderror"
                           value="{{ old('username', $suggested) }}" required minlength="3" maxlength="30" autocomplete="username"
                           pattern="[A-Za-z0-9][A-Za-z0-9._\-]*">
                    <div class="form-text">You can sign in with this username or with your email ({{ $user->email }}).@unless($user->username) This is a suggestion — change it if you like.@endunless</div>
                    @error('username')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <hr class="my-4">
                <h6 class="mb-3">{{ $forced ? 'Choose your password' : 'Change password' }} @unless($forced)<small class="text-muted fw-normal">(leave blank to keep your current one)</small>@endunless</h6>

                <div class="mb-3">
                    <label class="form-label" for="password">New password</label>
                    <input type="password" name="password" id="password" class="form-control @error('password') is-invalid @enderror" @if($forced) required @endif autocomplete="new-password">
                    <div class="form-text">At least 8 characters, with letters and numbers.</div>
                    @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label class="form-label" for="password_confirmation">Confirm new password</label>
                    <input type="password" name="password_confirmation" id="password_confirmation" class="form-control" @if($forced) required @endif autocomplete="new-password">
                </div>

                @unless($forced)
                    <hr class="my-4">
                    <div class="mb-3">
                        <label class="form-label" for="current_password">Current password</label>
                        <input type="password" name="current_password" id="current_password" class="form-control @error('current_password') is-invalid @enderror" required autocomplete="current-password">
                        <div class="form-text">Needed to save any change.</div>
                        @error('current_password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                @endunless

                <button class="action-btn btn-primary-cb"><i class="ri-save-line"></i>Save</button>
            </form>
        </x-cb.card>
    </div></div>
</div>
</div>
</div>
@endsection
