@extends('admin.shell', ['active' => 'reminders'])

@section('title', 'Xatırlatmalar')

@section('page')
  <div class="crm-page">
    <div class="crm-hd">
      <div>
        <h1 class="page-title">Xüsusi gün xatırlatmaları</h1>
        <p class="page-sub">Müştərinin qeyd olunmuş xüsusi günündən N gün əvvəl WhatsApp mesajı. Yalnız xatırlatma razılığı olanlara, hər xüsusi gün üçün ildə bir dəfə.</p>
      </div>
      <div class="crm-hd-actions">
        <a class="tb-btn tb-btn-p" href="{{ route('admin.reminders.create') }}"><i class="ti ti-plus"></i>Yeni qayda</a>
      </div>
    </div>

    @unless ($settings->isReady())
      <div class="crm-flash info" role="status">
        <i class="ti ti-info-circle"></i>
        <span>WhatsApp inteqrasiyası aktiv deyil: qaydalar yazıla bilər, amma xatırlatma növbəyə qoyulmur və göndərilmir.</span>
      </div>
    @endunless

    <section class="crm-panel">
      <div class="crm-panel-hd"><span class="crm-panel-title">Qaydalar</span></div>
      @if ($rules->isEmpty())
        <div class="crm-empty">Hələ qayda yoxdur. Məsələn: «Bütün xüsusi günlər — 3 gün əvvəl, 10:00».</div>
      @else
        <div class="crm-panel-body flush crm-table-scroll">
          <table class="crm-table">
            <thead>
              <tr>
                <th>Xüsusi gün</th>
                <th>Nə vaxt</th>
                <th class="hide-sm">Şablon</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($rules as $rule)
                <tr>
                  <td><a class="crm-name" href="{{ route('admin.reminders.edit', $rule) }}">{{ $rule->label() }}</a></td>
                  <td>{{ $rule->days_before === 0 ? 'Həmin gün' : $rule->days_before . ' gün əvvəl' }}, {{ $rule->send_time }}</td>
                  <td class="hide-sm">
                    {{ $rule->template?->name ?? '—' }}
                    @if ($rule->template && ! $rule->template->isUsable())
                      <span class="crm-chip warn">{{ $rule->template->status->label() }}</span>
                    @endif
                  </td>
                  <td><span class="crm-chip {{ $rule->is_active ? 'on' : 'off' }}">{{ $rule->is_active ? 'Aktiv' : 'Söndürülüb' }}</span></td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </section>

    <section class="crm-panel crm-gap-top">
      <div class="crm-panel-hd"><span class="crm-panel-title">Son xatırlatmalar</span></div>
      @if ($messages->isEmpty())
        <div class="crm-empty">Hələ xatırlatma göndərilməyib.</div>
      @else
        <div class="crm-panel-body flush crm-table-scroll">
          @include('admin.messages.partials.table', ['messages' => $messages, 'canSeeContact' => $canSeeContact, 'showCustomer' => true])
        </div>
      @endif
    </section>
  </div>
@endsection
