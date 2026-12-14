@extends('library.layout')
@section('title', __('Catalog'))
@section('content')
<section class="hero catalog-hero">
    <h1>{{ __('Browse the catalog') }}</h1>
    <p>{{ __('Search the collection and check which copies are ready to borrow.') }}</p>
    <form action="{{ route('catalog') }}" method="get">
        <label for="catalog-search" class="visually-hidden">{{ __('Search the catalog') }}</label>
        <div class="search-bar">
            <input class="form-control" id="catalog-search" name="q" value="{{ request('q') }}" placeholder="{{ __('Title, author, ISBN or barcode') }}" maxlength="120" type="search">
            <button class="btn btn-primary">{{ __('Search') }}</button>
        </div>
        <details class="filters" @if(request()->filled('author') || request()->filled('subject') || request()->filled('isbn') || request()->filled('type') || request()->boolean('available')) open @endif>
            <summary>{{ __('Filters') }}</summary>
            <div class="row g-2 mt-1">
                <label class="col-sm-4 col-lg">{{ __('Author') }}<input class="form-control" name="author" maxlength="120" value="{{ request('author') }}"></label>
                <label class="col-sm-4 col-lg">{{ __('Subject') }}<input class="form-control" name="subject" maxlength="120" value="{{ request('subject') }}"></label>
                <label class="col-sm-4 col-lg">{{ __('ISBN') }}<input class="form-control" name="isbn" maxlength="20" value="{{ request('isbn') }}"></label>
                <label class="col-sm-6 col-lg">{{ __('Item type') }}<select class="form-select" name="type"><option value="">{{ __('All types') }}</option><option @selected(request('type') === 'book') value="book">{{ __('Books') }}</option><option @selected(request('type') === 'equipment') value="equipment">{{ __('Equipment') }}</option></select></label>
                <label class="col-sm-6 col-lg align-self-end pb-2"><input class="form-check-input" type="checkbox" name="available" value="1" @checked(request()->boolean('available'))> {{ __('Available only') }}</label>
            </div>
        </details>
    </form>
</section>
<nav class="catalog-shortcuts" aria-label="{{ __('Browse by type') }}">
        @php($categories = ['' => [__('All items'), $collection->sum()], 'book' => [__('Books'), $collection->get('book', 0)], 'equipment' => [__('Equipment'), $collection->get('equipment', 0)]])
        @foreach($categories as $type => [$label, $count])
            <a class="btn btn-sm {{ (request('type') ?? '') === $type ? 'btn-primary' : 'btn-outline-secondary' }}"
                @if((request('type') ?? '') === $type) aria-current="true" @endif
                href="{{ route('catalog', array_filter(['type' => $type] + request()->only(['q', 'author', 'subject', 'isbn', 'available']))) }}">{{ $label }} <span class="category-count">{{ $count }}</span></a>
        @endforeach
        @if(request()->hasAny(['q', 'author', 'subject', 'isbn', 'type', 'available']))
            <a class="reset-filters" href="{{ route('catalog') }}">{{ __('Clear search') }}</a>
        @endif
    </nav>
<div class="section-heading"><h2>{{ __('Collection') }}</h2><span>{{ __($titles->total() === 1 ? ':count result' : ':count results', ['count' => $titles->total()]) }}</span></div>
<div class="title-grid">
@forelse($titles as $title)
    <article class="title-card">
        <div class="title-art tone-{{ $title->id % 4 }}" aria-hidden="true"><span>{{ $title->type === 'book' ? '¶' : '◈' }}</span><small>{{ $title->subject }}</small></div>
        <div class="card-content">
            <div><span class="type-label">{{ __(ucfirst($title->type)) }}</span><h3><a href="{{ route('title', $title->id) }}">{{ $title->title }}</a></h3><p>{{ $title->author }}</p></div>
            <span class="availability {{ $title->available_count ? 'available' : 'unavailable' }}">{{ __(':available of :total available', ['available' => $title->available_count, 'total' => $title->copy_count]) }}</span>
            <a class="title-action" href="{{ route('title', $title->id) }}" aria-label="{{ __('View copies for :title', ['title' => $title->title]) }}">{{ __('View copies') }} <span aria-hidden="true">{{ app()->isLocale('ar') ? '←' : '→' }}</span></a>
        </div>
    </article>
@empty
    <p class="panel">{{ __('No matching titles. Try another search or') }} <a href="{{ route('catalog') }}">{{ __('clear filters') }}</a>.</p>
@endforelse
</div>
<div class="mt-4">{{ $titles->links('pagination::bootstrap-5') }}</div>
@endsection
