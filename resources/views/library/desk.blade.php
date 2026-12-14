@extends('library.layout')
@section('title', __('Library desk'))
@section('content')
<div class="page-heading"><h1>{{ __('Library desk') }}</h1><p>{{ __('Manage circulation, the catalog, and fine records.') }}</p></div>
<div class="desk-grid">
<section class="panel">
    <h2 class="h4">{{ __('Barcode check-out') }}</h2>
    <form action="{{ route('borrow') }}" method="post" class="stacked-form">
        @csrf
        <label>{{ __('Member') }}<select class="form-select" name="member_id" required><option value="">{{ __('Choose a member') }}</option>@foreach($members as $member)<option value="{{ $member->id }}">{{ $member->name }} · {{ __(ucfirst($member->role)) }}</option>@endforeach</select></label>
        <label>{{ __('Copy barcode') }}<input class="form-control" name="barcode" required maxlength="64" data-barcode></label>
        <button class="btn btn-primary">{{ __('Check out') }}</button>
    </form>
</section>
<section class="panel">
    <h2 class="h4">{{ __('Barcode return') }}</h2>
    <form action="{{ route('return.barcode') }}" method="post" class="stacked-form">
        @csrf
        <label>{{ __('Copy barcode') }}<input class="form-control" name="barcode" required maxlength="64" data-barcode></label>
        <button class="btn btn-primary">{{ __('Return copy') }}</button>
    </form>
</section>
</div>
<section class="panel mt-4">
    <h2 class="h4">{{ __('Catalog administration') }}</h2>
    <details class="mb-3">
        <summary>{{ __('Add a title') }}</summary>
        <form action="{{ route('admin.title.save') }}" method="post" class="mt-3">
            @csrf
            @include('library.title-fields')
            <button class="btn btn-primary mt-3">{{ __('Save title') }}</button>
        </form>
    </details>
    <details class="mb-3" @if(session('import')) open @endif>
        <summary>{{ __('Import catalog CSV') }}</summary>
        <form action="{{ route('admin.import') }}" method="post" enctype="multipart/form-data" class="inline-form mt-2">@csrf
            <label>{{ __('Catalog file') }}<input class="form-control" name="catalog" type="file" accept=".csv,text/csv" required></label>
            <button class="btn btn-primary">{{ __('Import') }}</button>
        </form>
        <p class="mt-2"><a href="{{ asset('sample-catalog.csv') }}" download>{{ __('Download sample CSV') }}</a></p>
        @if($import = session('import'))
            <p role="status">{{ __(':count copies imported.', ['count' => $import['imported']]) }}</p>
            <ul>@foreach($import['errors'] as $error)<li>{{ $error }}</li>@endforeach</ul>
        @endif
    </details>
    <details>
        <summary>{{ __('Edit existing titles and copies') }}</summary>
        <ul class="mt-2">@foreach($titles as $title)<li><a href="{{ route('admin.title.edit', $title->id) }}">{{ $title->title }}</a></li>@endforeach</ul>
    </details>
</section>
<section class="panel mt-4">
    <h2 class="h4">{{ __('Loan rules') }}</h2>
    @foreach($rules as $rule)
        <form method="post" action="{{ route('admin.rules') }}" class="rule-row">
            @csrf @method('PUT')
            <input type="hidden" name="role" value="{{ $rule->role }}"><input type="hidden" name="type" value="{{ $rule->type }}">
            <strong>{{ __(ucfirst($rule->role)) }} · {{ __(ucfirst($rule->type)) }}</strong>
            <label>{{ __('Loan days') }}<input class="form-control" type="number" name="days" min="1" max="365" value="{{ $rule->days }}" required></label>
            <label>{{ __('Renewals') }}<input class="form-control" type="number" name="renewals" min="0" max="3" value="{{ $rule->renewals }}" required></label>
            <label>{{ __('Max open') }}<input class="form-control" type="number" name="max_open" min="1" max="100" value="{{ $rule->max_open }}" required></label>
            <label>{{ __('Fine/day (fils)') }}<input class="form-control" type="number" name="fine_fils" min="0" max="100000" value="{{ $rule->fine_fils }}" required></label>
            <button class="btn btn-outline-secondary">{{ __('Save rule') }}</button>
        </form>
    @endforeach
</section>
<section class="panel mt-4">
    <h2 class="h4">{{ __('Unpaid fines') }}</h2>
    @forelse($fines as $fine)
        <details class="fine-row">
            <summary>{{ $fine->name }} · {{ __('Fine') }} {{ $fine->id }} · {{ number_format(($fine->assessed_fils - $fine->settled_fils) / 1000, 3) }} {{ __('JOD') }}</summary>
            <form class="inline-form mt-2" action="{{ route('admin.fine', [$fine->id, 'pay']) }}" method="post">
                @csrf
                <label>{{ __('Amount (fils)') }}<input class="form-control" name="amount_fils" type="number" min="1" max="{{ $fine->assessed_fils - $fine->settled_fils }}" required></label>
                <label>{{ __('Reason') }}<input class="form-control" name="reason" maxlength="255" required></label>
                <button class="btn btn-primary">{{ __('Record payment') }}</button>
                <button class="btn btn-outline-secondary" formaction="{{ route('admin.fine', [$fine->id, 'waive']) }}">{{ __('Waive amount') }}</button>
            </form>
        </details>
    @empty
        <p class="mb-0">{{ __('No unpaid fines.') }}</p>
    @endforelse
    {{ $fines->links('pagination::bootstrap-5') }}
</section>
@endsection
