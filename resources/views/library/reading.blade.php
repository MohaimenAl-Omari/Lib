@extends('library.layout')
@section('title', __('Reading list'))
@section('content')
<div class="page-heading"><h1>{{ __('Reading list') }}</h1></div>
<section class="panel">
    <h2 class="h4">{{ __('Saved titles') }}</h2>
    @forelse($titles as $title)
        <div class="record py-2">
            <a href="{{ route('title', $title->id) }}">{{ $title->title }}</a>
            <form action="{{ route('reading.update') }}" method="post">@csrf<input type="hidden" name="title_id" value="{{ $title->id }}"><button class="btn btn-sm btn-outline-secondary" name="action" value="remove">{{ __('Remove') }}</button></form>
        </div>
    @empty
        <p>{{ __('Save a title from the catalog to add it here.') }}</p>
    @endforelse
    <form action="{{ route('reading.update') }}" method="post" class="mt-3 d-flex flex-wrap gap-2">
        @csrf
        @if($shareUrl)
            <label class="visually-hidden" for="share-link">{{ __('Share link') }}</label><input id="share-link" class="form-control share-link" value="{{ $shareUrl }}" readonly>
            <button type="button" class="btn btn-outline-secondary" data-copy-link>{{ __('Copy link') }}</button>
            <button class="btn btn-outline-secondary" name="action" value="revoke">{{ __('Revoke link') }}</button>
        @else
            <button class="btn btn-primary" name="action" value="share">{{ __('Create share link') }}</button>
        @endif
    </form>
    <p class="mt-2 mb-0" data-copy-status data-copied="{{ __('Link copied.') }}" data-copy-fallback="{{ __('The link is selected. Copy it using your browser.') }}" role="status"></p>
</section>
@if(auth()->user()->role === 'staff')
<section class="panel mt-4">
    <h2 class="h4">{{ __('Equipment reservations') }}</h2>
    @forelse($reservations as $reservation)
        <div class="record py-2">
            <span>{{ $reservation->title }} · <bdi>{{ $reservation->barcode }}</bdi> · {{ $reservation->starts_on }} {{ __('to') }} {{ $reservation->ends_on }}</span>
            @if($reservation->ends_on >= now(config('library.timezone'))->toDateString())
                <form action="{{ route('reserve.cancel', $reservation->id) }}" method="post">
                    @csrf
                    <button class="btn btn-sm btn-outline-secondary">{{ __('Cancel reservation') }}</button>
                </form>
            @endif
        </div>
    @empty
        <p class="mb-0">{{ __('No reservations yet.') }}</p>
    @endforelse
    {{ $reservations->links('pagination::bootstrap-5') }}
</section>
@endif
@endsection
