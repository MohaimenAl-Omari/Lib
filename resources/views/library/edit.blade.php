@extends('library.layout')
@section('title', __('Edit title'))
@section('content')
<a class="back-link" href="{{ route('desk') }}">{{ app()->isLocale('ar') ? '→' : '←' }} {{ __('Back to library desk') }}</a>
<div class="page-heading"><h1>{{ __('Edit title') }}</h1></div>
<form action="{{ route('admin.title.update', $title->id) }}" method="post" class="panel">
    @csrf @method('PUT')
    @include('library.title-fields')
    <button class="btn btn-primary mt-3">{{ __('Save title') }}</button>
</form>
<section class="panel mt-4">
    <h2 class="h4">{{ __('Copies') }}</h2>
    @foreach($copies as $copy)
        <form action="{{ route('admin.copy', $title->id) }}" method="post" class="inline-form py-2">
            @csrf
            <input type="hidden" name="copy_id" value="{{ $copy->id }}">
            <label>{{ __('Copy barcode') }}<input class="form-control" name="barcode" value="{{ $copy->barcode }}" required maxlength="64"></label>
            <label class="pb-2"><input class="form-check-input" type="checkbox" name="withdraw" value="1" @checked($copy->withdrawn_at)> {{ __('Withdrawn') }}</label>
            <button class="btn btn-outline-secondary">{{ __('Save copy') }}</button>
        </form>
    @endforeach
    <form action="{{ route('admin.copy', $title->id) }}" method="post" class="inline-form mt-3">
        @csrf
        <label>{{ __('New copy barcode') }}<input class="form-control" name="barcode" required maxlength="64" data-barcode></label>
        <button class="btn btn-primary">{{ __('Add copy') }}</button>
    </form>
</section>
@endsection
