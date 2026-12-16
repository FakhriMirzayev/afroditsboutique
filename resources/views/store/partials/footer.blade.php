<footer class="site-footer">
  <div class="wrap">
    <div class="footer-grid {{ $shop->hasContact() ? 'has-contact' : '' }}">
      <div class="footer-brand">
        <a class="brand" href="{{ route('home') }}" aria-label="{{ $shop->name() }} — ana səhifə">
          @include('store.partials.logo', ['symbol' => 'logo', 'class' => 'footer-logo'])
        </a>
        <p>Buketlər və gül kompozisiyaları.</p>
      </div>

      <div>
        <h2 class="footer-hd">Mağaza</h2>
        <div class="footer-links">
          <a href="{{ route('shop') }}">Bütün buketlər</a>
          @foreach ($shop->categories()->take(6) as $footerCategory)
            <a href="{{ route('shop', ['category' => $footerCategory->slug]) }}">{{ $footerCategory->name }}</a>
          @endforeach
        </div>
      </div>

      <div>
        <h2 class="footer-hd">Sifariş</h2>
        <div class="footer-links">
          <a href="{{ route('home') }}#sifaris">Necə sifariş verilir</a>
          <a href="{{ route('home') }}#xususi-gunler">Xüsusi günlər</a>
          <a href="{{ route('cart') }}">Səbət</a>
        </div>
      </div>

      @if ($shop->hasContact())
        <div>
          <h2 class="footer-hd">Əlaqə</h2>
          <div class="footer-links">
            @if ($shop->phoneHref())
              <a href="{{ $shop->phoneHref() }}">{{ $shop->phone() }}</a>
            @endif
            @if ($shop->whatsappUrl())
              <a href="{{ $shop->whatsappUrl() }}" target="_blank" rel="noopener">WhatsApp</a>
            @endif
            @if ($shop->instagramUrl())
              <a href="{{ $shop->instagramUrl() }}" target="_blank" rel="noopener">{{ '@' . $shop->instagramHandle() }}</a>
            @endif
            @if ($shop->address())
              <span>{{ $shop->address() }}</span>
            @endif
            @if ($shop->workingHours())
              <span class="pre">{{ $shop->workingHours() }}</span>
            @endif
          </div>
        </div>
      @endif
    </div>

    <div class="footer-base">
      <span>© {{ \App\Support\BusinessClock::now()->year }} {{ $shop->name() }}</span>
    </div>
  </div>
</footer>
