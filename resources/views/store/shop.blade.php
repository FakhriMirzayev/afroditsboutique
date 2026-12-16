@extends('store.layout', [
  'title' => $category ? $category->name : 'Mağaza',
  'description' => $category
    ? $category->name . ' — ' . $shop->name() . ' kataloqu.'
    : $shop->name() . ' kataloqu: buketlər və gül kompozisiyaları.',
])

@section('content')

  <section class="page-hd">
    <div class="wrap">
      <p class="eyebrow">Kataloq</p>
      <h1 class="display">{{ $category ? $category->name : 'Bütün buketlər' }}</h1>
    </div>
  </section>

  <div class="wrap page-body">
    <form class="toolbar" method="GET" action="{{ route('shop') }}" role="search">
      @if ($shop->categories()->isNotEmpty())
        <nav class="chips" aria-label="Kateqoriyalar">
          <a class="chip" href="{{ route('shop', array_filter(['q' => $search, 'sort' => $sort !== 'new' ? $sort : null])) }}" @if (! $category) aria-current="true" @endif>Hamısı</a>
          @foreach ($shop->categories() as $chip)
            <a class="chip" href="{{ route('shop', array_filter(['category' => $chip->slug, 'q' => $search, 'sort' => $sort !== 'new' ? $sort : null])) }}" @if ($category && $category->is($chip)) aria-current="true" @endif>{{ $chip->name }}</a>
          @endforeach
        </nav>
      @endif

      <div class="toolbar-right">
        @if ($category)
          <input type="hidden" name="category" value="{{ $category->slug }}">
        @endif
        <label class="search">
          @include('store.partials.icon', ['name' => 'search'])
          <span class="sr-only">Buket axtar</span>
          <input id="axtar" type="search" name="q" value="{{ $search }}" placeholder="Axtar" maxlength="100" autocomplete="off">
        </label>
        <label>
          <span class="sr-only">Sıralama</span>
          <select class="select" name="sort" data-autosubmit>
            @foreach ($sorts as $value => $label)
              <option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>
            @endforeach
          </select>
        </label>
        <noscript><button class="btn btn-outline btn-sm" type="submit">Göstər</button></noscript>
      </div>
    </form>

    @if ($products->total() > 0)
      <p class="result-count">
        {{ $products->total() }} məhsul
        @if ($search !== '')
          · «{{ $search }}» üzrə
        @endif
      </p>

      <div class="grid">
        @foreach ($products as $product)
          @include('store.partials.card', ['product' => $product])
        @endforeach
      </div>

      {{ $products->links('store.partials.pagination') }}
    @elseif ($search !== '' || $category)
      <div class="empty">
        <h2 class="title">Heç nə tapılmadı</h2>
        <p>
          @if ($search !== '')
            «{{ $search }}» üzrə məhsul yoxdur. Başqa sözlə axtarın və ya bütün buketlərə baxın.
          @else
            Bu kateqoriyada hazırda məhsul yoxdur.
          @endif
        </p>
        <a class="btn btn-outline" href="{{ route('shop') }}">Bütün buketlər</a>
      </div>
    @else
      <div class="empty">
        <h2 class="title">Kataloq hazırlanır</h2>
        <p>Buketlər tezliklə burada olacaq.</p>
      </div>
    @endif
  </div>

@endsection
