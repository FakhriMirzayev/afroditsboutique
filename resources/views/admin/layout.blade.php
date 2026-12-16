<!DOCTYPE html>
<html lang="az">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#F4F1EA">
    <meta name="robots" content="noindex, nofollow">

    {{-- @yield output is already escaped by @section('title', ...) --}}
    <title>@hasSection('title')@yield('title') — @endif{{ "Admin — Afrodit's Bouquet" }}</title>

    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

    @vite('resources/css/admin-vendor.css')

    <link rel="stylesheet" href="{{ asset('css/admin.css') }}?v={{ filemtime(public_path('css/admin.css')) }}">

    @stack('styles')
</head>

<body class="@yield('body_class')">

    @yield('content')

    @stack('scripts')

</body>

</html>
