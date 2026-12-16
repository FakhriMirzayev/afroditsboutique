@extends('admin.shell', ['active' => 'campaigns'])

@section('title', $campaign->exists ? 'Kampaniyanı düzəlt' : 'Yeni kampaniya')

@section('page')
  @php
    $audience = old('audience_type', $campaign->audience_type?->value ?? 'all_marketing');
    $filters = is_array($campaign->audience_filters) ? $campaign->audience_filters : [];
    $config = ['templates' => $templateData];
  @endphp

  <div class="crm-page">
    <a class="crm-back" href="{{ $campaign->exists ? route('admin.campaigns.show', $campaign) : route('admin.campaigns.index') }}"><i class="ti ti-arrow-left"></i>{{ $campaign->exists ? $campaign->name : 'Bayram kampaniyaları' }}</a>

    <div class="crm-hd">
      <div>
        <h1 class="page-title">{{ $campaign->exists ? 'Kampaniyanı düzəlt' : 'Yeni kampaniya' }}</h1>
        <p class="page-sub">
          @if ($campaign->exists && $campaign->isActive())
            Kampaniya aktivdir: dəyişiklik növbəti göndərişə aid olur; başlamış göndəriş öz şablonu ilə davam edir.
          @else
            Kampaniya qaralama kimi yadda saxlanılır və heç nə göndərmir — göndəriş yalnız aktivləşdiriləndən sonra planlanır.
          @endif
        </p>
      </div>
    </div>

    @if ($holidays->isEmpty())
      <div class="crm-flash warn" role="status">
        <i class="ti ti-alert-triangle"></i>
        <span>Əvvəlcə bayram əlavə edin: <a class="crm-name" href="{{ route('admin.holidays.index') }}">Bayramlar</a>.</span>
      </div>
    @endif

    <form class="crm-form" id="campaign-form" method="POST" enctype="multipart/form-data"
      action="{{ $campaign->exists ? route('admin.campaigns.update', $campaign) : route('admin.campaigns.store') }}"
      data-config="{{ json_encode($config) }}">
      @csrf
      @if ($campaign->exists)
        @method('PUT')
      @endif

      <section class="crm-panel">
        <div class="crm-panel-hd"><span class="crm-panel-title">Kampaniya</span></div>
        <div class="crm-panel-body">
          <div class="crm-field wide">
            <label for="c-name">Ad <span class="crm-sub-inline">— yalnız paneldə görünür</span></label>
            <input class="settings-input" id="c-name" name="name" maxlength="150" required value="{{ old('name', $campaign->name) }}">
            @error('name') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field wide">
            <label for="c-holiday">Bayram</label>
            <select class="settings-input" id="c-holiday" name="holiday_id" required>
              <option value="">Seçin</option>
              @foreach ($holidays as $holiday)
                <option value="{{ $holiday->id }}" @selected((int) old('holiday_id', $campaign->holiday_id) === $holiday->id)>{{ $holiday->name }}{{ $holiday->is_active ? '' : ' (deaktiv)' }}</option>
              @endforeach
            </select>
            @error('holiday_id') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field wide">
            <label for="c-template">WhatsApp şablonu</label>
            <select class="settings-input" id="c-template" name="message_template_id">
              <option value="">Hələ seçilməyib</option>
              @foreach ($templates as $template)
                <option value="{{ $template->id }}" @selected((int) old('message_template_id', $campaign->message_template_id) === $template->id)>{{ $template->displayName() }} — {{ $template->status->label() }}</option>
              @endforeach
            </select>
            <span class="hint">
              Mesaj yalnız Meta-nın təsdiqlədiyi şablonla gedir; mətnin sabit hissəsi şablondadır.
              @can('manage_templates')
                <a class="crm-name" href="{{ route('admin.templates.create') }}">Yeni şablon</a>
              @endcan
            </span>
            @error('message_template_id') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field wide">
            <input type="hidden" name="repeats_yearly" value="0">
            <label class="crm-check"><input type="checkbox" name="repeats_yearly" value="1" @checked(old('repeats_yearly', $campaign->repeats_yearly))> Hər il təkrarlansın</label>
            <span class="hint">Söndürülsə, kampaniya yalnız bayramın növbəti tarixi üçün bir dəfə göndərir.</span>
          </div>
        </div>
      </section>

      <section class="crm-panel">
        <div class="crm-panel-hd"><span class="crm-panel-title">Göndəriş vaxtı</span></div>
        <div class="crm-panel-body">
          <div class="crm-field">
            <label for="c-days">Bayramdan neçə gün əvvəl</label>
            <input class="settings-input" id="c-days" name="days_before" type="number" min="0" max="{{ \App\Models\Campaign::MAX_DAYS_BEFORE }}" required value="{{ old('days_before', $campaign->days_before) }}">
            <span class="hint">0 — bayram günü.</span>
            @error('days_before') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field">
            <label for="c-time">Saat (Bakı vaxtı)</label>
            <input class="settings-input" id="c-time" name="send_time" type="time" required value="{{ old('send_time', $campaign->send_time) }}">
            @error('send_time') <span class="err">{{ $message }}</span> @enderror
          </div>
          <p class="crm-sub crm-field wide">Bayram günü bitənə qədər göndərilməyən mesaj «vaxtı keçib» olur — bayramdan sonra təbrik getmir.</p>
        </div>
      </section>

      <section class="crm-panel">
        <div class="crm-panel-hd"><span class="crm-panel-title">Mesaj</span></div>
        <div class="crm-panel-body">
          <div class="crm-field wide" data-template-only>
            <span class="label">Şablonun mətni</span>
            <div class="wa-preview"><div class="wa-body" data-template-body></div></div>
          </div>
          <p class="crm-sub crm-field wide" data-no-template>Şablon seçiləndə onun mətni və kampaniyanın dolduracağı hissələr burada görünəcək.</p>
          @for ($number = 1; $number <= \App\Http\Requests\Admin\Messaging\TemplateRequest::MAX_VARIABLES; $number++)
            @php
              $placeholder = str_repeat('{', 2) . $number . str_repeat('}', 2);
            @endphp
            <div class="crm-field wide" data-text-var="{{ $number }}" hidden>
              <label for="c-var-{{ $number }}">Kampaniyanın mətni — {{ $placeholder }}</label>
              <input class="settings-input" id="c-var-{{ $number }}" name="variables[{{ $number }}]" maxlength="200" value="{{ old("variables.$number", $campaign->variableValue($number)) }}">
              @error("variables.$number") <span class="err">{{ $message }}</span> @enderror
            </div>
          @endfor
          <div class="crm-field">
            <label for="c-product">Məhsul</label>
            <select class="settings-input" id="c-product" name="product_id">
              <option value="">Seçilməyib</option>
              @foreach ($products as $product)
                <option value="{{ $product->id }}" @selected((int) old('product_id', $campaign->product_id) === $product->id)>{{ $product->name }}{{ $product->is_active ? '' : ' (satışda deyil)' }}</option>
              @endforeach
            </select>
            @error('product_id') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field">
            <label for="c-link">və ya link</label>
            <input class="settings-input" id="c-link" name="link_url" maxlength="500" type="url" value="{{ old('link_url', $campaign->link_url) }}" placeholder="https://">
            @error('link_url') <span class="err">{{ $message }}</span> @enderror
          </div>
          <p class="crm-sub crm-field wide" data-link-hint hidden></p>
          <div class="crm-field wide" data-image-field @if (! $campaign->image_path) hidden @endif>
            <label for="c-image">Şəkil <span class="crm-sub-inline">— şablonun şəkil başlığı üçün</span></label>
            <input id="c-image" name="image" type="file" accept="image/jpeg,image/png">
            @if ($campaign->image_path)
              <img class="crm-thumb" src="{{ $campaign->imageUrl() }}" alt="">
              <input type="hidden" name="remove_image" value="0">
              <label class="crm-check"><input type="checkbox" name="remove_image" value="1"> Şəkli sil</label>
            @endif
            <span class="hint">JPG və ya PNG, 5 MB-a qədər. Göndərişdə bir dəfə WhatsApp-a yüklənir.</span>
            @error('image') <span class="err">{{ $message }}</span> @enderror
          </div>
        </div>
      </section>

      <section class="crm-panel">
        <div class="crm-panel-hd"><span class="crm-panel-title">Auditoriya</span></div>
        <div class="crm-panel-body">
          <div class="crm-field wide">
            @foreach ($audiences as $type)
              <label class="crm-check"><input type="radio" name="audience_type" value="{{ $type->value }}" @checked($audience === $type->value)> {{ $type->label() }}</label>
            @endforeach
            @error('audience_type') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field" data-audience="ordered_between">
            <label for="c-from">Sifariş tarixi — başlanğıc</label>
            <input class="settings-input" id="c-from" type="date" name="filters[from]" value="{{ old('filters.from', $filters['from'] ?? null) }}">
            @error('filters.from') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field" data-audience="ordered_between">
            <label for="c-to">son</label>
            <input class="settings-input" id="c-to" type="date" name="filters[to]" value="{{ old('filters.to', $filters['to'] ?? null) }}">
            @error('filters.to') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field" data-audience="ordered_for_holiday">
            <label for="c-filter-holiday">Hansı bayram üçün</label>
            <select class="settings-input" id="c-filter-holiday" name="filters[holiday_id]">
              <option value="">Kampaniyanın bayramı</option>
              @foreach ($holidays as $holiday)
                <option value="{{ $holiday->id }}" @selected((int) old('filters.holiday_id', $filters['holiday_id'] ?? null) === $holiday->id)>{{ $holiday->name }}</option>
              @endforeach
            </select>
          </div>
          <div class="crm-field" data-audience="ordered_for_holiday">
            <label for="c-window">Bayramdan neçə gün əvvələdək çatdırılma</label>
            <input class="settings-input" id="c-window" type="number" min="0" max="14" name="filters[window_days]" value="{{ old('filters.window_days', $filters['window_days'] ?? config('messaging.campaigns.holiday_order_window_days')) }}">
            @error('filters.window_days') <span class="err">{{ $message }}</span> @enderror
          </div>
          <p class="crm-sub crm-field wide" data-audience="ordered_for_holiday">Keçmiş illərdə bayram günü və ya ondan bu qədər gün əvvəl çatdırılan (ləğv edilməmiş) sifarişi olan müştərilər.</p>
          <p class="crm-sub crm-field wide" data-audience="selected">Müştəriləri kampaniyanı yadda saxladıqdan sonra seçəcəksiniz.</p>
          <p class="hint crm-field wide">Hər auditoriyadan yalnız kampaniya razılığı olan, bloklanmamış və WhatsApp nömrəsi olan müştərilər mesaj alır. Çox sifarişi olan müştəriyə də bir mesaj gedir.</p>
        </div>
        <div class="crm-form-actions">
          <a class="tb-btn" href="{{ $campaign->exists ? route('admin.campaigns.show', $campaign) : route('admin.campaigns.index') }}">Ləğv et</a>
          <button class="tb-btn tb-btn-p" type="submit"><i class="ti ti-check"></i>Yadda saxla</button>
        </div>
      </section>
    </form>
  </div>
@endsection

@push('scripts')
  <script src="{{ asset('js/admin/campaigns.js') }}?v={{ filemtime(public_path('js/admin/campaigns.js')) }}"></script>
@endpush
