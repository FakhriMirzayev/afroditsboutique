@extends('admin.shell', ['active' => 'holidays'])

@section('title', 'Bayramlar')

@section('page')
  <div class="crm-page">
    <div class="crm-hd">
      <div>
        <h1 class="page-title">Bayramlar</h1>
        <p class="page-sub">Kampaniya göndərilə bilən xüsusi günlər. Heç biri özü-özünə əlavə olunmur və bayramın özü heç nə göndərmir — göndərişi aktiv kampaniya edir.</p>
      </div>
      <div class="crm-hd-actions">
        <a class="tb-btn tb-btn-p" href="{{ route('admin.holidays.create') }}"><i class="ti ti-plus"></i>Yeni bayram</a>
      </div>
    </div>

    @if ($suggestions !== [])
      <section class="crm-panel">
        <div class="crm-panel-hd">
          <span class="crm-panel-title">Təkliflər</span>
          <span class="crm-sub">Bir kliklə deaktiv halda əlavə olunur</span>
        </div>
        <ul class="crm-list">
          @foreach ($suggestions as $suggestion)
            <li class="crm-row crm-row-between">
              <span>
                {{ $suggestion['name'] }}
                <span class="crm-sub-inline">
                  — {{ ! empty($suggestion['month']) ? \App\Support\Crm\Calendar::dayMonth((int) $suggestion['day'], (int) $suggestion['month']) : 'tarixi hər il daxil edilir' }}
                </span>
              </span>
              <form method="POST" action="{{ route('admin.holidays.suggestions.store', $suggestion['key']) }}">
                @csrf
                <button class="crm-link-btn" type="submit"><i class="ti ti-plus"></i> Əlavə et</button>
              </form>
            </li>
          @endforeach
        </ul>
      </section>
    @endif

    <div class="crm-table-wrap crm-gap-top">
      @if ($holidays->isEmpty())
        <div class="crm-empty">Hələ bayram yoxdur. Yuxarıdakı təkliflərdən əlavə edin və ya «Yeni bayram» düyməsini basın.</div>
      @else
        <table class="crm-table">
          <thead>
            <tr>
              <th>Bayram</th>
              <th class="hide-sm">Tarix</th>
              <th>Növbəti tarix</th>
              <th class="hide-sm">Kampaniya</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($holidays as $holiday)
              @php
                $nextDate = $next[$holiday->id] ?? null;
              @endphp
              <tr>
                <td>
                  <a class="crm-name" href="{{ route('admin.holidays.edit', $holiday) }}">{{ $holiday->name }}</a>
                  @if ($holiday->note)
                    <span class="crm-sub">{{ $holiday->note }}</span>
                  @endif
                </td>
                <td class="hide-sm">{{ $holiday->dateLabel() }}</td>
                <td>
                  @if ($nextDate)
                    {{ \App\Support\Crm\Calendar::date($nextDate) }}
                    <span class="crm-sub">{{ \App\Support\Crm\Calendar::daysLeft(\App\Support\Crm\EventOccurrence::daysUntil($nextDate, $today)) }}</span>
                  @else
                    <span class="crm-chip warn">Tarix daxil edilməyib</span>
                  @endif
                </td>
                <td class="hide-sm">
                  @if ($holiday->campaigns_count === 0)
                    <span class="crm-sub">Yoxdur</span>
                  @else
                    {{ $holiday->active_campaigns_count }} aktiv / {{ $holiday->campaigns_count }}
                  @endif
                </td>
                <td><span class="crm-chip {{ $holiday->is_active ? 'on' : 'off' }}">{{ $holiday->is_active ? 'Aktiv' : 'Deaktiv' }}</span></td>
              </tr>
            @endforeach
          </tbody>
        </table>
      @endif
    </div>
  </div>
@endsection
