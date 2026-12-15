{{--
    Shown by the service worker (public/sw.js) when a page can't be reached
    because the device is offline. It is cached on the device, so it must
    stay generic: no report, token or staff data.
--}}
@extends('errors.layout')

@section('eyebrow', 'No connection')
@section('headline', "You're offline")
@section('message', "PitoVault can't reach the internet right now. Check your connection, then try again. Nothing you were typing has been sent.")

@section('illustration')
    <path class="s-brand" d="M48 266c34-26 60 8 92-14M392 250c18-14 30-4 44-16" stroke-width="4" stroke-dasharray="2 12" stroke-linecap="round" fill="none" />
    <path class="s-strong" d="M150 150a128 128 0 0 1 180 0" stroke-width="16" stroke-linecap="round" fill="none" />
    <path class="s-brand" d="M182 184a82 82 0 0 1 116 0" stroke-width="16" stroke-linecap="round" fill="none" />
    <path class="s-gold" d="M212 216a38 38 0 0 1 56 0" stroke-width="16" stroke-linecap="round" fill="none" />
    <circle class="f-strong st" cx="240" cy="248" r="14" />
    <rect class="f-danger" x="121" y="169" width="238" height="14" rx="7" transform="rotate(45 240 176)" />
@endsection

@section('actions')
    <a href="" class="btn btn-primary">
        <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M15.31 4.69a7 7 0 1 0 1.65 7.28 1 1 0 1 0-1.89-.66A5 5 0 1 1 13.9 6.1L12 8h5V3l-1.69 1.69Z" clip-rule="evenodd"/></svg>
        Try again
    </a>
    <a href="{{ route('home') }}" class="btn btn-secondary">Return to home</a>
@endsection
