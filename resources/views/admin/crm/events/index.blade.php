@extends('admin.shell', ['active' => 'events'])

@section('title', 'Xüsusi günlər')

@section('page')
  @php
    $canSeeContact = auth('admin')->user()->can('view_customer_contact');
  @endphp
  <div class="crm-page">
    <div class="crm-hd">
      <div>
        <h1 class="page-title">Xüsusi günlər</h1>
        <p class="page-sub">Müştərilərin yaxınlaşan tarixləri. WhatsApp ilə yalnız xatırlatma razılığı olanlara yazmaq olar.</p>
      </div>
      <nav class="crm-tabs" aria-label="Müddət">
        @foreach ($ranges as $value => $label)
          <a class="{{ $days === $value ? 'on' : '' }}" href="{{ route('admin.events.index', ['days' => $value]) }}">{{ $label }}</a>
        @endforeach
      </nav>
    </div>

    <div class="crm-panel">
      @if ($events->isEmpty())
        <div class="crm-empty">Növbəti {{ $days }} gündə xüsusi gün yoxdur.</div>
      @else
        <ul class="crm-events">
          @foreach ($events as $event)
            @php
              $customer = $event->customer;
              $consented = isset($withReminderConsent[$event->customer_id]);
              $whatsapp = $customer?->whatsappNumber();
              $days = $event->days_remaining;
            @endphp
            <li class="crm-event">
              <div class="crm-date">
                <b>{{ $event->event_day }}</b>
                <span>{{ \App\Support\Crm\Calendar::monthShort($event->event_month) }}</span>
              </div>
              <div>
                <div class="crm-event-title">
                  {{ $event->eventType?->name ?? 'Xüsusi gün' }}@if ($event->recipient_name) — {{ $event->recipient_name }}@endif
                  @if ($event->relationship)
                    <span class="crm-sub-inline">({{ $event->relationship->label() }})</span>
                  @endif
                </div>
                <div class="crm-event-meta">
                  <a class="crm-name" href="{{ route('admin.customers.show', $customer) }}">{{ $customer->full_name ?: 'Müştəri' }}</a>
                  · <span class="crm-mono">{{ $canSeeContact ? $customer->formatted_phone : $customer->masked_phone }}</span>
                  · <span class="crm-days {{ $days !== null && $days <= 7 ? 'soon' : '' }}">{{ \App\Support\Crm\Calendar::daysLeft($days) }}</span>
                </div>
              </div>
              <div class="crm-event-side">
                <div class="crm-chips">
                  @if (! $event->reminder_enabled)
                    <span class="crm-chip off">Xatırlatma söndürülüb</span>
                  @elseif ($consented)
                    <span class="crm-chip on">Razılıq var</span>
                  @else
                    <span class="crm-chip warn">Razılıq yoxdur</span>
                  @endif
                  @if (! $event->verified_at)
                    <span class="crm-chip warn">Təsdiqlənməyib</span>
                  @endif
                  @if ($reminder = $reminders[$event->id] ?? null)
                    <span class="crm-chip {{ $reminder['tone'] }}">Xatırlatma: {{ $reminder['label'] }}@if ($reminder['at']) · {{ \App\Support\Crm\Calendar::dateTime($reminder['at']) }}@endif</span>
                  @endif
                </div>
                @if ($canSeeContact && $consented && $event->reminder_enabled && $whatsapp && $customer->status === \App\Enums\CustomerStatus::Active)
                  <a class="crm-link-btn" href="https://wa.me/{{ $whatsapp->digits() }}" target="_blank" rel="noopener"><i class="ti ti-brand-whatsapp"></i> WhatsApp</a>
                @endif
              </div>
            </li>
          @endforeach
        </ul>
      @endif
    </div>

    {{ $events->links('admin.crm.partials.pagination') }}
  </div>
@endsection
