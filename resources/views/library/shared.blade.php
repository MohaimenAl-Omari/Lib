@extends('library.layout')
@section('title', __('Shared reading list'))
@section('content')
<div class="page-heading"><h1>{{ __('Shared reading list') }}</h1></div>
<div class="record-list">
    @forelse($titles as $title)
        <article class="panel"><h2 class="h4">{{ $title->title }}</h2><p class="mb-0">{{ $title->author }} · {{ __(ucfirst($title->type)) }}</p></article>
    @empty
        <p class="panel">{{ __('This reading list is empty.') }}</p>
    @endforelse
</div>
@endsection
