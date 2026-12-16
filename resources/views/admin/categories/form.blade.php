@extends('admin.shell', ['active' => 'categories'])

@section('title', $category->exists ? 'Kateqoriyanı düzəlt' : 'Yeni kateqoriya')

@section('page')
  <div class="crm-page">
    <a class="crm-back" href="{{ route('admin.categories.index') }}"><i class="ti ti-arrow-left"></i>Kateqoriyalar</a>

    <div class="crm-hd">
      <div>
        <h1 class="page-title">{{ $category->exists ? 'Kateqoriyanı düzəlt' : 'Yeni kateqoriya' }}</h1>
      </div>
    </div>

    <form class="crm-form" method="POST" enctype="multipart/form-data" action="{{ $category->exists ? route('admin.categories.update', $category) : route('admin.categories.store') }}">
      @csrf
      @if ($category->exists)
        @method('PUT')
      @endif
      <section class="crm-panel">
        <div class="crm-panel-body">
          <div class="crm-field wide">
            <label for="cat-name">Kateqoriya adı</label>
            <input class="settings-input" id="cat-name" name="name" value="{{ old('name', $category->name) }}" maxlength="100" required autofocus>
            <span class="hint">Saytda belə görünəcək, məsələn: «Buketlər», «Qutuda güllər».</span>
            @error('name') <span class="err">{{ $message }}</span> @enderror
          </div>

          <div class="crm-field wide">
            <label for="cat-image">Kateqoriya şəkli <span class="form-optional">— istəyə görə</span></label>
            @if ($category->image_url)
              <img class="cat-image-preview" src="{{ $category->image_url }}" alt="{{ $category->name }}">
            @endif
            <input class="settings-input" id="cat-image" type="file" name="image" accept="image/jpeg,image/png,image/webp">
            <span class="hint">Saytda kateqoriya kartında görünür. JPG, PNG və ya WEBP, 10 MB-a qədər; sistem özü WEBP-ə çevirir. Ən yaxşısı kvadrata yaxın şəkildir.</span>
            @error('image') <span class="err">{{ $message }}</span> @enderror
            @if ($category->image_url)
              <label class="crm-check">
                <input type="checkbox" name="remove_image" value="1">
                Şəkli sil (kateqoriya şəkilsiz görünəcək)
              </label>
            @endif
          </div>
        </div>
        <div class="crm-form-actions">
          <a class="tb-btn" href="{{ route('admin.categories.index') }}">Ləğv et</a>
          <button class="tb-btn tb-btn-p" type="submit"><i class="ti ti-check"></i>Yadda saxla</button>
        </div>
      </section>
    </form>
  </div>
@endsection
