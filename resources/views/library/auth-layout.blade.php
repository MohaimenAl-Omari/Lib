@extends('library.layout')

@section('content')
<div class="auth-grid">
    <section class="panel auth-panel">
        @yield('auth-form')
    </section>
    <section class="hero auth-hero">
        <p class="eyebrow">{{ __('JUST MAIN LIBRARY') }}</p>
        <h2>{{ __('Your library,') }} {{ __('at your fingertips.') }}</h2>
        <p>{{ __('Find books and equipment, manage your loans, and pick up reserved copies at the library desk.') }}</p>
    </section>
</div>
@endsection
