@extends('library.layout')
@section('title', __('My holds'))
@section('content')
<div class="page-heading"><h1>{{ __('My holds') }}</h1><p>{{ __('See your queue position or the deadline for picking up your copy.') }}</p></div>
<div class="record-list">
@forelse($holds as $hold)
    <article class="panel record">
        <div>
            <p class="eyebrow">{{ __($hold->status === 'ready' ? 'Ready for pickup' : ucfirst($hold->status)) }}</p>
            <h2 class="h4">{{ $hold->title }}</h2>
            @if($hold->position)<p class="mb-1">{{ __('Queue position') }} <strong>{{ $hold->position }}</strong></p>@endif
            @if($hold->status === 'ready')<p class="mb-1">{{ __('Collect :barcode by :date', ['barcode' => $hold->barcode, 'date' => \Carbon\CarbonImmutable::parse($hold->expires_at)->timezone(config('library.timezone'))->isoFormat('LL · HH:mm')]) }}</p>@endif
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if($hold->status === 'ready')<form action="{{ route('hold.collect', $hold->id) }}" method="post">@csrf<button class="btn btn-primary">{{ __('Collect copy') }}</button></form>@endif
            @if(in_array($hold->status, ['waiting', 'ready'], true))<form action="{{ route('hold.cancel', $hold->id) }}" method="post">@csrf<button class="btn btn-outline-secondary">{{ __('Cancel hold') }}</button></form>@endif
        </div>
    </article>
@empty
    <p class="panel">{{ __('You have no holds yet.') }}</p>
@endforelse
</div>
<div class="mt-4">{{ $holds->links('pagination::bootstrap-5') }}</div>
@endsection
