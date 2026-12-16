{{--
  Admin sidebar, shared by the dashboard (single-page views) and the other
  admin pages. Every item is a real link; on the dashboard, app.js turns the
  items that have a view there into in-page view switches.
--}}
@php($active = $active ?? 'dashboard')
@php([$markWidth, $markHeight] = \App\Support\Brand::SYMBOLS['mark'])
<aside id="sidebar" role="navigation" aria-label="Admin naviqasiyası">
  <a class="sidebar-brand" href="{{ route('admin.dashboard') }}">
    <svg class="brand-mark" viewBox="0 0 {{ $markWidth }} {{ $markHeight }}" fill="currentColor" aria-hidden="true" focusable="false"><use href="{{ \App\Support\Brand::sprite() }}#mark" width="{{ $markWidth }}" height="{{ $markHeight }}"/></svg>
    <div>
      <div class="brand-nm">Afrodit's Bouquet</div>
      <span class="brand-sub">İdarəetmə paneli</span>
    </div>
  </a>

  <nav class="sidebar-nav">
    <div class="nav-section">
      <span class="nav-label">Əsas</span>
      <a class="nav-link {{ $active === 'dashboard' ? 'active' : '' }}" data-view="dashboard"
        href="{{ route('admin.dashboard') }}">
        <i class="ti ti-layout-dashboard"></i>Bu gün
      </a>
      @can('view_orders')
        <a class="nav-link {{ $active === 'orders' ? 'active' : '' }}" data-view="orders"
          href="{{ route('admin.dashboard') }}#orders">
          <i class="ti ti-package"></i>Sifarişlər
          @if (($pendingOrdersCount ?? 0) > 0)
            <span class="nav-badge">{{ $pendingOrdersCount }}</span>
          @endif
        </a>
      @endcan
    </div>

    <div class="nav-section">
      <span class="nav-label">Kataloq</span>
      <a class="nav-link {{ $active === 'products' ? 'active' : '' }}" data-view="products"
        href="{{ route('admin.dashboard') }}#products">
        <i class="ti ti-flower"></i>Məhsullar
      </a>
      <a class="nav-link {{ $active === 'categories' ? 'active' : '' }}" data-view="categories"
        href="{{ route('admin.dashboard') }}#categories">
        <i class="ti ti-tags"></i>Kateqoriyalar
      </a>
    </div>

    @can('view_customers')
      <div class="nav-section">
        <span class="nav-label">CRM</span>
        <a class="nav-link {{ $active === 'customers' ? 'active' : '' }}" href="{{ route('admin.customers.index') }}">
          <i class="ti ti-users"></i>Müştərilər
        </a>
        <a class="nav-link {{ $active === 'events' ? 'active' : '' }}" href="{{ route('admin.events.index') }}">
          <i class="ti ti-cake"></i>Xüsusi günlər
        </a>
      </div>
    @endcan

    @if (auth('admin')->user()?->can('manage_campaigns') || auth('admin')->user()?->can('manage_reminder_rules'))
      <div class="nav-section">
        <span class="nav-label">Kampaniyalar</span>
        @can('manage_campaigns')
          <a class="nav-link {{ $active === 'campaigns' ? 'active' : '' }}" href="{{ route('admin.campaigns.index') }}">
            <i class="ti ti-speakerphone"></i>Bayram kampaniyaları
          </a>
          <a class="nav-link {{ $active === 'holidays' ? 'active' : '' }}" href="{{ route('admin.holidays.index') }}">
            <i class="ti ti-calendar-event"></i>Bayramlar
          </a>
        @endcan
        @can('manage_reminder_rules')
          <a class="nav-link {{ $active === 'reminders' ? 'active' : '' }}" href="{{ route('admin.reminders.index') }}">
            <i class="ti ti-bell"></i>Xatırlatmalar
          </a>
        @endcan
      </div>
    @endif

    @if (auth('admin')->user()?->can('manage_templates') || auth('admin')->user()?->can('manage_settings'))
      <div class="nav-section">
        <span class="nav-label">WhatsApp</span>
        @can('manage_templates')
          <a class="nav-link {{ $active === 'templates' ? 'active' : '' }}" href="{{ route('admin.templates.index') }}">
            <i class="ti ti-template"></i>Şablonlar
          </a>
        @endcan
        @can('manage_settings')
          <a class="nav-link {{ $active === 'whatsapp' ? 'active' : '' }}" href="{{ route('admin.whatsapp.edit') }}">
            <i class="ti ti-brand-whatsapp"></i>İnteqrasiya
          </a>
        @endcan
      </div>
    @endif

    @can('manage_settings')
      <div class="nav-section">
        <span class="nav-label">Mağaza</span>
        <a class="nav-link {{ $active === 'settings' ? 'active' : '' }}" href="{{ route('admin.settings.edit') }}">
          <i class="ti ti-settings"></i>Parametrlər
        </a>
        <a class="nav-link" href="{{ route('home') }}" target="_blank" rel="noopener">
          <i class="ti ti-external-link"></i>Sayta bax
        </a>
      </div>
    @else
      <div class="nav-section">
        <span class="nav-label">Mağaza</span>
        <a class="nav-link" href="{{ route('home') }}" target="_blank" rel="noopener">
          <i class="ti ti-external-link"></i>Sayta bax
        </a>
      </div>
    @endcan
  </nav>

  <div class="sidebar-foot">
    @auth('admin')
      <div class="sidebar-user">
        <span class="sidebar-user-name">{{ auth('admin')->user()->name }}</span>
        <span class="sidebar-user-role">{{ auth('admin')->user()->role?->label() }}</span>
      </div>
    @endauth
    <form action="{{ route('admin.logout') }}" method="POST" class="logout-form">
      @csrf
      <button type="submit" class="sidebar-logout">
        <i class="ti ti-logout"></i>
        <span>Çıxış</span>
      </button>
    </form>
  </div>
</aside>
