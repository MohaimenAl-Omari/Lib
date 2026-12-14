@extends('library.layout')
@section('title', __('Demand report'))
@section('content')
<div class="page-heading"><h1>{{ __('Library demand') }}</h1><p>{{ __('Weekly borrowing, hold activity, and overdue rates by title.') }}</p></div>
<section class="panel">
    <form method="get" class="inline-form mb-4">
        <label>{{ __('Week of') }}<input class="form-control" name="week" type="date" value="{{ $week->toDateString() }}" required></label>
        <button class="btn btn-primary">{{ __('Show week') }}</button>
    </form>
    <div class="table-responsive">
        <table class="table"><caption>{{ __('Week beginning :date', ['date' => $week->isoFormat('LL')]) }}</caption>
            <thead><tr><th scope="col">{{ __('Title') }}</th><th scope="col">{{ __('Loans') }}</th><th scope="col">{{ __('Holds') }}</th><th scope="col">{{ __('Waiting') }}</th><th scope="col">{{ __('Overdue rate') }}</th></tr></thead>
            <tbody>@forelse($rows as $row)<tr><th scope="row">{{ $row->title }}</th><td>{{ $row->loans }}</td><td>{{ $row->holds }}</td><td>{{ $row->queue }}</td><td>{{ $row->overdue_rate }}%</td></tr>@empty<tr><td colspan="5">{{ __('No titles to report.') }}</td></tr>@endforelse</tbody>
        </table>
    </div>
    {{ $rows->links('pagination::bootstrap-5') }}
</section>
@endsection
