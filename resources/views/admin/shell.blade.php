{{--
  Frame for every admin page except the dashboard: sidebar, top bar with
  customer search, flash messages. Pages use
  @extends('admin.shell', ['active' => 'customers']) and @section('page').
--}}
@extends('admin.layout')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/crm.css') }}?v={{ filemtime(public_path('css/crm.css')) }}">
@endpush

@section('content')
  <div id="mob-nav-bg" onclick="closeMobNav()"></div>

  <div id="app">
    @include('admin.partials.sidebar', ['active' => $active ?? null])

    <div id="main">
      <div id="topbar">
        <button id="mob-menu-btn" type="button" onclick="toggleMobNav()" aria-label="Menyu"><i class="ti ti-menu-2"></i></button>
        <div id="topbar-title">@yield('title')</div>
        @can('view_customers')
          <form class="tb-search" role="search" method="GET" action="{{ route('admin.customers.index') }}">
            <i class="ti ti-search"></i>
            <input type="search" name="q" placeholder="Müştəri: ad və ya telefon" autocomplete="off" aria-label="Müştəri axtar">
          </form>
        @endcan
      </div>

      <div id="content">
        @include('admin.partials.flash')
        @yield('page')
      </div>
    </div>
  </div>
@endsection

@push('scripts')
  <script src="{{ asset('js/admin/ui.js') }}?v={{ filemtime(public_path('js/admin/ui.js')) }}"></script>
@endpush
