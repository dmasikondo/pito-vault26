{{--
    <x-integrity.run-result :run="$run" />
    The outcome of one logged integrity check, in words with an icon:
    verified, discrepancies found, or did not complete.
--}}
@props(['run'])

@switch($run['outcome'])
    @case('passed')
        <flux:badge size="sm" color="green" icon="check-badge" {{ $attributes }}>{{ __('Verified') }}</flux:badge>
        @break
    @case('failed')
        <flux:badge size="sm" color="red" icon="shield-exclamation" {{ $attributes }}>{{ trans_choice(':count discrepancy|:count discrepancies', $run['problems'], ['count' => number_format($run['problems'])]) }}</flux:badge>
        @break
    @default
        <flux:badge size="sm" color="amber" icon="exclamation-triangle" {{ $attributes }}>{{ __('Did not complete') }}</flux:badge>
@endswitch
