@extends('layouts.auth')
@section('title', __('messages.register'))

@section('content')
    <h1>{{ __('messages.create_account') }}</h1>
    <p class="auth-subtitle">{{ __('messages.join_and_shop', ['site' => $settings['site_name'] ?? 'Nawarika']) }}</p>

    <form method="POST" action="{{ route('register') }}">
        @csrf
        <div class="form-group">
            <label for="name">{{ __('messages.full_name') }}</label>
            <input type="text" id="name" name="name" class="form-control" value="{{ old('name') }}" placeholder="{{ __('messages.full_name_placeholder') }}" required autofocus>
            @error('name') <div class="form-error">{{ $message }}</div> @enderror
        </div>
        <div class="form-group">
            <label for="email">{{ __('messages.email_address') }}</label>
            <input type="email" id="email" name="email" class="form-control" value="{{ old('email') }}" placeholder="you@example.com" required>
            @error('email') <div class="form-error">{{ $message }}</div> @enderror
        </div>
        <div class="form-group">
            <label for="password">{{ __('messages.password') }}</label>
            <input type="password" id="password" name="password" class="form-control" placeholder="••••••••" required>
            @error('password') <div class="form-error">{{ $message }}</div> @enderror
        </div>
        <div class="form-group">
            <label for="password_confirmation">{{ __('messages.confirm_password') }}</label>
            <input type="password" id="password_confirmation" name="password_confirmation" class="form-control" placeholder="••••••••" required>
        </div>
        <button type="submit" class="btn btn-primary btn-block btn-lg">{{ __('messages.create_account') }}</button>
    </form>

    <div class="auth-footer">
        {{ __('messages.already_have_account') }} <a href="{{ route('login') }}">{{ __('messages.sign_in') }}</a>
    </div>
@endsection
