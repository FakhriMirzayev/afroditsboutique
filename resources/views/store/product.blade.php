@extends('store.layout', [
  'title' => $product->name,
  'description' => \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', (string) $product->description)) ?: $product->name . ' — ' . $shop->name() . '.', 160),
  'ogImage' => $product->image_url,
])

@push('head')
  @php
    $structuredData = array_filter([
      '@context' => 'https://schema.org',
      '@type' => 'Product',
      'name' => $product->name,
      'description' => trim((string) $product->description) ?: null,
      'image' => $product->image_url ? [$product->image_url] : null,
      'category' => $product->category?->name,
      'url' => route('product', $product),
      'offers' => [
        '@type' => 'Offer',
        'price' => number_format((float) $product->price, 2, '.', ''),
        'priceCurrency' => 'AZN',
        'availability' => $product->stock > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
        'url' => route('product', $product),
      ],
    ], fn ($value) => $value !== null);
  @endphp
  <script type="application/ld+json">{!! json_encode($structuredData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endpush

@section('content')

  <div class="wrap">
    <article class="product">
      <div class="product-media">
        @if ($product->image_url)
          <img src="{{ $product->image_url }}" alt="{{ $product->name }}" fetchpriority="high">
        @else
          <span class="placeholder">@include('store.partials.logo', ['symbol' => 'mark'])</span>
        @endif
      </div>

      <div class="product-info" data-product>
        <nav class="crumbs" aria-label="Yol">
          <a href="{{ route('shop') }}">Mağaza</a>
          @if ($product->category)
            <span aria-hidden="true">/</span>
            <a href="{{ route('shop', ['category' => $product->category->slug]) }}">{{ $product->category->name }}</a>
          @endif
        </nav>

        @if ($product->storeBadge())
          <p class="eyebrow">{{ $product->storeBadge()['text'] }}</p>
        @endif
        <h1 class="display">{{ $product->name }}</h1>

        <p class="product-price">
          {{ \App\Support\Money::format($product->price) }}
          @if ($product->hasDiscount())
            <s>{{ \App\Support\Money::format($product->old_price) }}</s>
          @endif
        </p>

        @if (trim((string) $product->description) !== '')
          <div class="product-desc">{{ trim($product->description) }}</div>
        @endif

        @if ($product->stock > 0)
          <div class="buy">
            <div class="qty" data-qty data-max="{{ $product->stock }}">
              <button type="button" data-step="-1" aria-label="Azalt">@include('store.partials.icon', ['name' => 'minus'])</button>
              <output data-qty-value aria-live="polite">1</output>
              <button type="button" data-step="1" aria-label="Artır">@include('store.partials.icon', ['name' => 'plus'])</button>
            </div>
            <button class="btn" type="button"
              data-add-to-cart
              data-id="{{ $product->id }}"
              data-name="{{ $product->name }}"
              data-max="{{ $product->stock }}">
              Səbətə əlavə et
            </button>
          </div>
        @else
          <p class="sold-out-note">Bu buket hazırda satışda yoxdur.</p>
        @endif

        @if ($shop->deliveryNote())
          <div class="note">
            <strong>Çatdırılma</strong>
            {{ $shop->deliveryNote() }}
          </div>
        @endif
      </div>
    </article>

    @if ($related->isNotEmpty())
      <section class="section related">
        <div class="section-hd">
          <div>
            <p class="eyebrow">{{ $product->category?->name ?? 'Kataloq' }}</p>
            <h2 class="title">Bunlar da xoşunuza gələ bilər</h2>
          </div>
          @if ($product->category)
            <a class="link" href="{{ route('shop', ['category' => $product->category->slug]) }}">Hamısına bax @include('store.partials.icon', ['name' => 'arrow'])</a>
          @endif
        </div>
        <div class="grid">
          @foreach ($related as $item)
            @include('store.partials.card', ['product' => $item])
          @endforeach
        </div>
      </section>
    @endif
  </div>

@endsection
