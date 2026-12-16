@extends('admin.shell', ['active' => 'campaigns'])

@section('title', 'Bayram kampaniyaları')

@section('page')
  <div class="crm-page">
    <div class="crm-hd">
      <div>
        <h1 class="page-title">Bayram kampaniyaları</h1>
        <p class="page-sub">Bayram təbrikləri WhatsApp ilə, yalnız kampaniya razılığı olan müştərilərə. Administrator aktivləşdirməyincə heç bir kampaniya göndərilmir.</p>
      </div>
      <div class="crm-hd-actions">
        <a class="tb-btn tb-btn-p" href="{{ route('admin.campaigns.create') }}"><i class="ti ti-plus"></i>Yeni kampaniya</a>
      </div>
    </div>

    @unless ($settings->isReady())
      <div class="crm-flash info" role="status">
        <i class="ti ti-info-circle"></i>
        <span>WhatsApp inteqrasiyası aktiv deyil: kampaniyalar yaradılır və planlanır, amma heç bir mesaj göndərilmir və göndərilmiş kimi yazılmır.</span>
      </div>
    @endunless

    <nav class="crm-tabs crm-tabs-wrap" aria-label="Status">
      @foreach ($tabs as $value => $label)
        @php
          $count = $value === 'all' ? $counts->except('archived')->sum() : ($value === 'archived' ? $archivedCount : ($counts[$value] ?? 0));
        @endphp
        <a class="{{ $tab === $value ? 'on' : '' }}" href="{{ route('admin.campaigns.index', $value === 'all' ? [] : ['tab' => $value]) }}">{{ $label }} <span class="crm-sub-inline">{{ $count }}</span></a>
      @endforeach
    </nav>

    <div class="crm-table-wrap crm-gap-top">
      @if ($campaigns->isEmpty())
        <div class="crm-empty">
          @if ($tab === 'all')
            Hələ kampaniya yoxdur. Əvvəlcə «Bayramlar» bölməsində bayram əlavə edin, sonra kampaniya yaradın.
          @else
            Bu bölmədə kampaniya yoxdur.
          @endif
        </div>
      @else
        <table class="crm-table">
          <thead>
            <tr>
              <th>Kampaniya</th>
              <th>Növbəti göndəriş</th>
              <th class="hide-sm">Auditoriya</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($campaigns as $campaign)
              @php
                $run = $openRuns[$campaign->id] ?? null;
                $nextDate = $nextDates[$campaign->id] ?? null;
              @endphp
              <tr>
                <td>
                  <a class="crm-name" href="{{ route('admin.campaigns.show', $campaign) }}">{{ $campaign->name }}</a>
                  <span class="crm-sub">{{ $campaign->holiday?->name }}{{ $nextDate ? ' · ' . \App\Support\Crm\Calendar::date($nextDate) : '' }}</span>
                </td>
                <td>
                  @if ($run && $run->status === \App\Enums\CampaignRunStatus::Scheduled)
                    {{ \App\Support\Crm\Calendar::dateTime($run->scheduled_at) }}
                  @elseif ($run)
                    <span class="crm-chip {{ $run->status->tone() }}">{{ $run->status->label() }}</span>
                  @elseif ($campaign->status === \App\Enums\CampaignStatus::Active && $campaign->holiday && ! $nextDate)
                    <span class="crm-chip warn">Bayramın tarixi yoxdur</span>
                  @else
                    <span class="crm-sub">—</span>
                  @endif
                </td>
                <td class="hide-sm">{{ $campaign->audience_type?->label() }}</td>
                <td>
                  @if ($campaign->trashed())
                    <span class="crm-chip off">Arxivdə</span>
                  @else
                    <span class="crm-chip {{ $campaign->status->tone() }}">{{ $campaign->status->label() }}</span>
                  @endif
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      @endif
    </div>

    {{ $campaigns->links('admin.crm.partials.pagination') }}
  </div>
@endsection
