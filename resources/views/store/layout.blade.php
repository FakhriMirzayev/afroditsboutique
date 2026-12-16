<!DOCTYPE html>
<html lang="az">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  @php
    // Pages may pass a title when extending this layout.
    $title = $title ?? null;
    $fullTitle = $title ? $title . ' — ' . $shop->name() : $shop->name() . ' — buketlər və gül kompozisiyaları';
    $description = $description ?? $shop->name() . ' — buketlər və gül kompozisiyaları. Buketi seçin, çatdırılma tarixini və kart mesajını yazın.';
    $ogImage = $ogImage ?? asset('images/brand/og-image.jpg');
  @endphp
  <title>{{ $fullTitle }}</title>
  <meta name="description" content="{{ $description }}">
  <meta name="theme-color" content="#F4F1EA">
  <meta name="color-scheme" content="light">
  <link rel="canonical" href="{{ url()->current() }}">

  <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
  <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
  <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
  <link rel="manifest" href="{{ asset('site.webmanifest') }}">

  <meta property="og:type" content="website">
  <meta property="og:locale" content="az_AZ">
  <meta property="og:site_name" content="{{ $shop->name() }}">
  <meta property="og:title" content="{{ $fullTitle }}">
  <meta property="og:description" content="{{ $description }}">
  <meta property="og:url" content="{{ url()->current() }}">
  <meta property="og:image" content="{{ $ogImage }}">
  <meta name="twitter:card" content="summary_large_image">

  @vite(['resources/css/store.css', 'resources/js/store.js'])
  @stack('head')
</head>
<body data-cart-url="{{ route('cart') }}">
  <a class="skip-link" href="#main">Məzmuna keç</a>

  @if ($shop->announcement())
    <div class="announce">{{ $shop->announcement() }}</div>
  @endif

  @include('store.partials.header')

  <main id="main">
    @yield('content')
  </main>

  @include('store.partials.footer')
  @include('store.partials.bottombar')

  <div class="toast" id="toast" role="status" aria-live="polite" aria-atomic="true"></div>

  @stack('scripts')
</body>
</html>
