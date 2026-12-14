@extends('library.layout')
@section('title', __('Audit'))
@section('content')
<div class="page-heading"><h1>{{ __('Audit activity') }}</h1></div>
<section class="panel">
    <div class="table-responsive"><table class="table">
        <thead><tr><th scope="col">{{ __('Time (UTC)') }}</th><th scope="col">{{ __('Actor') }}</th><th scope="col">{{ __('Action') }}</th><th scope="col">{{ __('Record') }}</th><th scope="col">{{ __('Details') }}</th></tr></thead>
        <tbody>
        @forelse($entries as $entry)
            <tr>
                <td>{{ $entry->created_at }}</td>
                <td>{{ $entry->actor ?? __('System') }}</td>
                <td><bdi>{{ $entry->action }}</bdi></td>
                <td>{{ __(ucfirst($entry->entity)) }} <bdi>#{{ $entry->entity_id }}</bdi></td>
                <td>
                    @php($details = json_decode($entry->details, true))
                    @if(is_array($details) && $details)
                        @include('library.audit-details', ['details' => $details])
                    @else
                        <span class="text-secondary">{{ __('No additional details') }}</span>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="5">{{ __('No audit events yet.') }}</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $entries->links('pagination::bootstrap-5') }}
</section>
@endsection
