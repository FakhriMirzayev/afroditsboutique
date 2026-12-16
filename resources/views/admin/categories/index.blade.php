@extends('admin.shell', ['active' => 'categories'])

@section('title', 'Kateqoriyalar')

@section('page')
  <div class="crm-page">
    <div class="crm-hd">
      <div>
        <h1 class="page-title">Kateqoriyalar</h1>
        <p class="page-sub">Saytda kateqoriya yalnız içində satışda olan məhsul olduqda görünür.</p>
      </div>
      @can('manage_products')
        <div class="crm-hd-actions">
          <a class="tb-btn tb-btn-p" href="{{ route('admin.categories.create') }}"><i class="ti ti-plus"></i>Yeni kateqoriya</a>
        </div>
      @endcan
    </div>

    <div class="crm-table-wrap">
      @if ($categories->isEmpty())
        <div class="crm-empty">Hələ kateqoriya yoxdur.</div>
      @else
        <table class="crm-table">
          <thead><tr><th>Şəkil</th><th>Ad</th><th class="hide-sm">Ünvan (slug)</th><th class="num">Məhsul</th><th></th></tr></thead>
          <tbody>
            @foreach ($categories as $category)
              <tr>
                <td>
                  @if ($category->image_url)
                    <img class="cat-thumb" src="{{ $category->image_url }}" alt="">
                  @else
                    <span class="cat-thumb cat-thumb-empty" aria-hidden="true"><i class="ti ti-photo"></i></span>
                  @endif
                </td>
                <td class="crm-name">{{ $category->name }}</td>
                <td class="hide-sm crm-mono">{{ $category->slug }}</td>
                <td class="num">{{ $category->products_count }}</td>
                <td class="num">
                  @can('manage_products')
                    <div class="crm-inline-actions">
                      <a class="crm-link-btn" href="{{ route('admin.categories.edit', $category) }}">Düzəlt</a>
                      <form method="POST" action="{{ route('admin.categories.destroy', $category) }}" onsubmit="return confirm('«{{ e($category->name) }}» silinsin?')">
                        @csrf
                        @method('DELETE')
                        <button class="crm-link-btn" type="submit">Sil</button>
                      </form>
                    </div>
                  @endcan
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      @endif
    </div>
  </div>
@endsection
