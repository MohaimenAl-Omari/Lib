<dl class="audit-details mb-0">
    @foreach($details as $key => $value)
        @php($label = match ($key) {
            'amount_fils' => 'Amount',
            'reason' => 'Reason',
            'before' => 'Before',
            'after' => 'After',
            'max_open' => 'Max open',
            'fine_fils' => 'Fine/day (fils)',
            'days' => 'Loan days',
            default => \Illuminate\Support\Str::headline((string) $key),
        })
        <div>
            <dt>{{ __($label) }}</dt>
            <dd class="mb-0">
                @if(is_array($value) && $value)
                    @include('library.audit-details', ['details' => $value])
                @elseif($key === 'amount_fils' && is_numeric($value))
                    <bdi>{{ number_format((int) $value / 1000, 3) }} {{ __('JOD') }}</bdi>
                @elseif(is_bool($value))
                    {{ $key === 'active' ? ($value ? __('Active') : __('Disabled')) : ($value ? __('Yes') : __('No')) }}
                @elseif(in_array($key, ['role', 'type'], true) && is_string($value))
                    {{ __(ucfirst($value)) }}
                @elseif(is_scalar($value))
                    <bdi>{{ $value }}</bdi>
                @else
                    {{ __('No additional details') }}
                @endif
            </dd>
        </div>
    @endforeach
</dl>
