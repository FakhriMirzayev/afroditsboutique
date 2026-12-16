@extends('admin.layout')

@section('title', 'Bu gün')

@push('styles')
  <link rel="stylesheet" href="{{ asset('css/crm.css') }}?v={{ filemtime(public_path('css/crm.css')) }}">
@endpush

@section('content')
  @php
    $admin = auth('admin')->user();
  @endphp

  <div id="toast" role="status" aria-live="polite"><i class="ti ti-check"></i><span id="toast-msg"></span></div>

  <div id="mob-nav-bg" onclick="closeMobNav()"></div>

  <div id="app">

    @include('admin.partials.sidebar', ['active' => 'dashboard'])

    <div id="main">

      <div id="topbar">
        <button id="mob-menu-btn" type="button" onclick="toggleMobNav()" aria-label="Menyu"><i class="ti ti-menu-2"></i></button>
        <div id="topbar-title">Bu gün</div>
        @can('view_customers')
          <form class="tb-search" role="search" method="GET" action="{{ route('admin.customers.index') }}">
            <i class="ti ti-search"></i>
            <input type="search" id="global-search" name="q" placeholder="Müştəri: ad və ya telefon" autocomplete="off" aria-label="Müştəri axtar">
          </form>
        @endcan
      </div>

      <div id="content">

        @include('admin.partials.flash')

        {{-- ── Today ─────────────────────────────────────────────────── --}}
        <div id="view-dashboard" class="view active">

          <div id="dash-date"></div>

          @can('view_orders')
            <div id="dash-summary"></div>
            <div class="dash-cols" id="dash-cols"></div>
          @endcan

          <div class="dashboard-grid">

            @can('view_customers')
              <div class="card">
                <div class="card-hd">
                  <h3>Yaxın 7 gündə xüsusi günlər</h3>
                  <a class="card-link" href="{{ route('admin.events.index') }}">Hamısı</a>
                </div>
                @forelse ($upcomingEvents as $event)
                  <a class="dash-item" href="{{ route('admin.customers.show', $event->customer) }}#events">
                    <div>
                      <strong>{{ $event->eventType?->name ?? 'Xüsusi gün' }}@if ($event->recipient_name) — {{ $event->recipient_name }}@endif</strong>
                      <br>
                      <small>{{ $event->customer?->full_name }} · {{ \App\Support\Crm\Calendar::dayMonth($event->event_day, $event->event_month) }}</small>
                    </div>
                    <span>{{ \App\Support\Crm\Calendar::daysLeft($event->days_remaining) }}</span>
                  </a>
                @empty
                  <p class="dash-empty">Bu həftə xüsusi gün yoxdur.</p>
                @endforelse
              </div>
            @endcan

            @if ($messaging)
              <div class="card" id="whatsapp-card">
                <div class="card-hd">
                  <h3>WhatsApp</h3>
                  @if ($messaging['canSettings'])
                    <a class="card-link" href="{{ route('admin.whatsapp.edit') }}">İnteqrasiya</a>
                  @elseif ($messaging['canCampaigns'])
                    <a class="card-link" href="{{ route('admin.campaigns.index') }}">Kampaniyalar</a>
                  @endif
                </div>
                @if ($messaging['settings'])
                  <div class="dash-item">
                    <div>
                      <strong>{{ $messaging['settings']->stateLabel() }}</strong>
                      <br>
                      <small>
                        @if ($messaging['settings']->isReady())
                          Mesajlar cron ilə növbə üzrə göndərilir.
                        @else
                          Kampaniyalar planlanır, amma mesaj göndərilmir.
                        @endif
                      </small>
                    </div>
                    <span class="crm-chip {{ $messaging['settings']->stateTone() }}">{{ $messaging['settings']->isReady() ? 'Aktiv' : 'Göndəriş yoxdur' }}</span>
                  </div>
                @endif
                @if ($messaging['settings'] && $messaging['canCampaigns'])
                  @foreach ($messaging['sendingRuns'] as $run)
                    <a class="dash-item" href="{{ route('admin.campaigns.runs.show', [$run->campaign_id, $run]) }}">
                      <div>
                        <strong>{{ $run->status->label() }}: {{ $run->campaign?->name }}</strong>
                        <br>
                        <small>{{ $run->acceptedCount() }} göndərildi · {{ $run->pendingCount() }} növbədə</small>
                      </div>
                    </a>
                  @endforeach
                  @if ($messaging['nextRun'])
                    <a class="dash-item" href="{{ route('admin.campaigns.show', $messaging['nextRun']->campaign_id) }}">
                      <div>
                        <strong>Növbəti göndəriş: {{ $messaging['nextRun']->campaign?->name }}</strong>
                        <br>
                        <small>{{ \App\Support\Crm\Calendar::dateTime($messaging['nextRun']->scheduled_at) }} · bayram {{ \App\Support\Crm\Calendar::date($messaging['nextRun']->holidayDay()) }}</small>
                      </div>
                    </a>
                  @elseif ($messaging['sendingRuns']->isEmpty())
                    <p class="dash-empty">Planlaşdırılmış kampaniya göndərişi yoxdur.</p>
                  @endif
                @endif
                @foreach ($messaging['warnings'] as $warning)
                  @if ($warning['url'])
                    <a class="dash-item dash-warn" href="{{ $warning['url'] }}"><div><i class="ti ti-alert-triangle"></i> {{ $warning['text'] }}</div></a>
                  @else
                    <div class="dash-item dash-warn"><div><i class="ti ti-alert-triangle"></i> {{ $warning['text'] }}</div></div>
                  @endif
                @endforeach
              </div>
            @endif

            <div class="card">
              <div class="card-hd"><h3>Son əlavə olunan məhsullar</h3></div>
              @forelse ($latestProducts as $product)
                <div class="dash-item">
                  <div>
                    <strong>{{ $product->name }}</strong>
                    <br>
                    <small>{{ \App\Support\Money::format($product->price) }}@unless ($product->is_active) · satışda deyil @endunless</small>
                  </div>
                </div>
              @empty
                <p class="dash-empty">Hələ məhsul yoxdur.</p>
              @endforelse
            </div>

            <div class="card">
              <div class="card-hd"><h3>Stoku az qalanlar</h3></div>
              @forelse ($lowStockProducts as $product)
                <div class="dash-item">
                  <div><strong>{{ $product->name }}</strong></div>
                  <span>{{ $product->stock }} ədəd</span>
                </div>
              @empty
                <p class="dash-empty">Satışdakı məhsulların hamısı stokdadır.</p>
              @endforelse
            </div>

          </div>

        </div>

        {{-- ── Orders ───────────────────────────────────────────────── --}}
        @can('view_orders')
          <div id="view-orders" class="view">

            <div class="page-hd page-hd-row">
              <div>
                <h1 class="page-title">Sifarişlər</h1>
                <p class="page-sub">Açıq sifarişlər və son 60 gün · cəmi {{ $totalOrders }} sifariş</p>
              </div>
              <a class="tb-btn" href="{{ route('admin.orders.index') }}"><i class="ti ti-list"></i>Bütün sifarişlər</a>
            </div>

            <div class="order-list">
              @forelse ($orders as $order)
                <div class="card order-card">
                  <div class="order-card-main">
                    <h3>№ {{ $order->id }} · {{ $order->customer_name }}</h3>
                    <div class="order-card-line">
                      @if ($admin->can('view_customer_contact'))
                        {{ \App\Support\Phone\PhoneNumber::tryParse($order->customer_phone)?->formatted() ?? $order->customer_phone }}
                      @else
                        {{ \App\Support\Phone\PhoneNumber::tryParse($order->customer_phone)?->masked() ?? '—' }}
                      @endif
                    </div>
                    @if ($order->recipient_name)
                      <div class="order-card-line"><strong>Alan:</strong> {{ $order->recipient_name }}</div>
                    @endif
                    <div class="order-card-line">{{ $order->delivery_address }}</div>
                    <div class="order-card-line">
                      {{ $order->delivery_date ? \App\Support\Crm\Calendar::date($order->delivery_date->format('Y-m-d')) : '' }} · {{ $order->delivery_time }}
                    </div>
                  </div>
                  <div class="order-card-side">
                    <div class="order-card-total">{{ \App\Support\Money::format($order->total_price) }}</div>
                    <span class="status status-{{ $order->status }}">{{ $order->status_label }}</span>
                    <button class="tb-btn" type="button" onclick="openPanel({{ $order->id }})">Bax</button>
                  </div>
                </div>
              @empty
                <div class="card dash-empty-card">Hələ sifariş yoxdur.</div>
              @endforelse
            </div>

          </div>
        @endcan

        {{-- ── Products ─────────────────────────────────────────────── --}}
        <div id="view-products" class="view">
          <div class="page-hd page-hd-row">
            <div>
              <h1 class="page-title">Məhsullar</h1>
              <p class="page-sub">{{ $products->count() }} məhsul · {{ $products->where('is_active', true)->count() }} satışda</p>
            </div>
            @can('manage_products')
              <button class="tb-btn tb-btn-p" type="button" onclick="openProductModal()" @disabled($categories->isEmpty())>
                <i class="ti ti-plus"></i>Yeni məhsul
              </button>
            @endcan
          </div>
          @if ($categories->isEmpty())
            <div class="crm-flash warn"><i class="ti ti-alert-triangle"></i><span>Məhsul əlavə etmək üçün əvvəlcə kateqoriya yaradın.</span></div>
          @endif
          <div class="product-list" id="product-list"></div>
        </div>

        {{-- ── Categories ───────────────────────────────────────────── --}}
        <div id="view-categories" class="view">
          <div class="page-hd page-hd-row">
            <div>
              <h1 class="page-title">Kateqoriyalar</h1>
              <p class="page-sub">Saytda kateqoriya yalnız içində satışda olan məhsul olduqda görünür.</p>
            </div>
            @can('manage_products')
              <a href="{{ route('admin.categories.create') }}" class="tb-btn tb-btn-p"><i class="ti ti-plus"></i>Yeni kateqoriya</a>
            @endcan
          </div>
          <div class="cat-list"></div>
        </div>

      </div>
    </div>
  </div>

  @can('manage_products')
    @include('admin.products.modal')
  @endcan

  <div id="panel-bg" onclick="closePanel()"></div>
  <div id="order-panel" role="dialog" aria-modal="true" aria-label="Sifariş">
    <div class="panel-hd">
      <button class="panel-close" type="button" onclick="closePanel()" aria-label="Bağla"><i class="ti ti-x"></i></button>
      <span class="panel-title" id="panel-title">Sifariş</span>
      <span class="panel-id" id="panel-id"></span>
    </div>
    <div class="panel-body" id="panel-body"></div>
    <div class="panel-ft" id="panel-ft"></div>
  </div>

  @push('scripts')
    @php
      // What this admin may do; the server checks every action again.
      $can = [
        'manageProducts' => $admin->can('manage_products'),
        'manageOrders' => $admin->can('manage_orders'),
        'viewCustomers' => $admin->can('view_customers'),
        'viewContact' => $admin->can('view_customer_contact'),
      ];
      $urls = [
        'customers' => url('/admin/customers'),
        'orders' => url('/admin/orders'),
      ];
    @endphp
    <script>
      window.dashboardData = {
        products: @json($products),
        orders: @json($orders),
        categories: @json($categories),
        can: @json($can),
        urls: @json($urls),
      };
    </script>

    <script src="{{ asset('js/admin/ui.js') }}?v={{ filemtime(public_path('js/admin/ui.js')) }}"></script>
    <script src="{{ asset('js/admin/dashboard.js') }}?v={{ filemtime(public_path('js/admin/dashboard.js')) }}"></script>
    <script src="{{ asset('js/admin/orders.js') }}?v={{ filemtime(public_path('js/admin/orders.js')) }}"></script>
    <script src="{{ asset('js/admin/products.js') }}?v={{ filemtime(public_path('js/admin/products.js')) }}"></script>
    <script src="{{ asset('js/admin/categories.js') }}?v={{ filemtime(public_path('js/admin/categories.js')) }}"></script>
    <script src="{{ asset('js/admin/app.js') }}?v={{ filemtime(public_path('js/admin/app.js')) }}"></script>
  @endpush

@endsection
