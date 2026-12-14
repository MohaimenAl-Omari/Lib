@extends('library.auth-layout')
@section('title', __('Sign in'))
@section('auth-form')
        <h1>{{ __('Sign in') }}</h1>
        <form action="{{ route('login') }}" method="post" class="stacked-form w-100">
            @csrf
            <div class="field">
                <label for="email">{{ __('Email') }}</label>
                <input id="email" class="form-control" type="email" name="email" value="{{ old('email') }}" autocomplete="username" required maxlength="255">
            </div>
            <div class="field">
                <label for="password">{{ __('LibraLoan password') }}</label>
                <input id="password" class="form-control" type="password" name="password" autocomplete="current-password" required>
            </div>
            <button class="btn btn-primary">{{ __('Sign in') }}</button>
        </form>
        <div class="auth-options">
            <a class="btn btn-outline-secondary" href="{{ route('register') }}">{{ __('Create an account') }}</a>
            @if(config('library.oidc_issuer'))
                <a href="{{ route('oidc.start') }}">{{ __('University test sign-in') }}</a>
            @endif
        </div>
@endsection
