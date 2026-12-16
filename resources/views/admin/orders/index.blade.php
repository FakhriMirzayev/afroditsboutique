@extends('admin.shell', ['active' => 'orders'])

@section('title', 'Sifarişlər')

@section('page')
  @php($admin = auth('admin')->user())
  <div class="crm-page">
    <div class="crm-hd">
      <div>
        <h1 class="page-title">Bütün sifarişlər</h1>
        <p class="page-sub">{{ $totalOrders }} sifariş</p>
      </div>
      <div class="crm-hd-actions">
        <a class="tb-btn" href="{{ route('admin.dashboard') }}#orders"><i class="ti ti-layout-dashboard"></i>İş lövhəsi</a>
      </div>
    </div>

    <div class="crm-stats">
      <div class="crm-stat"><div class="crm-stat-label">Bütün sifarişlər</div><div class="crm-stat-value">{{ $totalOrders }}</div></div>
      <div class="crm-stat"><div class="crm-stat-label">Gözləyir</div><div class="crm-stat-value">{{ $pendingOrders }}</div></div>
      <div class="crm-stat"><div class="crm-stat-label">Tamamlanıb</div><div class="crm-stat-value">{{ $completedOrders }}</div></div>
      <div class="crm-stat"><div class="crm-stat-label">Bu gün (ləğvsiz)</div><div class="crm-stat-value">{{ \App\Support\Money::format($todayRevenue) }}</div></div>
    </div>

    <form class="crm-filters" method="GET" action="{{ route('admin.orders.index') }}">
      <input class="settings-input" type="search" name="q" value="{{ $search }}" placeholder="Ad, telefon və ya sifariş №" aria-label="Axtar">
      <select class="settings-input" name="status" aria-label="Status">
        <option value="">Bütün statuslar</option>
        @foreach (\App\Models\Order::STATUSES as $value => $label)
          <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
        @endforeach
      </select>
      <button class="tb-btn" type="submit"><i class="ti ti-filter"></i>Göstər</button>
      @if ($search !== '' || $status !== '')
        <a class="crm-link-btn" href="{{ route('admin.orders.index') }}">Sıfırla</a>
      @endif
    </form>

    <div class="crm-table-wrap">
      @if ($orders->isEmpty())
        <div class="crm-empty">{{ $search !== '' || $status !== '' ? 'Bu filtrlərə uyğun sifariş yoxdur.' : 'Hələ sifariş yoxdur.' }}</div>
      @else
        <table class="crm-table">
          <thead>
            <tr>
              <th>№</th>
              <th>Müştəri</th>
              <th class="hide-sm">Verilib</th>
              <th>Çatdırılma</th>
              <th class="num">Məbləğ</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($orders as $order)
              <tr>
                <td><a class="crm-name" href="{{ route('admin.orders.show', $order) }}">{{ $order->id }}</a></td>
                <td>
                  @if ($order->customer && $admin->can('view_customers'))
                    <a class="crm-name" href="{{ route('admin.customers.show', $order->customer) }}">{{ $order->customer_name }}</a>
                  @else
                    <span class="crm-name">{{ $order->customer_name }}</span>
                  @endif
                  <span class="crm-sub crm-mono">
                    @if ($admin->can('view_customer_contact'))
                      {{ \App\Support\Phone\PhoneNumber::tryParse($order->customer_phone)?->formatted() ?? $order->customer_phone }}
                    @else
                      {{ \App\Support\Phone\PhoneNumber::tryParse($order->customer_phone)?->masked() ?? '—' }}
                    @endif
                  </span>
                </td>
                <td class="hide-sm">{{ \App\Support\Crm\Calendar::dateTime($order->created_at) }}</td>
                <td>
                  {{ $order->delivery_date ? \App\Support\Crm\Calendar::date($order->delivery_date->format('Y-m-d')) : '—' }}
                  <span class="crm-sub">{{ $order->delivery_time }}</span>
                </td>
                <td class="num">{{ \App\Support\Money::format($order->total_price) }}<span class="crm-sub">{{ $order->items_count }} məhsul</span></td>
                <td>
                  @can('manage_orders')
                    <form method="POST" action="{{ route('admin.orders.update', $order) }}">
                      @csrf
                      @method('PUT')
                      <select class="status-select {{ $order->status }}" name="status" onchange="this.form.submit()" aria-label="Sifariş {{ $order->id }} statusu">
                        @foreach (\App\Models\Order::STATUSES as $value => $label)
                          <option value="{{ $value }}" @selected($order->status === $value)>{{ $label }}</option>
                        @endforeach
                      </select>
                      <noscript><button class="crm-link-btn" type="submit">Yadda saxla</button></noscript>
                    </form>
                  @else
                    <span class="status status-{{ $order->status }}">{{ $order->status_label }}</span>
                  @endcan
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      @endif
    </div>

    {{ $orders->links('admin.crm.partials.pagination') }}
  </div>
@endsection
