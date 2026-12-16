@extends('admin.shell', ['active' => 'templates'])

@section('title', $template->exists ? 'Şablon: ' . $template->name : 'Yeni şablon')

@section('page')
  @php
    $editable = ! $template->exists || $template->isEditable();
    $purposeValue = old('purpose', $template->purpose?->value ?? 'campaign');
    $headerValue = old('header_type', $template->header_type?->value ?? 'none');
    $bodyValue = (string) old('body', $template->body);
    $urlButton = $template->urlButton();
    $optOut = $template->optOutButton();
    $urlExample = collect($template->buttonList())->firstWhere('type', 'url')['example'] ?? null;
    $usedNumbers = \App\Models\MessageTemplate::variablesIn($bodyValue);
    $previewData = [
      'sources' => $sources,
      'editable' => $editable,
    ];
  @endphp

  <div class="crm-page">
    <a class="crm-back" href="{{ route('admin.templates.index') }}"><i class="ti ti-arrow-left"></i>Şablonlar</a>

    <div class="crm-hd">
      <div>
        <h1 class="page-title">{{ $template->exists ? $template->name : 'Yeni şablon' }}</h1>
        <p class="page-sub">
          @if ($template->exists)
            <span class="crm-chip {{ $template->status->tone() }}">{{ $template->status->label() }}</span>
            @if ($template->submitted_at)
              · Meta-ya göndərilib: {{ \App\Support\Crm\Calendar::dateTime($template->submitted_at) }}
            @endif
          @else
            Qaralama kimi yadda saxlanılır, sonra Meta-ya təsdiqə göndərilir.
          @endif
        </p>
      </div>
      @if ($template->exists && $editable)
        <div class="crm-hd-actions">
          <form method="POST" action="{{ route('admin.templates.submit', $template) }}">
            @csrf
            <button class="tb-btn tb-btn-p" type="submit" @disabled(! $canReachMeta)><i class="ti ti-send"></i>Meta-ya göndər</button>
          </form>
        </div>
      @endif
    </div>

    @if ($template->rejection_reason)
      <div class="crm-flash err" role="status">
        <i class="ti ti-alert-triangle"></i>
        <span>Meta-nın qeydi: {{ $template->rejection_reason }}</span>
      </div>
    @endif

    @if (! $editable)
      <div class="crm-flash info" role="status">
        <i class="ti ti-lock"></i>
        <span>Bu şablon Meta-dadır — mətni dəyişmir. Burada yalnız təyinatı və dəyişənlərin mənbəyini dəyişmək olar. Yeni mətn üçün yeni şablon yaradın.</span>
      </div>
    @endif

    <div class="crm-360 crm-360-reverse">
      <form class="crm-form crm-form-wide" id="template-form" method="POST" enctype="multipart/form-data"
        action="{{ $template->exists ? route('admin.templates.update', $template) : route('admin.templates.store') }}"
        data-config="{{ json_encode($previewData) }}">
        @csrf
        @if ($template->exists)
          @method('PUT')
        @endif

        <section class="crm-panel">
          <div class="crm-panel-hd"><span class="crm-panel-title">Şablon</span></div>
          <div class="crm-panel-body">
            <div class="crm-field">
              <label for="t-name">Ad</label>
              <input class="settings-input" id="t-name" name="name" maxlength="100" value="{{ old('name', $template->name) }}" placeholder="bayram_8_mart" @disabled(! $editable) required>
              <span class="hint">Kiçik latın hərfləri, rəqəm və «_».</span>
              @error('name') <span class="err">{{ $message }}</span> @enderror
            </div>
            <div class="crm-field">
              <label for="t-language">Dil</label>
              <select class="settings-input" id="t-language" name="language" @disabled(! $editable)>
                @foreach ($languages as $code => $label)
                  <option value="{{ $code }}" @selected(old('language', $template->language) === $code)>{{ $label }}</option>
                @endforeach
                @if ($template->language && ! array_key_exists($template->language, $languages))
                  <option value="{{ $template->language }}" selected>{{ $template->language }}</option>
                @endif
              </select>
              @error('language') <span class="err">{{ $message }}</span> @enderror
            </div>
            <div class="crm-field">
              <label for="t-purpose">Təyinat</label>
              <select class="settings-input" id="t-purpose" name="purpose">
                @foreach ($purposes as $purpose)
                  <option value="{{ $purpose->value }}" @selected($purposeValue === $purpose->value)>{{ $purpose->label() }}</option>
                @endforeach
              </select>
              <span class="hint">Kampaniya mesajı marketinq razılığı, xatırlatma — xatırlatma razılığı tələb edir.</span>
              @error('purpose') <span class="err">{{ $message }}</span> @enderror
            </div>
            <div class="crm-field">
              <label for="t-category">Meta kateqoriyası</label>
              <select class="settings-input" id="t-category" name="category" @disabled(! $editable)>
                @foreach ($categories as $category)
                  <option value="{{ $category->value }}" @selected(old('category', $template->category?->value) === $category->value)>{{ $category->label() }}</option>
                @endforeach
              </select>
              <span class="hint">Təbrik və təkliflər marketinqdir; Meta kateqoriyanı özü də dəyişə bilər.</span>
              @error('category') <span class="err">{{ $message }}</span> @enderror
            </div>
          </div>
        </section>

        <section class="crm-panel">
          <div class="crm-panel-hd"><span class="crm-panel-title">Mətn</span></div>
          <div class="crm-panel-body">
            <div class="crm-field">
              <label for="t-header">Başlıq</label>
              <select class="settings-input" id="t-header" name="header_type" @disabled(! $editable)>
                @foreach ($headers as $header)
                  <option value="{{ $header->value }}" @selected($headerValue === $header->value)>{{ $header->label() }}</option>
                @endforeach
              </select>
              @error('header_type') <span class="err">{{ $message }}</span> @enderror
            </div>
            <div class="crm-field" data-header="text">
              <label for="t-header-text">Başlıq mətni</label>
              <input class="settings-input" id="t-header-text" name="header_text" maxlength="60" value="{{ old('header_text', $template->header_text) }}" @disabled(! $editable)>
              @error('header_text') <span class="err">{{ $message }}</span> @enderror
            </div>
            <div class="crm-field" data-header="image">
              <label for="t-header-image">Nümunə şəkil <span class="crm-sub-inline">— Meta yoxlaması üçün</span></label>
              @if ($editable)
                <input id="t-header-image" name="header_image" type="file" accept="image/jpeg,image/png">
              @endif
              @if ($template->headerExampleUrl())
                <img class="crm-thumb" src="{{ $template->headerExampleUrl() }}" alt="">
              @endif
              <span class="hint">JPG və ya PNG, 5 MB-a qədər. Hər kampaniya göndərişdə öz şəklini istifadə edir.</span>
              @error('header_image') <span class="err">{{ $message }}</span> @enderror
            </div>
            <div class="crm-field wide">
              <label for="t-body">Mətn</label>
              <textarea class="settings-input" id="t-body" name="body" rows="6" maxlength="1024" @disabled(! $editable) required placeholder="Salam @{{1}}! @{{2}} münasibətilə ...">{{ $bodyValue }}</textarea>
              <span class="hint">Dəyişənlər: @{{1}}, @{{2}} ... ardıcıl. Mətn dəyişənlə başlaya və ya bitə bilməz.</span>
              @error('body') <span class="err">{{ $message }}</span> @enderror
            </div>
            <div class="crm-field wide">
              <label for="t-footer">Alt yazı <span class="crm-sub-inline">— istəyə bağlı</span></label>
              <input class="settings-input" id="t-footer" name="footer" maxlength="60" value="{{ old('footer', $template->footer) }}" @disabled(! $editable)>
              @error('footer') <span class="err">{{ $message }}</span> @enderror
            </div>
          </div>
        </section>

        <section class="crm-panel">
          <div class="crm-panel-hd"><span class="crm-panel-title">Dəyişənlər</span></div>
          <div class="crm-panel-body crm-stack" id="var-rows">
            <p class="crm-sub crm-var-empty" @if ($usedNumbers !== []) hidden @endif>Mətndə dəyişən yoxdur.</p>
            @for ($number = 1; $number <= \App\Http\Requests\Admin\Messaging\TemplateRequest::MAX_VARIABLES; $number++)
              @php
                $variable = $template->variable($number);
                $selected = old("variables.$number.source", $variable['source']);
                $placeholder = str_repeat('{', 2) . $number . str_repeat('}', 2);
              @endphp
              <div class="crm-var-row" data-var="{{ $number }}" @if (! in_array($number, $usedNumbers, true)) hidden @endif>
                <span class="crm-var-no">{{ $placeholder }}</span>
                <div class="crm-field">
                  <label for="v{{ $number }}-source">Dəyər haradan gəlir</label>
                  <select class="settings-input" id="v{{ $number }}-source" name="variables[{{ $number }}][source]">
                    <option value="">Seçin</option>
                    @foreach ($sources as $purposeKey => $options)
                      @foreach ($options as $option)
                        <option value="{{ $option['value'] }}" data-purpose="{{ $purposeKey }}" @selected($selected === $option['value'] && $purposeKey === $purposeValue) @if ($purposeKey !== $purposeValue) hidden disabled @endif>{{ $option['label'] }}</option>
                      @endforeach
                    @endforeach
                  </select>
                  @error("variables.$number.source") <span class="err">{{ $message }}</span> @enderror
                </div>
                <div class="crm-field">
                  <label for="v{{ $number }}-example">Nümunə</label>
                  <input class="settings-input" id="v{{ $number }}-example" name="variables[{{ $number }}][example]" maxlength="100" value="{{ old("variables.$number.example", $variable['example']) }}" @disabled(! $editable)>
                  @error("variables.$number.example") <span class="err">{{ $message }}</span> @enderror
                </div>
                <div class="crm-field">
                  <label for="v{{ $number }}-fallback">Dəyər boş olsa</label>
                  <input class="settings-input" id="v{{ $number }}-fallback" name="variables[{{ $number }}][fallback]" maxlength="100" value="{{ old("variables.$number.fallback", $variable['fallback']) }}" placeholder="məs. «əziz müştərimiz»">
                </div>
              </div>
            @endfor
            <span class="hint">Nümunə Meta-nın yoxlaması və test mesajı üçündür. Real mesajda dəyər müştəridən və ya kampaniyadan gəlir; boş olarsa və ehtiyat mətn yoxdursa, mesaj göndərilmir.</span>
          </div>
        </section>

        <section class="crm-panel">
          <div class="crm-panel-hd"><span class="crm-panel-title">Düymələr</span></div>
          <div class="crm-panel-body">
            <div class="crm-field">
              <label for="t-url-text">Link düyməsi — mətn</label>
              <input class="settings-input" id="t-url-text" name="url_button_text" maxlength="25" value="{{ old('url_button_text', $urlButton['text'] ?? null) }}" placeholder="Məhsula bax" @disabled(! $editable)>
              @error('url_button_text') <span class="err">{{ $message }}</span> @enderror
            </div>
            <div class="crm-field">
              <label for="t-url">Link</label>
              <input class="settings-input" id="t-url" name="url_button_url" maxlength="2000" value="{{ old('url_button_url', $urlButton['url'] ?? null) }}" placeholder="{{ $siteUrl }}@{{1}}" @disabled(! $editable)>
              <span class="hint">Sonu @{{1}} olarsa, hər kampaniya öz məhsulunun linkini qoyur.</span>
              @error('url_button_url') <span class="err">{{ $message }}</span> @enderror
            </div>
            <div class="crm-field wide" data-dynamic-url>
              <label for="t-url-example">Linkin nümunəsi</label>
              <input class="settings-input" id="t-url-example" name="url_button_example" maxlength="2000" value="{{ old('url_button_example', $urlExample) }}" placeholder="{{ $siteUrl }}shop" @disabled(! $editable)>
              @error('url_button_example') <span class="err">{{ $message }}</span> @enderror
            </div>
            <div class="crm-field wide">
              <label for="t-optout">İmtina düyməsi</label>
              <input class="settings-input" id="t-optout" name="opt_out_text" maxlength="25" value="{{ old('opt_out_text', $optOut['text'] ?? null) }}" placeholder="Kampaniyaları dayandır" @disabled(! $editable)>
              <span class="hint">Marketinq şablonunda tövsiyə olunur. Müştəri basanda kampaniya razılığı sübutla geri götürülür və ona kampaniya mesajı getmir.</span>
              @error('opt_out_text') <span class="err">{{ $message }}</span> @enderror
            </div>
          </div>
          <div class="crm-form-actions">
            <a class="tb-btn" href="{{ route('admin.templates.index') }}">Ləğv et</a>
            <button class="tb-btn tb-btn-p" type="submit"><i class="ti ti-check"></i>Yadda saxla</button>
          </div>
        </section>
      </form>

      <div class="crm-col">
        <section class="crm-panel crm-sticky">
          <div class="crm-panel-hd"><span class="crm-panel-title">Önizləmə</span><span class="crm-sub">nümunə dəyərlərlə</span></div>
          <div class="crm-panel-body">
            <div class="wa-preview" id="wa-preview" aria-live="polite">
              <div class="wa-header" data-preview="header"></div>
              <div class="wa-body" data-preview="body"></div>
              <div class="wa-footer" data-preview="footer"></div>
              <div class="wa-buttons" data-preview="buttons"></div>
            </div>
          </div>
        </section>

        @if ($template->exists)
          <section class="crm-panel">
            <div class="crm-panel-hd"><span class="crm-panel-title">İstifadə</span></div>
            <div class="crm-panel-body">
              @php
                $campaignCount = $template->campaigns()->withTrashed()->count();
                $ruleCount = $template->reminderRules()->count();
              @endphp
              @if ($campaignCount + $ruleCount === 0)
                <p class="crm-sub">Heç bir kampaniya və ya xatırlatma qaydası bu şablondan istifadə etmir.</p>
                <form method="POST" action="{{ route('admin.templates.destroy', $template) }}" onsubmit="return confirm('Şablon paneldən silinsin?')">
                  @csrf
                  @method('DELETE')
                  <button class="crm-link-btn crm-danger" type="submit"><i class="ti ti-trash"></i> Paneldən sil</button>
                </form>
              @else
                <p class="crm-sub">{{ $campaignCount }} kampaniya, {{ $ruleCount }} xatırlatma qaydası.</p>
              @endif
            </div>
          </section>
        @endif
      </div>
    </div>
  </div>
@endsection

@push('scripts')
  <script src="{{ asset('js/admin/templates.js') }}?v={{ filemtime(public_path('js/admin/templates.js')) }}"></script>
@endpush
