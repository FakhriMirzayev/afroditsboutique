@extends('admin.shell', ['active' => 'campaigns'])

@section('title', $campaign->name)

@section('page')
  @php
    $admin = auth('admin')->user();
    $canSend = $admin->can('send_campaigns');
    $canEdit = $campaign->isDraft() || $canSend;
    $testNumbers = $settings->testNumbers();
  @endphp

  <div class="crm-page">
    <a class="crm-back" href="{{ route('admin.campaigns.index') }}"><i class="ti ti-arrow-left"></i>Bayram kampaniyaları</a>

    <div class="crm-hd">
      <div>
        <h1 class="page-title">{{ $campaign->name }}</h1>
        <p class="page-sub">
          <span class="crm-chip {{ $campaign->trashed() ? 'off' : $campaign->status->tone() }}">{{ $campaign->trashed() ? 'Arxivdə' : $campaign->status->label() }}</span>
          · {{ $campaign->holiday?->name }}
          @if ($nextDate)
            · {{ \App\Support\Crm\Calendar::date($nextDate) }}
          @endif
        </p>
      </div>
      @unless ($campaign->trashed())
        <div class="crm-hd-actions">
          @if ($canEdit)
            <a class="tb-btn" href="{{ route('admin.campaigns.edit', $campaign) }}"><i class="ti ti-edit"></i>Düzəliş et</a>
          @endif
          @if ($campaign->audience_type === \App\Enums\AudienceType::Selected)
            <a class="tb-btn" href="{{ route('admin.campaigns.customers.index', $campaign) }}"><i class="ti ti-users"></i>Auditoriya ({{ $selectedCount }})</a>
          @endif
          @if ($canSend)
            @if ($campaign->isActive())
              <form method="POST" action="{{ route('admin.campaigns.deactivate', $campaign) }}" onsubmit="return confirm('Kampaniya deaktiv edilsin? Gözləyən göndərişlər ləğv olunacaq.')">
                @csrf
                <button class="tb-btn" type="submit"><i class="ti ti-player-pause"></i>Deaktiv et</button>
              </form>
            @elseif ($campaign->status !== \App\Enums\CampaignStatus::Finished)
              <form method="POST" action="{{ route('admin.campaigns.activate', $campaign) }}">
                @csrf
                <button class="tb-btn tb-btn-p" type="submit" @disabled($blockers !== [])><i class="ti ti-player-play"></i>Aktivləşdir</button>
              </form>
            @endif
          @endif
        </div>
      @endunless
    </div>

    @if ($blockers !== [])
      <div class="crm-flash warn" role="status">
        <i class="ti ti-alert-triangle"></i>
        <div>
          Aktivləşdirmək üçün:
          <ul>
            @foreach ($blockers as $problem)
              <li>{{ $problem }}</li>
            @endforeach
          </ul>
        </div>
      </div>
    @endif

    @foreach ($warnings as $warning)
      <div class="crm-flash info" role="status">
        <i class="ti ti-info-circle"></i>
        <span>{{ $warning }}</span>
      </div>
    @endforeach

    <div class="crm-360 crm-360-reverse">
      <div class="crm-col">
        <section class="crm-panel">
          <div class="crm-panel-hd"><span class="crm-panel-title">Göndəriş</span></div>
          <div class="crm-panel-body">
            <dl class="crm-kv">
              <dt>Bayram</dt>
              <dd>
                @if ($campaign->holiday)
                  <a class="crm-name" href="{{ route('admin.holidays.edit', $campaign->holiday) }}">{{ $campaign->holiday->name }}</a>
                  <span class="crm-sub">{{ $campaign->holiday->dateLabel() }}{{ $campaign->holiday->is_active ? '' : ' · deaktiv' }}</span>
                @else
                  —
                @endif
              </dd>
              <dt>Növbəti tarix</dt>
              <dd>{{ $nextDate ? \App\Support\Crm\Calendar::date($nextDate) : 'daxil edilməyib' }}</dd>
              <dt>Göndəriş vaxtı</dt>
              <dd>
                {{ $campaign->days_before === 0 ? 'Bayram günü' : $campaign->days_before . ' gün əvvəl' }}, {{ $campaign->send_time }}
                @if ($sendAt)
                  <span class="crm-sub">{{ \App\Support\Crm\Calendar::dateTime($sendAt) }}</span>
                @endif
              </dd>
              <dt>Təkrar</dt>
              <dd>{{ $campaign->repeats_yearly ? 'Hər il' : 'Bir dəfə' }}</dd>
              <dt>Auditoriya</dt>
              <dd>
                {{ $campaign->audience_type?->label() }}
                @if ($campaign->audience_type === \App\Enums\AudienceType::OrderedBetween && $campaign->filter('from'))
                  <span class="crm-sub">{{ \App\Support\Crm\Calendar::date($campaign->filter('from')) }} — {{ \App\Support\Crm\Calendar::date($campaign->filter('to')) }}</span>
                @elseif ($campaign->audience_type === \App\Enums\AudienceType::Selected)
                  <span class="crm-sub">{{ $selectedCount }} müştəri seçilib</span>
                @endif
              </dd>
              <dt>Uyğun müştəri</dt>
              <dd>
                @if ($eligible === null)
                  —
                @else
                  {{ $eligible }}
                  <span class="crm-sub">kampaniya razılığı olan, mesaj göndəriləsi müştəri</span>
                @endif
              </dd>
              <dt>Şablon</dt>
              <dd>
                @if ($campaign->template)
                  @can('manage_templates')
                    <a class="crm-name" href="{{ route('admin.templates.edit', $campaign->template) }}">{{ $campaign->template->name }}</a>
                  @else
                    {{ $campaign->template->name }}
                  @endcan
                  <span class="crm-chip {{ $campaign->template->status->tone() }}">{{ $campaign->template->status->label() }}</span>
                @else
                  —
                @endif
              </dd>
              @if ($campaign->link())
                <dt>Link</dt>
                <dd><a class="crm-name" href="{{ $campaign->link() }}" target="_blank" rel="noopener">{{ $campaign->product?->name ?? $campaign->link() }}</a></dd>
              @endif
              <dt>Yaradan</dt>
              <dd>
                {{ $campaign->createdBy?->name ?? '—' }}
                <span class="crm-sub">{{ \App\Support\Crm\Calendar::dateTime($campaign->created_at) }}</span>
              </dd>
              @if ($campaign->activated_at)
                <dt>Aktivləşdirən</dt>
                <dd>
                  {{ $campaign->activatedBy?->name ?? '—' }}
                  <span class="crm-sub">{{ \App\Support\Crm\Calendar::dateTime($campaign->activated_at) }}</span>
                </dd>
              @endif
            </dl>
          </div>
        </section>

        <section class="crm-panel">
          <div class="crm-panel-hd"><span class="crm-panel-title">Göndəriş tarixçəsi</span></div>
          @if ($runs->isEmpty())
            <div class="crm-empty">Hələ göndəriş olmayıb. Kampaniya aktiv olanda bayramın növbəti tarixi üçün icra planlanır.</div>
          @else
            <div class="crm-panel-body flush crm-table-scroll">
              <table class="crm-table">
                <thead>
                  <tr>
                    <th>Bayram tarixi</th>
                    <th>Göndəriş</th>
                    <th>Status</th>
                    <th class="hide-sm">Nəticə</th>
                  </tr>
                </thead>
                <tbody>
                  @foreach ($runs as $run)
                    <tr>
                      <td><a class="crm-name" href="{{ route('admin.campaigns.runs.show', [$campaign, $run]) }}">{{ \App\Support\Crm\Calendar::date($run->holidayDay()) }}</a></td>
                      <td>{{ \App\Support\Crm\Calendar::dateTime($run->scheduled_at) }}</td>
                      <td>
                        <span class="crm-chip {{ $run->status->tone() }}">{{ $run->status->label() }}</span>
                        @if ($run->pause_reason)
                          <span class="crm-sub">{{ $run->pauseReasonLabel() }}</span>
                        @elseif ($run->cancel_reason)
                          <span class="crm-sub">{{ $run->cancelReasonLabel() }}</span>
                        @endif
                      </td>
                      <td class="hide-sm">
                        @if ($run->eligible_count === null && $run->counts === null)
                          <span class="crm-sub">—</span>
                        @else
                          {{ $run->acceptedCount() }} göndərildi
                          @if ($run->pendingCount() > 0) · {{ $run->pendingCount() }} növbədə @endif
                          @if ($run->count(\App\Enums\MessageStatus::Failed) > 0) · {{ $run->count(\App\Enums\MessageStatus::Failed) }} uğursuz @endif
                        @endif
                      </td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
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

      <div class="crm-col">
        <section class="crm-panel">
          <div class="crm-panel-hd"><span class="crm-panel-title">Önizləmə</span><span class="crm-sub">nümunə dəyərlərlə</span></div>
          @if ($preview === null)
            <div class="crm-empty">Şablon seçilməyib.</div>
          @else
            <div class="crm-panel-body">
              <div class="wa-preview">
                @if ($campaign->imageUrl())
                  <img class="wa-image" src="{{ $campaign->imageUrl() }}" alt="">
                @endif
                <div class="wa-body">{{ $preview }}</div>
              </div>
            </div>
          @endif
        </section>

        @if ($canSend && ! $campaign->trashed() && $campaign->template)
          <section class="crm-panel">
            <div class="crm-panel-hd"><span class="crm-panel-title">Test mesajı</span></div>
            @if (! $settings->isReady())
              <div class="crm-empty">İnteqrasiya aktiv olandan sonra test mesajı göndərilə bilər.</div>
            @elseif ($testNumbers === [])
              <div class="crm-empty">Test nömrəsi yoxdur: <a class="crm-name" href="{{ route('admin.whatsapp.edit') }}">İnteqrasiya</a> səhifəsində yazın.</div>
            @else
              <form class="crm-consent-form" method="POST" action="{{ route('admin.campaigns.test', $campaign) }}">
                @csrf
                <input type="hidden" name="template_id" value="{{ $campaign->message_template_id }}">
                <select class="settings-input" name="to" aria-label="Test nömrəsi" required>
                  @foreach ($testNumbers as $number)
                    <option value="{{ $number->e164() }}">{{ $number->formatted() }}</option>
                  @endforeach
                </select>
                <span class="hint">Yalnız test nömrəsinə gedir və statistikaya düşmür.</span>
                <div><button class="tb-btn" type="submit"><i class="ti ti-send"></i>Göndər</button></div>
              </form>
            @endif
          </section>
        @endif

        @if ($openRun && $canSend && ! $campaign->trashed())
          <section class="crm-panel">
            <div class="crm-panel-hd"><span class="crm-panel-title">Cari icra</span></div>
            <div class="crm-panel-body crm-stack">
              <div>
                <span class="crm-chip {{ $openRun->status->tone() }}">{{ $openRun->status->label() }}</span>
                <span class="crm-sub">{{ \App\Support\Crm\Calendar::date($openRun->holidayDay()) }} · {{ \App\Support\Crm\Calendar::dateTime($openRun->scheduled_at) }}</span>
              </div>
              <a class="tb-btn" href="{{ route('admin.campaigns.runs.show', [$campaign, $openRun]) }}"><i class="ti ti-list-details"></i>İcraya bax</a>
            </div>
          </section>
        @endif

        @if ($canSend && ! $campaign->trashed())
          <form method="POST" action="{{ route('admin.campaigns.destroy', $campaign) }}" onsubmit="return confirm('Kampaniya silinsin? Gözləyən göndərişlər ləğv olunacaq, tarixçə arxivdə qalacaq.')">
            @csrf
            @method('DELETE')
            <button class="crm-link-btn crm-danger" type="submit"><i class="ti ti-trash"></i> Kampaniyanı sil</button>
          </form>
        @endif
      </div>
    </div>
  </div>
@endsection
