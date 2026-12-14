@extends('errors.layout')

@section('code', '503')
@section('headline', 'Down for maintenance')
@section('message', 'PitoVault is briefly unavailable while we carry out maintenance. Please check back soon.')

@section('illustration')
    <g transform="rotate(-35 120 196)">
        <rect class="f-line st" x="64" y="186" width="112" height="20" rx="10" />
        <circle class="f-line st" cx="184" cy="196" r="26" />
        <rect class="f-softer" x="190" y="186" width="26" height="20" />
    </g>
    <path class="f-gold-strong st" d="M240 64l54 186H186Z" />
    <path class="f-surface" d="M222.4 124.6h35.2l6 20.6h-47.2ZM204.9 184.9h70.2l6 20.6h-82.2Z" />
    <rect class="f-strong st" x="166" y="246" width="148" height="20" rx="6" />
    <circle class="s-brand" cx="364" cy="206" r="34" stroke-width="14" stroke-dasharray="10 8" fill="none" />
    <circle class="f-brand" cx="364" cy="206" r="28" />
    <circle class="f-softer" cx="364" cy="206" r="10" />
    <circle class="s-gold" cx="400" cy="148" r="20" stroke-width="10" stroke-dasharray="7 6" fill="none" />
    <circle class="f-gold" cx="400" cy="148" r="16" />
    <circle class="f-softer" cx="400" cy="148" r="6" />
@endsection

@section('actions')
    <a href="" class="btn btn-primary">
        <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M15.31 4.69a7 7 0 1 0 1.65 7.28 1 1 0 1 0-1.89-.66A5 5 0 1 1 13.9 6.1L12 8h5V3l-1.69 1.69Z" clip-rule="evenodd"/></svg>
        Try again
    </a>
@endsection
