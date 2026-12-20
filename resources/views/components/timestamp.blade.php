{{--
    <x-timestamp :at="$message->created_at" />
    A date and time followed by how long ago it was, e.g. "3 Dec 2026, 14:05 · 2 hours ago".
    The hover title gives the full time with seconds and time zone.
--}}
@props(['at', 'format' => 'j M Y, H:i'])

<time datetime="{{ $at->toIso8601String() }}" title="{{ $at->format('j M Y, H:i:s T') }}" {{ $attributes }}>{{ $at->format($format) }} · {{ $at->diffForHumans() }}</time>
