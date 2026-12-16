@extends('admin.shell', ['active' => 'customers'])

@section('title', 'Müştərilər')

@section('page')
  @php($canSeeContact = auth('admin')->user()->can('view_customer_contact'))
  <div class="crm-page">
    <div class="crm-hd">
      <div>
        <h1 class="page-title">Müştərilər</h1>
        <p class="page-sub">Hər sifariş telefon nömrəsinə görə bir müştəriyə bağlanır.</p>
      </div>
      @can('edit_customers')
        <div class="crm-hd-actions">
          <a class="tb-btn tb-btn-p" href="{{ route('admin.customers.create') }}"><i class="ti ti-user-plus"></i>Yeni müştəri</a>
        </div>
      @endcan
    </div>

    <div class="crm-stats">
      <div class="crm-stat"><div class="crm-stat-label">Müştərilər</div><div class="crm-stat-value">{{ $stats['customers'] }}</div></div>
      <div class="crm-stat"><div class="crm-stat-label">Bu ay yeni</div><div class="crm-stat-value">{{ $stats['new_this_month'] }}</div></div>
      <div class="crm-stat"><div class="crm-stat-label">Kampaniya razılığı</div><div class="crm-stat-value">{{ $stats['marketing'] }}</div></div>
      <div class="crm-stat">
        <div class="crm-stat-label">30 gündə xüsusi gün</div>
        <div class="crm-stat-value"><a href="{{ route('admin.events.index') }}">{{ $stats['upcoming'] }}</a></div>
      </div>
    </div>

    <form class="crm-filters" method="GET" action="{{ route('admin.customers.index') }}">
      <input class="settings-input" type="search" name="q" value="{{ $filters['search'] }}" placeholder="Ad və ya telefon" aria-label="Axtar">
      <select class="settings-input" name="status" aria-label="Status">
        <option value="">Bütün statuslar</option>
        <option value="active" @selected($filters['status'] === 'active')>Aktiv</option>
        <option value="blocked" @selected($filters['status'] === 'blocked')>Bloklanıb</option>
      </select>
      <select class="settings-input" name="consent" aria-label="Razılıq">
        <option value="">Razılıq fərq etməz</option>
        <option value="event_reminders" @selected($filters['consent'] === 'event_reminders')>Xatırlatma razılığı var</option>
        <option value="marketing" @selected($filters['consent'] === 'marketing')>Kampaniya razılığı var</option>
      </select>
      <select class="settings-input" name="sort" aria-label="Sıralama">
        @foreach ($sorts as $value => $label)
          <option value="{{ $value }}" @selected($filters['sort'] === $value)>{{ $label }}</option>
        @endforeach
      </select>
      <button class="tb-btn" type="submit"><i class="ti ti-filter"></i>Göstər</button>
      @if ($filters['search'] !== '' || $filters['status'] !== '' || $filters['consent'] !== '' || $filters['sort'] !== 'recent')
        <a class="crm-link-btn" href="{{ route('admin.customers.index') }}">Sıfırla</a>
      @endif
    </form>

    <div class="crm-table-wrap">
      @if ($customers->isEmpty())
        <div class="crm-empty">
          @if ($filters['search'] !== '' || $filters['status'] !== '' || $filters['consent'] !== '')
            Bu filtrlərə uyğun müştəri yoxdur.
          @else
            Hələ müştəri yoxdur. İlk sifarişlə müştəri avtomatik yaranır.
          @endif
        </div>
      @else
        <table class="crm-table">
          <thead>
            <tr>
              <th>Müştəri</th>
              <th class="num">Sifariş</th>
              <th class="num hide-sm">Xərclədiyi</th>
              <th class="hide-sm">Son sifariş</th>
              <th class="hide-sm">Razılıqlar</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($customers as $customer)
              <tr>
                <td>
                  <a class="crm-name" href="{{ route('admin.customers.show', $customer) }}">{{ $customer->full_name ?: 'Adsız' }}</a>
                  <span class="crm-sub crm-mono">{{ $canSeeContact ? $customer->formatted_phone : $customer->masked_phone }}</span>
                  @if ($customer->status === \App\Enums\CustomerStatus::Blocked)
                    <span class="crm-chip blocked">Bloklanıb</span>
                  @endif
                  @if ($customer->upcoming_events_count > 0)
                    <span class="crm-chip warn"><i class="ti ti-cake"></i>{{ $customer->upcoming_events_count }} yaxın tarix</span>
                  @endif
                </td>
                <td class="num">{{ $customer->orders_count }}</td>
                <td class="num hide-sm">{{ \App\Support\Money::format($customer->total_spent) }}</td>
                <td class="hide-sm">{{ $customer->last_order_at ? \App\Support\Crm\Calendar::dateTime($customer->last_order_at) : '—' }}</td>
                <td class="hide-sm">
                  <div class="crm-chips">
                    @forelse ($customer->consents->where('channel', \App\Enums\Channel::WhatsApp) as $consent)
                      <span class="crm-chip on">{{ $consent->purpose === \App\Enums\ConsentPurpose::Marketing ? 'Kampaniya' : 'Xatırlatma' }}</span>
                    @empty
                      <span class="crm-chip off">Yoxdur</span>
                    @endforelse
                  </div>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      @endif
    </div>

    {{ $customers->links('admin.crm.partials.pagination') }}
  </div>
@endsection
