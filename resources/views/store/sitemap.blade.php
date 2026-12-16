{!! '<' . '?xml version="1.0" encoding="UTF-8"?' . '>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url><loc>{{ route('home') }}</loc></url>
  <url><loc>{{ route('shop') }}</loc></url>
@foreach ($categories as $category)
  <url><loc>{{ route('shop', ['category' => $category->slug]) }}</loc></url>
@endforeach
@foreach ($products as $product)
  <url><loc>{{ route('product', $product) }}</loc>@if ($product->updated_at)<lastmod>{{ $product->updated_at->toAtomString() }}</lastmod>@endif</url>
@endforeach
</urlset>
