@extends('errors.layout')

@section('code', '429')
@section('headline', 'Too many requests')
@section('message', request()->routeIs('report.store')
    ? 'Too many reports have been sent from your connection. Your report has not been sent. Go back in your browser to keep what you wrote, and try again within the hour.'
    : "You've made too many requests in a short time. Please wait a while, then try again.")

@section('illustration')
    <path class="f-surface st" d="M92 236a148 148 0 0 1 296 0Z" />
    <path class="s-brand" d="M120 236a120 120 0 0 1 60-103.9" stroke-width="28" fill="none" />
    <path class="s-gold" d="M180 132.1a120 120 0 0 1 120 0" stroke-width="28" fill="none" />
    <path d="M300 132.1A120 120 0 0 1 360 236" stroke="var(--danger)" stroke-width="28" fill="none" />
    <path class="s-line" d="M240 150v14M166 180l10 10M314 180l-10 10" stroke-width="5" stroke-linecap="round" />
    <path class="s-ink" d="M240 236l92-50" stroke-width="9" stroke-linecap="round" />
    <circle class="f-ink" cx="240" cy="236" r="15" />
    <circle class="f-surface" cx="240" cy="236" r="5" />
    <path class="s-strong" d="M402 120h34M410 146h44M402 172h28" stroke-width="6" stroke-linecap="round" opacity=".7" />
    <rect class="f-strong st" x="84" y="232" width="312" height="16" rx="8" />
@endsection
