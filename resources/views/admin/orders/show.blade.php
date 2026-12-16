@extends('admin.shell', ['active' => 'orders'])

@section('title', 'Sifariş № ' . $order->id)

@section('page')
  @php
    $admin = auth('admin')->user();
    $canSeeContact = $admin->can('view_customer_contact');
    $phone = \App\Support\Phone\PhoneNumber::tryParse($order->customer_phone);
  @endphp
  <div class="crm-page">
    <a class="crm-back" href="{{ route('admin.orders.index') }}"><i class="ti ti-arrow-left"></i>Sifarişlər</a>

    <div class="crm-hd">
      <div>
        <h1 class="page-title">Sifariş № {{ $order->id }}</h1>
        <p class="page-sub">{{ \App\Support\Crm\Calendar::dateTime($order->created_at) }} · <span class="status status-{{ $order->status }}">{{ $order->status_label }}</span></p>
      </div>
      <div class="crm-hd-actions">
        @if ($canSeeContact && $phone)
          <a class="tb-btn" href="tel:{{ $phone->e164() }}"><i class="ti ti-phone"></i>Zəng et</a>
          <a class="tb-btn" href="https://wa.me/{{ $phone->digits() }}" target="_blank" rel="noopener"><i class="ti ti-brand-whatsapp"></i>WhatsApp</a>
        @endif
        @if ($order->customer && $admin->can('view_customers'))
          <a class="tb-btn" href="{{ route('admin.customers.show', $order->customer) }}"><i class="ti ti-user"></i>Müştəri profili</a>
        @endif
      </div>
    </div>

    <div class="crm-360">
      <div class="crm-col">
        <section class="crm-panel">
          <div class="crm-panel-hd"><span class="crm-panel-title">Müştəri</span></div>
          <div class="crm-panel-body">
            <dl class="crm-kv">
              <dt>Ad</dt><dd>{{ $order->customer_name }}</dd>
              <dt>Telefon</dt><dd class="crm-mono">{{ $canSeeContact ? ($phone?->formatted() ?? $order->customer_phone) : ($phone?->masked() ?? '—') }}</dd>
            </dl>
          </div>
        </section>

        <section class="crm-panel">
          <div class="crm-panel-hd"><span class="crm-panel-title">Çatdırılma</span></div>
          <div class="crm-panel-body">
            <dl class="crm-kv">
              <dt>Alan şəxs</dt><dd>{{ $order->recipient_name ?: '—' }}</dd>
              <dt>Alanın nömrəsi</dt><dd class="crm-mono">{{ $order->recipient_phone ? ($canSeeContact ? $order->recipient_phone : '•••') : '—' }}</dd>
              <dt>Ünvan</dt><dd>{{ $order->delivery_address }}</dd>
              <dt>Tarix</dt><dd>{{ $order->delivery_date ? \App\Support\Crm\Calendar::date($order->delivery_date->format('Y-m-d')) : '—' }}</dd>
              <dt>Saat</dt><dd>{{ $order->delivery_time }}</dd>
            </dl>
          </div>
        </section>

        <section class="crm-panel">
          <div class="crm-panel-hd"><span class="crm-panel-title">Kart mesajı</span></div>
          <div class="crm-panel-body"><div class="crm-note-body">{{ $order->card_message ?: '—' }}</div></div>
        </section>

        @if ($order->occasionEventType || $order->customerEvent)
          <section class="crm-panel">
            <div class="crm-panel-hd"><span class="crm-panel-title">Münasibət</span></div>
            <div class="crm-panel-body">
              <dl class="crm-kv">
                <dt>Növ</dt><dd>{{ $order->occasionEventType?->name ?? '—' }}</dd>
                @if ($order->occasion_relationship)
                  <dt>Kimə</dt><dd>{{ \App\Enums\Relationship::tryFrom($order->occasion_relationship)?->label() ?? '—' }}</dd>
                @endif
                @if ($order->customerEvent)
                  <dt>Tarix</dt>
                  <dd>
                    {{ \App\Support\Crm\Calendar::dayMonth($order->customerEvent->event_day, $order->customerEvent->event_month) }}
                    @if ($order->customer && $admin->can('view_customers'))
                      · <a class="crm-panel-link" href="{{ route('admin.customers.show', $order->customer) }}#events">Xüsusi günlər</a>
                    @endif
                  </dd>
                @endif
              </dl>
            </div>
          </section>
        @endif
      </div>

      <div class="crm-col">
        <section class="crm-panel">
          <div class="crm-panel-hd"><span class="crm-panel-title">Məhsullar</span></div>
          <div class="crm-panel-body flush">
            <table class="crm-table">
              <thead><tr><th>Məhsul</th><th class="num">Say</th><th class="num">Qiymət</th><th class="num">Cəm</th></tr></thead>
              <tbody>
                @foreach ($order->items as $item)
                  <tr>
                    <td class="crm-name">{{ $item->display_name }}</td>
                    <td class="num">{{ $item->quantity }}</td>
                    <td class="num">{{ \App\Support\Money::format($item->price) }}</td>
                    <td class="num">{{ \App\Support\Money::format($item->price * $item->quantity) }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
          <div class="crm-panel-body">
            <dl class="crm-kv crm-totals">
              <dt>Məhsullar</dt><dd class="num">{{ \App\Support\Money::format($order->subtotal ?? $order->total_price) }}</dd>
              @if ($order->hasDiscount())
                <dt>{{ $order->discountLabel() }}</dt><dd class="num">− {{ \App\Support\Money::format($order->discount_amount) }}</dd>
              @endif
              <dt>Çatdırılma</dt><dd class="num">{{ (float) $order->delivery_fee > 0 ? \App\Support\Money::format($order->delivery_fee) : '—' }}</dd>
              <dt><b>Cəmi</b></dt><dd class="num"><b>{{ \App\Support\Money::format($order->total_price) }}</b></dd>
            </dl>
          </div>
        </section>

        @can('manage_orders')
          <section class="crm-panel">
            <div class="crm-panel-hd"><span class="crm-panel-title">Status</span></div>
            <form class="crm-consent-form" method="POST" action="{{ route('admin.orders.update', $order) }}">
              @csrf
              @method('PUT')
              <div class="crm-row">
                <select class="settings-input" name="status" aria-label="Status">
                  @foreach (\App\Models\Order::STATUSES as $value => $label)
                    <option value="{{ $value }}" @selected($order->status === $value)>{{ $label }}</option>
                  @endforeach
                </select>
                <button class="tb-btn tb-btn-p" type="submit"><i class="ti ti-check"></i>Yenilə</button>
              </div>
            </form>
          </section>

          <form method="POST" action="{{ route('admin.orders.destroy', $order) }}" onsubmit="return confirm('Sifariş № {{ $order->id }} həmişəlik silinsin? Bu əməliyyat geri qaytarılmır.')">
            @csrf
            @method('DELETE')
            <button class="crm-link-btn crm-danger" type="submit"><i class="ti ti-trash"></i> Sifarişi sil</button>
          </form>
        @endcan
      </div>
    </div>
  </div>
@endsection
