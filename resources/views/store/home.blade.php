@extends('store.layout')

@section('content')

  {{-- ── Hero: one headline slide, then the photographed products ──── --}}
  <section class="hero" data-hero>
    <div class="wrap">
      <div class="hero-stage">

        <article class="hero-slide on" data-hero-slide>
          <div class="hero-copy">
            <p class="eyebrow">Gül butiki</p>
            <h1 class="display">Hissləri<br><em>çiçəklə</em> deyin.</h1>
            <p class="lead">Buketlər və gül kompozisiyaları — seçin, kart mesajını yazın, qalanını biz düşünək.</p>
            <div class="hero-actions">
              <a class="btn" href="{{ route('shop') }}">Buketlərə bax</a>
              <a class="link" href="#sifaris">Necə sifariş verilir @include('store.partials.icon', ['name' => 'arrow'])</a>
            </div>
          </div>
          <figure class="arch {{ $slides->isNotEmpty() ? 'has-photo' : '' }}">
            @if ($slides->isNotEmpty())
              <img class="cover" src="{{ $slides->first()->image_url }}" alt="" fetchpriority="high">
            @else
              @include('store.partials.logo', ['symbol' => 'mark', 'class' => 'arch-mark'])
            @endif
          </figure>
        </article>

        @foreach ($slides as $slide)
          <article class="hero-slide" data-hero-slide aria-hidden="true">
            <div class="hero-copy">
              @if ($slide->category)
                <p class="eyebrow">{{ $slide->category->name }}</p>
              @endif
              <h2 class="display">{{ $slide->name }}</h2>
              <p class="lead hero-price">{{ \App\Support\Money::format($slide->price) }}</p>
              <div class="hero-actions">
                <a class="btn" href="{{ route('product', $slide) }}">Buketə bax</a>
                @if ($slide->stock > 0)
                  <button class="link" type="button" data-add-to-cart data-id="{{ $slide->id }}" data-name="{{ $slide->name }}" data-max="{{ $slide->stock }}">
                    Səbətə əlavə et @include('store.partials.icon', ['name' => 'arrow'])
                  </button>
                @endif
              </div>
            </div>
            <figure class="arch has-photo">
              <img class="cover" src="{{ $slide->image_url }}" alt="{{ $slide->name }}" loading="lazy">
            </figure>
          </article>
        @endforeach

      </div>

      @if ($slides->isNotEmpty())
        <div class="hero-nav">
          <button class="hero-arrow" type="button" data-hero-step="-1" aria-label="Əvvəlki">
            @include('store.partials.icon', ['name' => 'arrow', 'class' => 'flip'])
          </button>
          <div class="hero-dots" role="tablist" aria-label="Slaydlar">
            @for ($i = 0; $i <= $slides->count(); $i++)
              <button class="hero-dot {{ $i === 0 ? 'on' : '' }}" type="button" data-hero-dot aria-label="Slayd {{ $i + 1 }}"></button>
            @endfor
          </div>
          <button class="hero-arrow" type="button" data-hero-step="1" aria-label="Növbəti">
            @include('store.partials.icon', ['name' => 'arrow'])
          </button>
        </div>
      @endif
    </div>
  </section>

  {{-- ── Three things the shop promises, from the saved settings ───── --}}
  @php
    $promises = [];

    if ($shop->deliveryNote() || $shop->deliveryFee() !== null) {
      $promises[] = [
        'icon' => 'truck',
        'title' => 'Çatdırılma',
        'text' => $shop->deliveryNote() ?: ($shop->freeDeliveryThreshold()
          ? \App\Support\Money::format($shop->freeDeliveryThreshold()) . '-dan yuxarı sifarişlərə pulsuz'
          : 'Çatdırılma haqqı: ' . \App\Support\Money::format($shop->deliveryFee())),
      ];
    }

    if ($shop->workingHours()) {
      $promises[] = ['icon' => 'clock', 'title' => 'İş saatları', 'text' => $shop->workingHoursLine()];
    }

    if ($shop->whatsappUrl() || $shop->phone()) {
      $promises[] = [
        'icon' => $shop->whatsappUrl() ? 'chat' : 'phone',
        'title' => $shop->whatsappUrl() ? 'WhatsApp' : 'Telefon',
        'text' => $shop->whatsappUrl() ? 'Sifariş və sualları WhatsApp-da yazın' : $shop->phone(),
        'href' => $shop->whatsappUrl() ?: $shop->phoneHref(),
      ];
    }
  @endphp

  @if (count($promises) > 0)
    <section class="promises">
      <div class="wrap">
        @foreach ($promises as $promise)
          @if (! empty($promise['href']))
            <a class="promise" href="{{ $promise['href'] }}">
              @include('store.partials.icon', ['name' => $promise['icon']])
              <span><b>{{ $promise['title'] }}</b>{{ $promise['text'] }}</span>
            </a>
          @else
            <div class="promise">
              @include('store.partials.icon', ['name' => $promise['icon']])
              <span><b>{{ $promise['title'] }}</b>{{ $promise['text'] }}</span>
            </div>
          @endif
        @endforeach
      </div>
    </section>
  @endif

  {{-- ── Welcome discount, only while the owner keeps it switched on ─ --}}
  @if ($offer['enabled'])
    <section class="section">
      <div class="wrap">
        <div class="offer">
          <div>
            <p class="eyebrow">Xüsusi təklif</p>
            <h2 class="title">İlk sifarişinizə <em>{{ $offer['percent'] }}% endirim</em></h2>
            <p>
              Endirim nömrənizə görə avtomatik tətbiq olunur — kod yazmağa ehtiyac yoxdur.
              @if ($offer['min_total'] > 0)
                {{ \App\Support\Money::format($offer['min_total']) }} və yuxarı sifarişlərə aiddir.
              @endif
            </p>
          </div>
          <a class="btn" href="{{ route('shop') }}">Buket seçin</a>
        </div>
      </div>
    </section>
  @endif

  {{-- ── Categories, with the photos set in the admin panel ────────── --}}
  @if ($shop->categories()->isNotEmpty())
    <section class="section" id="kateqoriyalar">
      <div class="wrap">
        <div class="section-hd">
          <div>
            <p class="eyebrow">Kateqoriyalar</p>
            <h2 class="title">Nə axtarırsınız?</h2>
          </div>
          <a class="link" href="{{ route('shop') }}">Hamısı @include('store.partials.icon', ['name' => 'arrow'])</a>
        </div>
        <div class="cat-grid">
          @foreach ($shop->categories() as $category)
            <a class="cat-card" href="{{ route('shop', ['category' => $category->slug]) }}">
              <span class="cat-media">
                @if ($category->image_url)
                  <img src="{{ $category->image_url }}" alt="" loading="lazy" decoding="async">
                @else
                  <span class="placeholder">@include('store.partials.logo', ['symbol' => 'mark'])</span>
                @endif
              </span>
              <span class="cat-body">
                <b>{{ $category->name }}</b>
                <span class="cat-count">{{ $category->products_on_sale }} məhsul</span>
              </span>
            </a>
          @endforeach
        </div>
      </div>
    </section>
  @endif

  {{-- ── Products ───────────────────────────────────────────────────── --}}
  @if ($products->isNotEmpty())
    <section class="section" id="buketler">
      <div class="wrap">
        <div class="section-hd">
          <div>
            <p class="eyebrow">{{ $showingFeatured ? 'Seçilmişlər' : 'Yeni' }}</p>
            <h2 class="title">{{ $showingFeatured ? 'Seçilmiş buketlər' : 'Yeni buketlər' }}</h2>
          </div>
          <a class="link" href="{{ route('shop') }}">Hamısına bax @include('store.partials.icon', ['name' => 'arrow'])</a>
        </div>
        <div class="grid">
          @foreach ($products as $product)
            @include('store.partials.card', ['product' => $product])
          @endforeach
        </div>
        <p class="section-more"><a class="btn btn-outline" href="{{ route('shop') }}">Bütün kolleksiyaya bax</a></p>
      </div>
    </section>
  @endif

  {{-- ── How ordering works ─────────────────────────────────────────── --}}
  <section class="section" id="sifaris">
    <div class="wrap">
      <div class="section-hd">
        <div>
          <p class="eyebrow">Sifariş</p>
          <h2 class="title">Üç sadə addım</h2>
        </div>
      </div>
      <ol class="steps">
        <li>
          <h3>Buketi seçin</h3>
          <p>Kataloqdan buket və ya kompozisiya seçib səbətə əlavə edin.</p>
        </li>
        <li>
          <h3>Detalları yazın</h3>
          <p>Çatdırılma ünvanını, tarixini və kart üçün mesajınızı qeyd edin.</p>
        </li>
        <li>
          <h3>Təsdiqi gözləyin</h3>
          <p>Sifarişi təsdiqləmək üçün qeyd etdiyiniz nömrə ilə sizinlə əlaqə saxlayacağıq.</p>
        </li>
      </ol>
    </div>
  </section>

  {{-- ── Special days (the CRM side of the shop) ────────────────────── --}}
  <section class="section band" id="xususi-gunler">
    <div class="wrap split">
      <div>
        <p class="eyebrow">Xüsusi günlər</p>
        <h2 class="title">Vacib tarixləri birlikdə yadda saxlayaq.</h2>
        <p>Sifariş verərkən buketin hansı münasibətlə göndərildiyini və həmin günün tarixini qeyd edə bilərsiniz. İstəsəniz, növbəti il bu tarix yaxınlaşanda sizə xatırladarıq — yalnız razılığınızla.</p>
        <p class="split-cta"><a class="link" href="{{ route('shop') }}">Buket seçin @include('store.partials.icon', ['name' => 'arrow'])</a></p>
      </div>
      @if ($eventTypes->isNotEmpty())
        <div class="dates">
          @foreach ($eventTypes as $eventType)
            <div>
              <b>{{ $eventType->name }}</b>
              <span>{{ $eventType->is_recurring_default ? 'Hər il' : 'Bir dəfə' }}</span>
            </div>
          @endforeach
        </div>
      @endif
    </div>
  </section>

  {{-- ── WhatsApp ───────────────────────────────────────────────────── --}}
  @if ($shop->whatsappUrl())
    <section class="section">
      <div class="wrap">
        <div class="wa-band">
          <div>
            <p class="eyebrow">WhatsApp</p>
            <h2 class="title">Sualınız var? Yazın.</h2>
            <p>Buket seçimi, çatdırılma vaxtı və ya fərdi sifariş — WhatsApp-da cavablandırırıq.</p>
          </div>
          <a class="btn" href="{{ $shop->whatsappUrl() }}" target="_blank" rel="noopener">
            @include('store.partials.icon', ['name' => 'chat'])
            WhatsApp-da yazın
          </a>
        </div>
      </div>
    </section>
  @endif

  {{-- ── Contact ────────────────────────────────────────────────────── --}}
  @if ($shop->hasContact())
    <section class="section" id="elaqe">
      <div class="wrap">
        <div class="section-hd">
          <div>
            <p class="eyebrow">Əlaqə</p>
            <h2 class="title">Bizimlə əlaqə</h2>
          </div>
        </div>
        <dl class="contact-list">
          @if ($shop->phone())
            <div class="contact-item">
              <dt>Telefon</dt>
              <dd>
                @if ($shop->phoneHref())
                  <a href="{{ $shop->phoneHref() }}">{{ $shop->phone() }}</a>
                @else
                  {{ $shop->phone() }}
                @endif
              </dd>
            </div>
          @endif
          @if ($shop->whatsappUrl())
            <div class="contact-item">
              <dt>WhatsApp</dt>
              <dd><a href="{{ $shop->whatsappUrl() }}" target="_blank" rel="noopener">{{ $shop->whatsapp() }}</a></dd>
            </div>
          @endif
          @if ($shop->instagramUrl())
            <div class="contact-item">
              <dt>Instagram</dt>
              <dd><a href="{{ $shop->instagramUrl() }}" target="_blank" rel="noopener">{{ '@' . $shop->instagramHandle() }}</a></dd>
            </div>
          @endif
          @if ($shop->address())
            <div class="contact-item">
              <dt>Ünvan</dt>
              <dd>{{ $shop->address() }}</dd>
            </div>
          @endif
          @if ($shop->workingHours())
            <div class="contact-item">
              <dt>İş saatları</dt>
              <dd class="pre">{{ $shop->workingHours() }}</dd>
            </div>
          @endif
        </dl>
      </div>
    </section>
  @endif

@endsection
