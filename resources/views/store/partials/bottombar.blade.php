{{-- Sticky bar on phones: the four things a visitor reaches for. --}}
<nav class="bottombar" aria-label="Qısayollar">
  <a href="{{ route('home') }}" @if (request()->routeIs('home')) aria-current="page" @endif>
    @include('store.partials.icon', ['name' => 'home'])
    <span>Əsas</span>
  </a>
  <a href="{{ route('shop') }}" @if (request()->routeIs('shop', 'product')) aria-current="page" @endif>
    @include('store.partials.icon', ['name' => 'grid'])
    <span>Kataloq</span>
  </a>
  <a href="{{ route('cart') }}" class="bottombar-cart" @if (request()->routeIs('cart')) aria-current="page" @endif>
    @include('store.partials.icon', ['name' => 'bag'])
    <span class="cart-count" data-cart-count hidden>0</span>
    <span>Səbət</span>
  </a>
  @if ($shop->whatsappUrl())
    <a href="{{ $shop->whatsappUrl() }}" target="_blank" rel="noopener">
      @include('store.partials.icon', ['name' => 'chat'])
      <span>WhatsApp</span>
    </a>
  @elseif ($shop->phoneHref())
    <a href="{{ $shop->phoneHref() }}">
      @include('store.partials.icon', ['name' => 'phone'])
      <span>Zəng</span>
    </a>
  @endif
</nav>
