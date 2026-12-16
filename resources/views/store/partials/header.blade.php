@php
  // The thin bar above the header only appears once the owner has saved
  // the details; nothing here is invented.
  $topbar = $shop->phone() || $shop->workingHours() || $shop->address();
@endphp

@if ($topbar)
  <div class="topbar">
    <div class="wrap">
      @if ($shop->phone())
        <a class="topbar-phone" href="{{ $shop->phoneHref() ?? '#elaqe' }}">
          @include('store.partials.icon', ['name' => 'phone'])
          <b>{{ $shop->phone() }}</b>
        </a>
      @endif

      <div class="topbar-rest">
        @if ($shop->workingHours())
          <span class="topbar-item">
            @include('store.partials.icon', ['name' => 'clock'])
            {{ $shop->workingHoursLine() }}
          </span>
        @endif
        @if ($shop->address())
          <span class="topbar-item topbar-address">
            @include('store.partials.icon', ['name' => 'pin'])
            {{ $shop->address() }}
          </span>
        @endif
        @if ($shop->whatsappUrl())
          <a class="topbar-item" href="{{ $shop->whatsappUrl() }}" target="_blank" rel="noopener">
            @include('store.partials.icon', ['name' => 'chat'])
            WhatsApp
          </a>
        @endif
        @if ($shop->instagramUrl())
          <a class="topbar-item" href="{{ $shop->instagramUrl() }}" target="_blank" rel="noopener">
            @include('store.partials.icon', ['name' => 'at'])
            {{ '@' . $shop->instagramHandle() }}
          </a>
        @endif
      </div>
    </div>
  </div>
@endif

<header class="site-header" id="site-header">
  <div class="wrap">
    <div class="header-left">
      {{-- The three-line button: opens the categories. --}}
      <button class="cat-btn" type="button" data-catalog-toggle aria-controls="catalog" aria-expanded="false">
        <span class="cat-lines" aria-hidden="true"><i></i><i></i><i></i></span>
        <span class="cat-btn-text">Kateqoriyalar</span>
      </button>

      <nav class="nav" aria-label="Əsas menyu">
        <a href="{{ route('shop') }}" @if (request()->routeIs('shop', 'product')) aria-current="page" @endif>Mağaza</a>
        <a href="{{ route('home') }}#xususi-gunler">Xüsusi günlər</a>
        @if ($shop->hasContact())
          <a href="{{ route('home') }}#elaqe">Əlaqə</a>
        @endif
      </nav>
    </div>

    <a class="brand" href="{{ route('home') }}" @if (request()->routeIs('home')) aria-current="page" @endif>
      @include('store.partials.logo', ['symbol' => 'wordmark', 'class' => 'brand-word', 'label' => $shop->name()])
    </a>

    <div class="header-actions">
      @if ($shop->phoneHref())
        <a class="icon-btn phone-btn" href="{{ $shop->phoneHref() }}" aria-label="Zəng et: {{ $shop->phone() }}">
          @include('store.partials.icon', ['name' => 'phone'])
        </a>
      @endif
      <a class="icon-btn search-btn" href="{{ route('shop') }}#axtar" aria-label="Axtar">
        @include('store.partials.icon', ['name' => 'search'])
      </a>
      <a class="icon-btn" href="{{ route('cart') }}" aria-label="Səbət" @if (request()->routeIs('cart')) aria-current="page" @endif>
        @include('store.partials.icon', ['name' => 'bag'])
        <span class="cart-count" data-cart-count hidden>0</span>
      </a>
    </div>
  </div>

  @include('store.partials.catalog')
</header>

<div class="catalog-backdrop" data-catalog-close hidden></div>
