@extends('library.auth-layout')
@section('title', __('Create an account'))
@section('auth-form')
    <h1>{{ __('Create an account') }}</h1>
    <form action="{{ route('register') }}" method="post" class="stacked-form w-100">
        @csrf
        <div class="field">
            <label for="name">{{ __('Name') }}</label>
            <input id="name" class="form-control" name="name" value="{{ old('name') }}" autocomplete="name" required maxlength="180">
        </div>
        <div class="field">
            <label for="email">{{ __('Email') }}</label>
            <input id="email" class="form-control" type="email" name="email" value="{{ old('email') }}" autocomplete="username" required maxlength="255">
        </div>
        <div class="field">
            <label for="password">{{ __('LibraLoan password') }}</label>
            <input id="password" class="form-control" type="password" name="password" autocomplete="new-password" required minlength="8">
        </div>
        <div class="field">
            <label for="password-confirmation">{{ __('Confirm password') }}</label>
            <input id="password-confirmation" class="form-control" type="password" name="password_confirmation" autocomplete="new-password" required minlength="8">
        </div>
        <button class="btn btn-primary">{{ __('Create an account') }}</button>
    </form>
    <a href="{{ route('login') }}">{{ __('Sign in') }}</a>
@endsection
