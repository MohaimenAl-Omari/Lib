@extends('library.layout')
@section('title', $title->title)
@section('content')
<a class="back-link" href="{{ route('catalog') }}">{{ app()->isLocale('ar') ? '→' : '←' }} {{ __('Back to catalog') }}</a>
<section class="title-detail panel">
    <div class="title-art tone-{{ $title->id % 4 }}" aria-hidden="true"><span>{{ $title->type === 'book' ? '¶' : '◈' }}</span><small>{{ $title->subject }}</small></div>
    <div>
        <p class="eyebrow">{{ __(ucfirst($title->type)) }} · {{ $title->subject }}</p>
        <h1>{{ $title->title }}</h1>
        <p>{{ $title->author }}</p>
        @if($title->isbn)<p>{{ __('ISBN') }} <bdi>{{ $title->isbn }}</bdi></p>@endif
        <p><strong>{{ __(':available of :total copies available', ['available' => $title->available_count, 'total' => $title->copy_count]) }}</strong>@if(!$title->available_count) · {{ __(':count waiting', ['count' => $title->waiting_count]) }} @endif</p>
        <div class="d-flex flex-wrap gap-2">
            @if($hold)
                <a class="btn btn-primary" href="{{ route('holds') }}">{{ __('View my hold') }}</a>
            @elseif(($title->type === 'book' || !$title->available_count) && $title->copy_count && $rule)
                <form action="{{ route('hold.place') }}" method="post">@csrf<input type="hidden" name="title_id" value="{{ $title->id }}"><button class="btn btn-primary">{{ __('Place hold') }}</button></form>
            @endif
            <form action="{{ route('reading.update') }}" method="post">@csrf<input type="hidden" name="title_id" value="{{ $title->id }}"><button class="btn btn-outline-secondary" name="action" value="add">{{ __('Save to reading list') }}</button></form>
            @if(in_array(auth()->user()->role, ['librarian', 'admin'], true))
                <a class="btn btn-outline-secondary" href="{{ route('admin.title.edit', $title->id) }}">{{ __('Edit title and copies') }}</a>
            @endif
        </div>
    </div>
</section>
<section class="panel mt-4">
    <h2 class="h4">{{ __('Copies') }}</h2>
    @if($rule && $title->available_count)
        <p>{{ __('Match the barcode to the physical copy before you check it out.') }}</p>
    @elseif($rule && $title->copy_count && !$hold)
        <p>{{ __('Place a hold to join the queue for the next available copy.') }}</p>
    @elseif(!$rule && auth()->user()->role === 'student' && $title->type === 'equipment')
        <p>{{ __('Equipment loans and reservations are available to staff.') }}</p>
    @endif
    <div class="record-list">
        @forelse($copies as $copy)
            <div class="record copy-row">
                <div><strong>{{ __('Copy barcode') }}</strong> <bdi class="copy-barcode">{{ $copy->barcode }}</bdi> <span class="availability {{ $copy->status === 'Available' ? 'available' : 'unavailable' }}">{{ __($copy->status) }}</span></div>
                @if($rule && $copy->status === 'Available')
                    <form action="{{ route('borrow') }}" method="post">
                        @csrf
                        <input type="hidden" name="barcode" value="{{ $copy->barcode }}">
                        <button class="btn btn-sm btn-primary" aria-label="{{ __('Check out :barcode', ['barcode' => $copy->barcode]) }}">{{ __('Check out') }}</button>
                    </form>
                @endif
            </div>
        @empty
            <p class="mb-0">{{ __('There are no circulating copies of this title.') }}</p>
        @endforelse
    </div>
</section>
@if($title->type === 'equipment' && auth()->user()->role === 'staff')
<section class="panel mt-4">
    <h2 class="h4">{{ __('Reserve equipment') }}</h2>
    <form action="{{ route('reserve') }}" method="post" class="inline-form" data-date-range>
        @csrf
        <input type="hidden" name="title_id" value="{{ $title->id }}">
        <label>{{ __('Start date') }}<input class="form-control" type="date" name="starts_on" required min="{{ now(config('library.timezone'))->toDateString() }}" value="{{ old('starts_on') }}"></label>
        <label>{{ __('End date') }}<input class="form-control" type="date" name="ends_on" required value="{{ old('ends_on') }}"></label>
        <button class="btn btn-primary">{{ __('Reserve') }}</button>
    </form>
</section>
@endif
@endsection
