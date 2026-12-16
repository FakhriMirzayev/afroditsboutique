@extends('admin.shell', ['active' => 'campaigns'])

@section('title', $campaign->name . ' · ' . \App\Support\Crm\Calendar::date($run->holidayDay()))

@section('page')
  @php
    $admin = auth('admin')->user();
    $canSend = $admin->can('send_campaigns') && ! $campaign->trashed();

    // The numbers of this run, as they stand now.
    $cards = [
      ['Uyğun müştəri', $run->eligible_count ?? '—', 'hazırlananda sayılıb'],
      ['Göndərildi', $run->acceptedCount(), 'Meta qəbul etdi'],
      ['Çatdırıldı', $run->count(\App\Enums\MessageStatus::Delivered) + $run->count(\App\Enums\MessageStatus::Read), 'telefona çatdı'],
      ['Oxundu', $run->count(\App\Enums\MessageStatus::Read), 'müştəri açdı'],
      ['Növbədə', $run->pendingCount(), 'göndəriləcək'],
      ['Uğursuz', $run->count(\App\Enums\MessageStatus::Failed), 'Meta rədd etdi'],
    ];

    // Only the statuses this run actually has, for the filter.
    $counts = collect($run->counts ?? [])->filter(fn ($count) => (int) $count > 0);
  @endphp

  <div class="crm-page">
    <a class="crm-back" href="{{ route('admin.campaigns.show', $campaign) }}"><i class="ti ti-arrow-left"></i>{{ $campaign->name }}</a>

    <div class="crm-hd">
      <div>
        <h1 class="page-title">{{ \App\Support\Crm\Calendar::date($run->holidayDay()) }} — göndəriş</h1>
        <p class="page-sub">
          <span class="crm-chip {{ $run->status->tone() }}">{{ $run->status->label() }}</span>
          · {{ $campaign->holiday?->name }}
          · {{ \App\Support\Crm\Calendar::dateTime($run->scheduled_at) }}
        </p>
      </div>
      @if ($canSend)
        <div class="crm-hd-actions">
          @if (in_array($run->status, [\App\Enums\CampaignRunStatus::Paused, \App\Enums\CampaignRunStatus::NoIntegration], true))
            <form method="POST" action="{{ route('admin.campaigns.runs.resume', [$campaign, $run]) }}">
              @csrf
              <button class="tb-btn tb-btn-p" type="submit"><i class="ti ti-player-play"></i>Davam et</button>
            </form>
          @elseif ($run->isOpen())
            <form method="POST" action="{{ route('admin.campaigns.runs.pause', [$campaign, $run]) }}">
              @csrf
              <button class="tb-btn" type="submit"><i class="ti ti-player-pause"></i>Dayandır</button>
            </form>
          @endif
          @if ($run->isOpen())
            <form method="POST" action="{{ route('admin.campaigns.runs.cancel', [$campaign, $run]) }}" onsubmit="return confirm('İcra ləğv edilsin? Göndərilməmiş mesajlar ləğv olunacaq və bu bayram üçün bir daha göndərilməyəcək.')">
              @csrf
              <button class="crm-link-btn crm-danger" type="submit"><i class="ti ti-x"></i> Ləğv et</button>
            </form>
          @endif
        </div>
      @endif
    </div>

    @if ($run->status === \App\Enums\CampaignRunStatus::NoIntegration)
      <div class="crm-flash warn" role="status">
        <i class="ti ti-alert-triangle"></i>
        <span>
          Göndəriş vaxtı çatanda WhatsApp inteqrasiyası aktiv deyildi, ona görə heç bir mesaj yaradılmayıb.
          @if ($settings->isReady())
            İndi inteqrasiya aktivdir — «Davam et» düyməsi ilə başlada bilərsiniz (bayram günü bitənə qədər).
          @else
            <a class="crm-name" href="{{ route('admin.whatsapp.edit') }}">İnteqrasiyanı qoşun</a>, sonra «Davam et» düyməsini basın.
          @endif
        </span>
      </div>
    @elseif ($run->pause_reason)
      <div class="crm-flash warn" role="status">
        <i class="ti ti-player-pause"></i>
        <span>
          {{ $run->pauseReasonLabel() }}@if ($run->pausedBy) — {{ $run->pausedBy->name }}@endif
          · {{ \App\Support\Crm\Calendar::dateTime($run->paused_at) }}
          @if ($run->pause_detail) · {{ $run->pause_detail }} @endif
        </span>
      </div>
    @elseif ($run->cancel_reason)
      <div class="crm-flash info" role="status">
        <i class="ti ti-info-circle"></i>
        <span>
          {{ $run->cancelReasonLabel() }}@if ($run->cancelledBy) — {{ $run->cancelledBy->name }}@endif
          · {{ \App\Support\Crm\Calendar::dateTime($run->cancelled_at) }}
        </span>
      </div>
    @elseif ($run->status === \App\Enums\CampaignRunStatus::Expired)
      <div class="crm-flash info" role="status">
        <i class="ti ti-info-circle"></i>
        <span>Bayram günü bitdi: göndərilməmiş mesajlar «vaxtı keçib» kimi bağlandı.</span>
      </div>
    @endif

    <div class="crm-stats crm-stats-6">
      @foreach ($cards as [$label, $value, $note])
        <div class="crm-stat">
          <div class="crm-stat-label">{{ $label }}</div>
          <div class="crm-stat-value">{{ $value }}</div>
          <div class="crm-sub">{{ $note }}</div>
        </div>
      @endforeach
    </div>

    <section class="crm-panel crm-gap-top">
      <div class="crm-panel-hd">
        <span class="crm-panel-title">Vaxtlar</span>
      </div>
      <div class="crm-panel-body">
        <dl class="crm-kv">
          <dt>Planlaşdırılıb</dt>
          <dd>{{ \App\Support\Crm\Calendar::dateTime($run->scheduled_at) }}</dd>
          <dt>Son göndərmə vaxtı</dt>
          <dd>
            {{ \App\Support\Crm\Calendar::dateTime($run->deadline_at) }}
            <span class="crm-sub">bayram günü bitəndən sonra heç nə göndərilmir</span>
          </dd>
          @if ($run->started_at)
            <dt>Başlayıb</dt>
            <dd>{{ \App\Support\Crm\Calendar::dateTime($run->started_at) }}</dd>
          @endif
          @if ($run->prepared_at)
            <dt>Siyahı hazırlanıb</dt>
            <dd>{{ \App\Support\Crm\Calendar::dateTime($run->prepared_at) }}</dd>
          @endif
          @if ($run->finished_at)
            <dt>Bitib</dt>
            <dd>{{ \App\Support\Crm\Calendar::dateTime($run->finished_at) }}</dd>
          @endif
        </dl>
      </div>
    </section>

    <section class="crm-panel crm-gap-top">
      <div class="crm-panel-hd">
        <span class="crm-panel-title">Alıcılar</span>
        <span class="crm-sub">{{ $messages->total() }} mesaj</span>
      </div>

      @if ($counts->isNotEmpty())
        <nav class="crm-tabs crm-tabs-wrap" aria-label="Status">
          <a class="{{ $status === null ? 'on' : '' }}" href="{{ route('admin.campaigns.runs.show', [$campaign, $run]) }}">Hamısı <span class="crm-sub-inline">{{ $counts->sum() }}</span></a>
          @foreach ($counts as $value => $count)
            @php $case = \App\Enums\MessageStatus::tryFrom((string) $value); @endphp
            @if ($case)
              <a class="{{ $status === $case ? 'on' : '' }}" href="{{ route('admin.campaigns.runs.show', [$campaign, $run, 'status' => $case->value]) }}">
                {{ $case->label() }} <span class="crm-sub-inline">{{ $count }}</span>
              </a>
            @endif
          @endforeach
        </nav>
      @endif

      @if ($messages->isEmpty())
        <div class="crm-empty">
          @if ($status !== null)
            Bu statusda mesaj yoxdur.
          @elseif ($run->status === \App\Enums\CampaignRunStatus::Scheduled)
            Mesajlar göndəriş vaxtı çatanda hazırlanır.
          @elseif ($run->status === \App\Enums\CampaignRunStatus::NoIntegration)
            İnteqrasiya olmadığı üçün mesaj yaradılmayıb.
          @else
            Uyğun müştəri tapılmadı: kampaniya razılığı olan, WhatsApp nömrəsi olan müştəri yoxdur.
          @endif
        </div>
      @else
        <div class="crm-panel-body flush crm-table-scroll">
          @include('admin.messages.partials.table', [
            'messages' => $messages,
            'canSeeContact' => $canSeeContact,
            'showCustomer' => true,
          ])
        </div>
        {{ $messages->links('admin.crm.partials.pagination') }}
      @endif
    </section>
  </div>
@endsection
