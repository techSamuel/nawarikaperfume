@extends('layouts.auth')
@section('title', __('messages.login'))

@section('content')
    <h1>{{ __('messages.welcome_back') }}</h1>
    <p class="auth-subtitle">{{ __('messages.sign_in_subtitle') }}</p>

    <form method="POST" action="{{ route('login') }}">
        @csrf
        <div class="form-group">
            <label for="email">{{ __('messages.email_address') }}</label>
            <input type="email" id="email" name="email" class="form-control" value="{{ old('email') }}" placeholder="you@example.com" required autofocus>
            @error('email') <div class="form-error">{{ $message }}</div> @enderror
        </div>
        <div class="form-group">
            <label for="password">{{ __('messages.password') }}</label>
            <input type="password" id="password" name="password" class="form-control" placeholder="••••••••" required>
            @error('password') <div class="form-error">{{ $message }}</div> @enderror
        </div>
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:24px;">
            <label style="display:flex; align-items:center; gap:8px; font-size:0.85rem; color:var(--text-secondary); cursor:pointer;">
                <input type="checkbox" name="remember" style="accent-color:var(--accent-primary);">
                {{ __('messages.remember_me') }}
            </label>
        </div>
        <button type="submit" class="btn btn-primary btn-block btn-lg">{{ __('messages.sign_in') }}</button>
    </form>

    <div class="auth-footer">
        {{ __('messages.no_account') }} <a href="{{ route('register') }}">{{ __('messages.create_one') }}</a>
    </div>
@endsection
