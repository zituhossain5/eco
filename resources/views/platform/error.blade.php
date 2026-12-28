@extends('platform.layouts.guest')
@php
    [$heading, $text] = match ($status) {
        403 => ['You do not have access to this page', 'Ask a system admin if you need it.'],
        404 => ['Page not found', 'The link may be old, or it was already used.'],
        419 => ['This page was open too long', 'Go back, refresh the page and try again.'],
        429 => ['Too many tries', 'Please wait a minute and try again.'],
        default => ['Something went wrong', 'Please try again in a moment.'],
    };
@endphp
@section('title', $heading)

@section('content')
<h1 class="h4 mt-0">{{ $heading }}</h1>
<p>{{ $text }}</p>
<a href="{{ url('/system') }}" class="btn btn-primary">Go to the start page</a>
@endsection
