@extends('admin.shell', ['active' => 'whatsapp'])

@section('title', 'WhatsApp inteqrasiyası')

@section('page')
  @php
    $state = $settings->state();
    $quality = [
      'GREEN' => 'Yaxşı',
      'YELLOW' => 'Orta',
      'RED' => 'Aşağı',
      'UNKNOWN' => 'Bilinmir',
    ];
    $tokenHint = $settings->secretHint('access_token');
    $secretHint = $settings->secretHint('app_secret');
    $verifyHint = $settings->secretHint('verify_token');
    $testNumbers = $settings->testNumbers();
  @endphp

  <div class="crm-page">
    <div class="crm-hd">
      <div>
        <h1 class="page-title">WhatsApp inteqrasiyası</h1>
        <p class="page-sub">Rəsmi WhatsApp Business Platform (Cloud API). Məlumatlar şifrələnmiş saxlanılır və brauzerə göndərilmir.</p>
      </div>
      <span class="crm-chip crm-chip-lg {{ $settings->stateTone() }}">{{ $settings->stateLabel() }}</span>
    </div>

    @if ($newVerifyToken)
      <div class="crm-flash warn" role="status">
        <i class="ti ti-key"></i>
        <div>
          Yeni verify token — Meta tətbiqinin webhook ayarına indi köçürün, bu səhifədən çıxandan sonra bir daha göstərilməyəcək:
          <input class="settings-input crm-code-input" value="{{ $newVerifyToken }}" readonly aria-label="Verify token" onclick="this.select()">
        </div>
      </div>
    @endif

    @if ($state === 'unreadable')
      <div class="crm-flash err" role="alert">
        <i class="ti ti-alert-triangle"></i>
        <span>Saxlanmış token və ya App Secret oxunmur (APP_KEY dəyişib). Onları yenidən daxil edin və bağlantını yoxlayın.</span>
      </div>
    @endif

    @if ($heartbeatStale)
      <div class="crm-flash warn" role="status">
        <i class="ti ti-clock-exclamation"></i>
        <span>
          Cron işləmir: {{ $heartbeat ? 'son dəfə ' . \App\Support\Crm\Calendar::dateTime($heartbeat) : 'hələ bir dəfə də işləməyib' }}.
          Planlaşdırılmış göndərişlər cron olmadan getmir — README-dəki cron sətrini hostinqə əlavə edin.
        </span>
      </div>
    @endif

    <div class="crm-360">
      {{-- ── Left: state, actions, test, webhook ───────────────────────── --}}
      <div class="crm-col">
        <section class="crm-panel">
          <div class="crm-panel-hd"><span class="crm-panel-title">Vəziyyət</span></div>
          <div class="crm-panel-body">
            <dl class="crm-kv">
              <dt>Nömrə</dt>
              <dd>
                @if ($settings->display_phone_number)
                  {{ $settings->display_phone_number }}
                  @if ($settings->verified_name)
                    <span class="crm-sub">{{ $settings->verified_name }}</span>
                  @endif
                @else
                  —
                @endif
              </dd>
              <dt>Keyfiyyət</dt>
              <dd>{{ $settings->quality_rating ? ($quality[strtoupper($settings->quality_rating)] ?? $settings->quality_rating) : '—' }}</dd>
              <dt>Son yoxlama</dt>
              <dd>
                @if ($settings->last_checked_at)
                  {{ \App\Support\Crm\Calendar::dateTime($settings->last_checked_at) }} ·
                  {{ $settings->last_check_ok ? 'uğurlu' : 'xəta' }}
                  @if ($settings->last_check_error)
                    <span class="crm-sub crm-error-text">{{ $settings->last_check_error }}</span>
                  @endif
                @else
                  —
                @endif
              </dd>
              @if ($settings->suspended_at)
                <dt>Dayandırılıb</dt>
                <dd class="crm-error-text">
                  {{ \App\Support\Crm\Calendar::dateTime($settings->suspended_at) }}
                  <span class="crm-sub">{{ $settings->suspended_reason }}</span>
                </dd>
              @endif
              <dt>Son cron</dt>
              <dd>{{ $heartbeat ? \App\Support\Crm\Calendar::dateTime($heartbeat) : '—' }}</dd>
              <dt>Növbədə</dt>
              <dd>{{ $queued }} mesaj</dd>
              <dt>24 saatda</dt>
              <dd>
                {{ $sentToday }} alıcı
                @if ($settings->daily_limit > 0)
                  <span class="crm-sub">limit: {{ $settings->daily_limit }}</span>
                @endif
              </dd>
              @if ($failedJobs > 0)
                <dt>Uğursuz job</dt>
                <dd>{{ $failedJobs }}</dd>
              @endif
            </dl>
          </div>
          <div class="crm-form-actions crm-actions-left">
            <form method="POST" action="{{ route('admin.whatsapp.check') }}">
              @csrf
              <button class="tb-btn" type="submit" @disabled(! $settings->hasCredentials())><i class="ti ti-plug-connected"></i>Bağlantını yoxla</button>
            </form>
            <form method="POST" action="{{ route('admin.whatsapp.toggle') }}">
              @csrf
              @if ($settings->is_enabled)
                <input type="hidden" name="enable" value="0">
                <button class="tb-btn" type="submit" onclick="return confirm('Göndəriş söndürülsün? Növbədəki mesajlar gözləyəcək.')"><i class="ti ti-player-pause"></i>Göndərişi söndür</button>
              @else
                <input type="hidden" name="enable" value="1">
                <button class="tb-btn tb-btn-p" type="submit" @disabled(! $settings->hasCredentials() || $settings->last_check_ok !== true)><i class="ti ti-player-play"></i>Göndərişi aktiv et</button>
              @endif
            </form>
          </div>
        </section>

        <section class="crm-panel" id="test">
          <div class="crm-panel-hd"><span class="crm-panel-title">Test mesajı</span></div>
          @if (! $settings->isReady())
            <div class="crm-empty">Test mesajı inteqrasiya aktiv olandan sonra göndərilə bilər.</div>
          @elseif ($testNumbers === [])
            <div class="crm-empty">Əvvəlcə sağdakı formada test nömrəsi yazın (məs. öz nömrəniz).</div>
          @elseif ($templates->isEmpty())
            <div class="crm-empty">Təsdiqlənmiş şablon yoxdur. <a class="crm-name" href="{{ route('admin.templates.index') }}">Şablonlar</a></div>
          @else
            <form class="crm-consent-form crm-flat-form" method="POST" action="{{ route('admin.whatsapp.test') }}">
              @csrf
              <select class="settings-input" name="to" aria-label="Test nömrəsi" required>
                @foreach ($testNumbers as $number)
                  <option value="{{ $number->e164() }}">{{ $number->formatted() }}</option>
                @endforeach
              </select>
              <select class="settings-input" name="template_id" aria-label="Şablon" required>
                @foreach ($templates as $template)
                  <option value="{{ $template->id }}">{{ $template->displayName() }} — {{ $template->purpose?->label() }}</option>
                @endforeach
              </select>
              <span class="hint">Dəyişənlər şablondakı nümunə dəyərlərlə doldurulur. Test mesajı statistikaya düşmür.</span>
              <div><button class="tb-btn" type="submit"><i class="ti ti-send"></i>Göndər</button></div>
            </form>
          @endif
          @if ($tests->isNotEmpty())
            <div class="crm-panel-body flush crm-table-scroll">
              @include('admin.messages.partials.table', ['messages' => $tests, 'canSeeContact' => true, 'showCustomer' => true])
            </div>
          @endif
        </section>

        <section class="crm-panel">
          <div class="crm-panel-hd"><span class="crm-panel-title">Webhook</span></div>
          <div class="crm-panel-body crm-stack">
            <div class="crm-field">
              <label for="w-url">Callback URL</label>
              <input class="settings-input crm-code-input" id="w-url" value="{{ $webhookUrl }}" readonly onclick="this.select()">
            </div>
            <div class="crm-field">
              <span class="label">Verify token</span>
              <span>{{ $verifyHint ?? 'Yaradılmayıb' }}</span>
            </div>
            <form method="POST" action="{{ route('admin.whatsapp.verify-token') }}" @if ($verifyHint) onsubmit="return confirm('Yeni token yaradılsın? Köhnəsi işləməyəcək — Meta-da da dəyişməlisiniz.')" @endif>
              @csrf
              <button class="tb-btn" type="submit"><i class="ti ti-key"></i>{{ $verifyHint ? 'Yeni verify token' : 'Verify token yarat' }}</button>
            </form>
            <span class="hint">Meta tətbiqində bu sahələrə abunə olun: <b>messages</b>, <b>user_preferences</b>, <b>message_template_status_update</b>. Hər sorğunun imzası App Secret ilə yoxlanılır.</span>
          </div>
        </section>
      </div>

      {{-- ── Right: credentials and limits ─────────────────────────────── --}}
      <div class="crm-col">
        <form class="crm-form crm-form-wide" method="POST" action="{{ route('admin.whatsapp.update') }}" autocomplete="off">
          @csrf
          @method('PUT')

          <section class="crm-panel">
            <div class="crm-panel-hd"><span class="crm-panel-title">Meta məlumatları</span></div>
            <div class="crm-panel-body">
              <div class="crm-field">
                <label for="w-phone">Phone number ID</label>
                <input class="settings-input" id="w-phone" name="phone_number_id" inputmode="numeric" maxlength="40" value="{{ old('phone_number_id', $settings->phone_number_id) }}">
                @error('phone_number_id') <span class="err">{{ $message }}</span> @enderror
              </div>
              <div class="crm-field">
                <label for="w-waba">WhatsApp Business Account ID</label>
                <input class="settings-input" id="w-waba" name="waba_id" inputmode="numeric" maxlength="40" value="{{ old('waba_id', $settings->waba_id) }}">
                @error('waba_id') <span class="err">{{ $message }}</span> @enderror
              </div>
              <div class="crm-field wide">
                <label for="w-token">Access token <span class="crm-sub-inline">— System User-in daimi tokeni</span></label>
                <input class="settings-input" id="w-token" name="access_token" type="password" autocomplete="new-password" placeholder="{{ $tokenHint ? $tokenHint . ' — dəyişmək üçün yenisini yazın' : 'Yapışdırın' }}">
                @error('access_token') <span class="err">{{ $message }}</span> @enderror
              </div>
              <div class="crm-field">
                <label for="w-secret">App Secret</label>
                <input class="settings-input" id="w-secret" name="app_secret" type="password" autocomplete="new-password" placeholder="{{ $secretHint ? $secretHint . ' — dəyişmək üçün yenisini yazın' : 'Yapışdırın' }}">
                @error('app_secret') <span class="err">{{ $message }}</span> @enderror
              </div>
              <div class="crm-field">
                <label for="w-app">App ID <span class="crm-sub-inline">— şəkilli şablon üçün</span></label>
                <input class="settings-input" id="w-app" name="app_id" inputmode="numeric" maxlength="40" value="{{ old('app_id', $settings->app_id) }}">
                @error('app_id') <span class="err">{{ $message }}</span> @enderror
              </div>
              <div class="crm-field">
                <label for="w-version">Graph API versiyası</label>
                <input class="settings-input" id="w-version" name="api_version" maxlength="10" value="{{ old('api_version', $settings->api_version) }}" placeholder="{{ config('messaging.whatsapp.api_version') }}">
                @error('api_version') <span class="err">{{ $message }}</span> @enderror
              </div>
            </div>
          </section>

          <section class="crm-panel">
            <div class="crm-panel-hd"><span class="crm-panel-title">Limitlər</span></div>
            <div class="crm-panel-body">
              <div class="crm-field">
                <label for="w-rate">Dəqiqədə ən çox mesaj</label>
                <input class="settings-input" id="w-rate" name="rate_per_minute" type="number" min="1" max="1000" required value="{{ old('rate_per_minute', $settings->rate_per_minute) }}">
                @error('rate_per_minute') <span class="err">{{ $message }}</span> @enderror
              </div>
              <div class="crm-field">
                <label for="w-daily">24 saatda ən çox alıcı</label>
                <input class="settings-input" id="w-daily" name="daily_limit" type="number" min="0" required value="{{ old('daily_limit', $settings->daily_limit) }}">
                <span class="hint">Meta-nın sizin hesaba verdiyi limit (yeni hesab: 250). 0 — tətbiq öz limitini qoymur.</span>
                @error('daily_limit') <span class="err">{{ $message }}</span> @enderror
              </div>
              <div class="crm-field wide">
                <label for="w-gap">Tezlik limiti, gün</label>
                <input class="settings-input" id="w-gap" name="marketing_gap_days" type="number" min="0" max="30" required value="{{ old('marketing_gap_days', $settings->marketing_gap_days) }}">
                <span class="hint">Bir müştəriyə bütün kampaniyalar üzrə bu qədər gündə ən çox bir marketinq mesajı. Xatırlatmalara aid deyil.</span>
                @error('marketing_gap_days') <span class="err">{{ $message }}</span> @enderror
              </div>
            </div>
          </section>

          <section class="crm-panel">
            <div class="crm-panel-hd"><span class="crm-panel-title">Test nömrələri</span></div>
            <div class="crm-panel-body">
              <div class="crm-field wide">
                <label for="w-tests">Hər sətirdə bir nömrə</label>
                <textarea class="settings-input" id="w-tests" name="test_numbers" rows="3" maxlength="1000" placeholder="+994 __ ___ __ __">{{ old('test_numbers', implode("\n", array_map(fn ($number) => $number->formatted(), $testNumbers))) }}</textarea>
                <span class="hint">Test mesajı yalnız bu nömrələrə gedir (məs. sahibkarın öz nömrəsi).</span>
                @error('test_numbers') <span class="err">{{ $message }}</span> @enderror
              </div>
            </div>
            <div class="crm-form-actions">
              @if ($settings->updated_at)
                <span class="crm-sub crm-last-change">
                  Son dəyişiklik: {{ \App\Support\Crm\Calendar::dateTime($settings->updated_at) }}@if ($settings->updatedBy), {{ $settings->updatedBy->name }}@endif
                </span>
              @endif
              <button class="tb-btn tb-btn-p" type="submit"><i class="ti ti-check"></i>Yadda saxla</button>
            </div>
          </section>
        </form>

        <section class="crm-panel">
          <div class="crm-panel-hd"><span class="crm-panel-title">Necə qoşulmaq olar</span></div>
          <ol class="crm-steps">
            <li>business.facebook.com-da biznes portfeli, WhatsApp Business hesabı və ayrıca telefon nömrəsi; biznesin təsdiqi və ödəniş üsulu.</li>
            <li>developers.facebook.com-da WhatsApp məhsulu olan tətbiq: App ID və App Secret buradadır.</li>
            <li>Business Manager → System User: <b>whatsapp_business_messaging</b> və <b>whatsapp_business_management</b> icazəli daimi token.</li>
            <li>Phone number ID, WABA ID, token və App Secret-i bu formaya yazın, «Bağlantını yoxla».</li>
            <li>Webhook: yuxarıdakı URL və verify token Meta tətbiqinə; üç sahəyə abunə.</li>
            <li>Şablonları təsdiqə göndərin, öz nömrənizə test mesajı, sonra «Göndərişi aktiv et».</li>
          </ol>
        </section>

        @if ($settings->exists && $state !== 'not_configured')
          <form method="POST" action="{{ route('admin.whatsapp.disconnect') }}" onsubmit="return confirm('İnteqrasiya ayrılsın? Token, App Secret və digər məlumatlar silinəcək, göndəriş dayanacaq.')">
            @csrf
            <button class="crm-link-btn crm-danger" type="submit"><i class="ti ti-plug-x"></i> İnteqrasiyanı ayır</button>
          </form>
        @endif
      </div>
    </div>
  </div>
@endsection
