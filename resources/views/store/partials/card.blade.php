@php($badge = $product->storeBadge())
<article class="card">
  <a class="card-media" href="{{ route('product', $product) }}" tabindex="-1" aria-hidden="true">
    @if ($product->image_url)
      <img src="{{ $product->image_url }}" alt="" loading="lazy" decoding="async">
    @else
      <span class="placeholder">@include('store.partials.logo', ['symbol' => 'mark'])</span>
    @endif
    @if ($badge)
      <span class="badge {{ $badge['sale'] ? 'sale' : '' }}">{{ $badge['text'] }}</span>
    @endif
  </a>
  <div class="card-body">
    @if ($product->category)
      <p class="card-cat">{{ $product->category->name }}</p>
    @endif
    <h3 class="card-name"><a href="{{ route('product', $product) }}">{{ $product->name }}</a></h3>
    <div class="card-foot">
      <p class="price">
        {{ \App\Support\Money::format($product->price) }}
        @if ($product->hasDiscount())
          <s>{{ \App\Support\Money::format($product->old_price) }}</s>
        @endif
      </p>
      @if ($product->stock > 0)
        <button class="add-btn" type="button"
          data-add-to-cart
          data-id="{{ $product->id }}"
          data-name="{{ $product->name }}"
          data-max="{{ $product->stock }}"
          aria-label="{{ $product->name }} — səbətə əlavə et">
          @include('store.partials.icon', ['name' => 'plus'])
        </button>
      @else
        <span class="sold-out">Bitib</span>
      @endif
    </div>
  </div>
</article>
