{{--
  The panel behind the three-line button: every category with its photo,
  plus the rest of the menu for small screens. Categories with no photo
  show the brand mark instead, so the row never breaks.
--}}
<div class="catalog" id="catalog" hidden>
  <div class="wrap">
    <div class="catalog-hd">
      <p class="eyebrow">Kateqoriyalar</p>
      <button class="icon-btn catalog-x" type="button" data-catalog-close aria-label="Bağla">
        @include('store.partials.icon', ['name' => 'close'])
      </button>
    </div>

    @if ($shop->categories()->isNotEmpty())
      <div class="catalog-grid">
        @foreach ($shop->categories() as $navCategory)
          <a class="catalog-card" href="{{ route('shop', ['category' => $navCategory->slug]) }}">
            <span class="catalog-thumb">
              @if ($navCategory->image_url)
                <img src="{{ $navCategory->image_url }}" alt="" loading="lazy">
              @else
                @include('store.partials.logo', ['symbol' => 'mark', 'class' => 'catalog-mark'])
              @endif
            </span>
            <span class="catalog-name">{{ $navCategory->name }}</span>
          </a>
        @endforeach
      </div>
    @else
      <p class="catalog-empty">Kateqoriyalar tezliklə burada olacaq.</p>
    @endif

    <div class="catalog-links">
      <a href="{{ route('shop') }}">Bütün məhsullar</a>
      <a href="{{ route('home') }}#xususi-gunler">Xüsusi günlər</a>
      @if ($shop->hasContact())
        <a href="{{ route('home') }}#elaqe">Əlaqə</a>
      @endif
      <a href="{{ route('cart') }}">Səbət</a>
      @if ($shop->phoneHref())
        <a href="{{ $shop->phoneHref() }}">{{ $shop->phone() }}</a>
      @endif
    </div>
  </div>
</div>
