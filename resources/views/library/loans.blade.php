@extends('library.layout')
@section('title', __('My loans'))
@section('content')
<div class="page-heading"><h1>{{ __('My loans') }}</h1><p>{{ __('Check due dates, renew eligible loans, and view unpaid fines.') }}</p></div>
<div class="record-list">
@forelse($loans as $loan)
    <article class="panel record">
        <div>
            <p class="eyebrow">{{ __($loan->returned_at ? 'Returned' : 'On loan') }} · {{ $loan->barcode }}</p>
            <h2 class="h4">{{ $loan->title }}</h2>
            <p class="mb-1">{{ __('Due') }} {{ \Carbon\CarbonImmutable::parse($loan->due_at)->timezone(config('library.timezone'))->isoFormat('LL · HH:mm') }}</p>
            @if($loan->returned_at)<p class="mb-1">{{ __('Returned') }} {{ \Carbon\CarbonImmutable::parse($loan->returned_at)->timezone(config('library.timezone'))->isoFormat('LL') }}</p>@endif
            @if($loan->balance_fils)<p class="mb-1">{{ __('Unpaid fine') }} {{ number_format($loan->balance_fils / 1000, 3) }} {{ __('JOD') }}</p>@endif
        </div>
        @if(!$loan->returned_at)
            <div>
                <p>{{ __(':count renewals left', ['count' => $loan->max_renewals - $loan->renewals]) }}</p>
                @if($loan->renewals < $loan->max_renewals)<form action="{{ route('renew', $loan->id) }}" method="post">@csrf<button class="btn btn-outline-secondary">{{ __('Renew') }}</button></form>@endif
            </div>
        @endif
    </article>
@empty
    <p class="panel">{{ __('You have no loans yet.') }}</p>
@endforelse
</div>
<div class="mt-4">{{ $loans->links('pagination::bootstrap-5') }}</div>
@endsection
