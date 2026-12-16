@extends('admin.shell', ['active' => 'customers'])

@section('title', $customer->full_name ?: 'Müştəri')

@section('page')
  @php
    $admin = auth('admin')->user();
    $canSeeContact = $admin->can('view_customer_contact');
    $canEdit = $admin->can('edit_customers');
    $canManageEvents = $admin->can('manage_events');
    $phone = $customer->phone();
    $whatsapp = $customer->whatsappNumber();
  @endphp

  <div class="crm-page">
    <a class="crm-back" href="{{ route('admin.customers.index') }}"><i class="ti ti-arrow-left"></i>Müştərilər</a>

    <div class="crm-hd">
      <div>
        <h1 class="page-title">{{ $customer->full_name ?: 'Adsız müştəri' }}</h1>
        <p class="page-sub">
          {{ $customer->source?->label() }} · {{ \App\Support\Crm\Calendar::dateTime($customer->created_at) }}
          @if ($customer->status !== \App\Enums\CustomerStatus::Active)
            · <span class="crm-chip blocked">{{ $customer->status->label() }}</span>
          @endif
        </p>
      </div>
      <div class="crm-hd-actions">
        @if ($canEdit)
          <a class="tb-btn" href="{{ route('admin.customers.edit', $customer) }}"><i class="ti ti-edit"></i>Düzəliş et</a>
        @endif
        @if ($canManageEvents)
          <a class="tb-btn tb-btn-p" href="{{ route('admin.customers.events.create', $customer) }}"><i class="ti ti-cake"></i>Xüsusi gün əlavə et</a>
        @endif
      </div>
    </div>

    <div class="crm-360">
      {{-- ── Left: profile, figures, consents, notes ───────────────────── --}}
      <div class="crm-col">
        <section class="crm-panel">
          <div class="crm-panel-hd"><span class="crm-panel-title">Profil</span></div>
          <div class="crm-panel-body">
            <dl class="crm-kv">
              <dt>Telefon</dt>
              <dd class="crm-mono">{{ $canSeeContact ? $customer->formatted_phone : $customer->masked_phone }}</dd>
              <dt>WhatsApp</dt>
              <dd class="crm-mono">
                @if ($customer->whatsapp_e164)
                  {{ $canSeeContact ? $whatsapp?->formatted() : $whatsapp?->masked() }}
                @else
                  <span class="crm-sub">Əsas nömrə</span>
                @endif
              </dd>
              <dt>Email</dt>
              <dd>{{ $customer->email ?: '—' }}</dd>
              <dt>Ünvan</dt>
              <dd>{{ $customer->address ?: '—' }}</dd>
              <dt>Əlaqə kanalı</dt>
              <dd>{{ $customer->preferred_channel?->label() ?? '—' }}</dd>
              @if ($customer->createdBy)
                <dt>Əlavə edən</dt>
                <dd>{{ $customer->createdBy->name }}</dd>
              @endif
            </dl>
            @if ($canSeeContact && $phone)
              <div class="crm-contact">
                <a class="tb-btn" href="tel:{{ $phone->e164() }}"><i class="ti ti-phone"></i>Zəng et</a>
                @if ($whatsapp && $customer->status === \App\Enums\CustomerStatus::Active)
                  <a class="tb-btn" href="https://wa.me/{{ $whatsapp->digits() }}" target="_blank" rel="noopener"><i class="ti ti-brand-whatsapp"></i>WhatsApp</a>
                @endif
              </div>
            @endif
          </div>
          <div class="crm-figures">
            <div class="crm-figure"><b>{{ $customer->orders_count }}</b><span>Sifariş</span></div>
            <div class="crm-figure"><b>{{ $customer->completed_orders_count }}</b><span>Tamamlanıb</span></div>
            <div class="crm-figure"><b>{{ \App\Support\Money::format($customer->total_spent) }}</b><span>Xərcləyib (tamamlanan)</span></div>
            <div class="crm-figure"><b>{{ $customer->last_order_at ? \App\Support\Crm\Calendar::date($customer->last_order_at->copy()->setTimezone(\App\Support\BusinessClock::timezone())->format('Y-m-d')) : '—' }}</b><span>Son sifariş</span></div>
          </div>
        </section>

        <section class="crm-panel" id="consents">
          <div class="crm-panel-hd"><span class="crm-panel-title">WhatsApp razılıqları</span></div>
          @foreach ($consents as $row)
            @php
              $granted = $row['current']?->isGranted() ?? false;
              $proof = $row['proof'];
            @endphp
            <div class="crm-consent">
              <div>
                {{ $row['purpose']->label() }}
                @if ($proof)
                  <small>
                    {{ $proof->action === \App\Enums\ConsentStatus::Granted ? 'Verilib' : 'Geri götürülüb' }}:
                    {{ \App\Support\Crm\Calendar::dateTime($proof->created_at) }} · {{ $proof->source?->label() }}
                  </small>
                  @if ($proof->wording)
                    <small class="crm-proof">«{{ $proof->wording }}»@if ($proof->wording_version) <span class="crm-sub-inline">v{{ $proof->wording_version }}</span>@endif</small>
                  @endif
                @else
                  <small>Heç vaxt verilməyib</small>
                @endif
              </div>
              <span class="crm-chip {{ $granted ? 'on' : 'off' }}">{{ $granted ? 'Var' : 'Yoxdur' }}</span>
            </div>
          @endforeach

          @if ($canEdit)
            <form class="crm-consent-form" method="POST" action="{{ route('admin.customers.consents.update', $customer) }}">
              @csrf
              <div class="crm-row">
                <select class="settings-input" name="purpose" aria-label="Razılıq növü">
                  <option value="event_reminders">Xüsusi gün xatırlatmaları</option>
                  <option value="marketing">Kampaniya və təkliflər</option>
                </select>
                <select class="settings-input" name="action" aria-label="Əməliyyat">
                  <option value="grant">Razılıq verdi</option>
                  <option value="revoke">Razılığı geri götürdü</option>
                </select>
              </div>
              <input class="settings-input" name="note" maxlength="500" placeholder="Necə? (məs. «telefonla, 12 oktyabr»)" value="{{ old('note') }}">
              <span class="hint">Razılıq yalnız müştəri özü istədikdə qeyd olunur. Qeyd sübut kimi saxlanılır.</span>
              <div><button class="tb-btn" type="submit"><i class="ti ti-check"></i>Qeyd et</button></div>
            </form>
          @endif
        </section>

        <section class="crm-panel" id="notes">
          <div class="crm-panel-hd"><span class="crm-panel-title">Qeydlər</span><span class="crm-sub">Yalnız komanda görür</span></div>
          @if ($canEdit)
            <form class="crm-consent-form crm-note-form" method="POST" action="{{ route('admin.customers.notes.store', $customer) }}">
              @csrf
              <textarea class="settings-input" name="body" rows="3" maxlength="2000" placeholder="Məs.: ağ gülləri sevir, zəngdən əvvəl WhatsApp-da yazmaq lazımdır" required>{{ old('body') }}</textarea>
              <div class="crm-row crm-row-between">
                <label class="crm-check"><input type="checkbox" name="is_pinned" value="1"> Yuxarıda saxla</label>
                <button class="tb-btn" type="submit"><i class="ti ti-plus"></i>Əlavə et</button>
              </div>
            </form>
          @endif
          @forelse ($notes as $note)
            <div class="crm-note {{ $note->is_pinned ? 'pinned' : '' }}">
              <div class="crm-note-body">{{ $note->body }}</div>
              <div class="crm-note-meta">
                <span>
                  @if ($note->is_pinned)<i class="ti ti-pin"></i>@endif
                  {{ $note->admin?->name ?? 'Admin' }} · {{ \App\Support\Crm\Calendar::dateTime($note->created_at) }}
                </span>
                @if ($canEdit && ($note->admin_id === $admin->id || in_array($admin->role, [\App\Enums\AdminRole::Owner, \App\Enums\AdminRole::Admin], true)))
                  <form method="POST" action="{{ route('admin.customers.notes.destroy', [$customer, $note]) }}" onsubmit="return confirm('Qeyd silinsin?')">
                    @csrf
                    @method('DELETE')
                    <button class="crm-link-btn" type="submit">Sil</button>
                  </form>
                @endif
              </div>
            </div>
          @empty
            <div class="crm-empty">Qeyd yoxdur.</div>
          @endforelse
        </section>
      </div>

      {{-- ── Right: special days, orders, activity ─────────────────────── --}}
      <div class="crm-col">
        <section class="crm-panel" id="events">
          <div class="crm-panel-hd">
            <span class="crm-panel-title">Xüsusi günlər</span>
            @if ($canManageEvents)
              <a class="crm-panel-link" href="{{ route('admin.customers.events.create', $customer) }}"><i class="ti ti-plus"></i>Əlavə et</a>
            @endif
          </div>
          @if ($events->isEmpty())
            <div class="crm-empty">Qeyd olunmuş xüsusi gün yoxdur. Müştəri sifariş zamanı tarix yazsa, burada görünəcək.</div>
          @else
            <ul class="crm-events">
              @foreach ($events as $event)
                @php($days = $event->days_remaining)
                <li class="crm-event {{ $event->isArchived() ? 'archived' : '' }}">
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
                      {{ $event->is_recurring ? 'Hər il' : 'Bir dəfə, ' . $event->event_year }}
                      @if (! $event->isArchived() && $days !== null)
                        · <span class="crm-days {{ $days <= 7 ? 'soon' : '' }}">{{ \App\Support\Crm\Calendar::daysLeft($days) }}</span>
                      @endif
                      · {{ $event->source?->label() }}
                      @if ($event->isArchived())
                        · Arxivdə{{ $event->archive_reason ? ': ' . $event->archive_reason : '' }}
                      @endif
                    </div>
                    @if ($event->notes)
                      <div class="crm-event-meta">{{ $event->notes }}</div>
                    @endif
                  </div>
                  <div class="crm-event-side">
                    <div class="crm-chips">
                      <span class="crm-chip {{ $event->reminder_enabled ? 'on' : 'off' }}">{{ $event->reminder_enabled ? 'Xatırlatma' : 'Xatırlatma yox' }}</span>
                      @if ($event->verified_at)
                        <span class="crm-chip on"><i class="ti ti-check"></i>Təsdiqli</span>
                      @else
                        <span class="crm-chip warn">Təsdiqlənməyib</span>
                      @endif
                    </div>
                    @if ($canManageEvents)
                      <div class="crm-inline-actions">
                        @if (! $event->isArchived())
                          <a class="crm-link-btn" href="{{ route('admin.customers.events.edit', [$customer, $event]) }}">Düzəlt</a>
                          @if (! $event->verified_at)
                            <form method="POST" action="{{ route('admin.customers.events.verify', [$customer, $event]) }}">
                              @csrf
                              <button class="crm-link-btn" type="submit">Təsdiqlə</button>
                            </form>
                          @endif
                          <form method="POST" action="{{ route('admin.customers.events.archive', [$customer, $event]) }}" onsubmit="return confirm('Bu gün arxivə göndərilsin? Onun üçün xatırlatma olmayacaq.')">
                            @csrf
                            <button class="crm-link-btn" type="submit">Arxivə</button>
                          </form>
                        @else
                          <form method="POST" action="{{ route('admin.customers.events.restore', [$customer, $event]) }}">
                            @csrf
                            <button class="crm-link-btn" type="submit">Qaytar</button>
                          </form>
                        @endif
                      </div>
                    @endif
                  </div>
                </li>
              @endforeach
            </ul>
          @endif
        </section>

        <section class="crm-panel">
          <div class="crm-panel-hd">
            <span class="crm-panel-title">Sifarişlər</span>
            @if ($customer->orders_count > $orders->count())
              <span class="crm-sub">Son {{ $orders->count() }}</span>
            @endif
          </div>
          @if ($orders->isEmpty())
            <div class="crm-empty">Sifariş yoxdur.</div>
          @else
            <div class="crm-panel-body flush">
              <table class="crm-table">
                <thead>
                  <tr>
                    <th>№</th>
                    <th>Verilib</th>
                    <th class="hide-sm">Çatdırılma</th>
                    <th class="num">Məbləğ</th>
                    <th>Status</th>
                  </tr>
                </thead>
                <tbody>
                  @foreach ($orders as $order)
                    <tr>
                      <td>
                        @can('view_orders')
                          <a class="crm-name" href="{{ route('admin.orders.show', $order) }}">{{ $order->id }}</a>
                        @else
                          {{ $order->id }}
                        @endcan
                      </td>
                      <td>{{ \App\Support\Crm\Calendar::dateTime($order->created_at) }}</td>
                      <td class="hide-sm">{{ $order->delivery_date ? \App\Support\Crm\Calendar::date($order->delivery_date->format('Y-m-d')) : '—' }}</td>
                      <td class="num">{{ \App\Support\Money::format($order->total_price) }}</td>
                      <td><span class="status status-{{ $order->status }}">{{ $order->status_label }}</span></td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          @endif
        </section>

        <section class="crm-panel" id="messages">
          <div class="crm-panel-hd">
            <span class="crm-panel-title">WhatsApp mesajları</span>
            @if ($messages->count() >= 20)
              <span class="crm-sub">Son 20</span>
            @endif
          </div>
          @if ($messages->isEmpty())
            <div class="crm-empty">Bu müştəriyə hələ WhatsApp mesajı göndərilməyib.</div>
          @else
            <div class="crm-panel-body flush crm-table-scroll">
              @include('admin.messages.partials.table', ['messages' => $messages, 'canSeeContact' => $canSeeContact, 'showCustomer' => false, 'showSource' => true])
            </div>
          @endif
        </section>

        <section class="crm-panel">
          <div class="crm-panel-hd"><span class="crm-panel-title">Fəaliyyət</span></div>
          @if ($activity->isEmpty())
            <div class="crm-empty">Hələ heç nə yoxdur.</div>
          @else
            <ul class="crm-activity">
              @foreach ($activity as $log)
                <li>
                  <time datetime="{{ $log->created_at?->toIso8601String() }}">{{ \App\Support\Crm\Calendar::dateTime($log->created_at) }}</time>
                  <span>
                    {{ \App\Support\Crm\ActivityLabel::describe($log) }}
                    <span class="who">— {{ \App\Support\Crm\ActivityLabel::actor($log, $adminNames) }}</span>
                  </span>
                </li>
              @endforeach
            </ul>
          @endif
        </section>
      </div>
    </div>
  </div>
@endsection
