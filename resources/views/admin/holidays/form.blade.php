@extends('admin.shell', ['active' => 'holidays'])

@section('title', $holiday->exists ? $holiday->name : 'Yeni bayram')

@section('page')
  @php
    $type = old('date_type', $holiday->date_type?->value ?? 'fixed');
    $months = \App\Support\Crm\Calendar::months();
  @endphp

  <div class="crm-page">
    <a class="crm-back" href="{{ route('admin.holidays.index') }}"><i class="ti ti-arrow-left"></i>Bayramlar</a>

    <div class="crm-hd">
      <div>
        <h1 class="page-title">{{ $holiday->exists ? $holiday->name : 'Yeni bayram' }}</h1>
        <p class="page-sub">
          @if ($holiday->exists)
            Növbəti tarix: {{ $nextDate ? \App\Support\Crm\Calendar::date($nextDate) : 'daxil edilməyib' }}
          @else
            Tarixi hər il eyni olan bayram üçün ay və günü seçin; Novruz, Ramazan və Qurban kimi bayramların tarixi hər il ayrıca yazılır.
          @endif
        </p>
      </div>
    </div>

    <div class="crm-360 crm-360-reverse">
      <form class="crm-form crm-form-wide" method="POST" action="{{ $holiday->exists ? route('admin.holidays.update', $holiday) : route('admin.holidays.store') }}">
        @csrf
        @if ($holiday->exists)
          @method('PUT')
        @endif

        <section class="crm-panel">
          <div class="crm-panel-body">
            <div class="crm-field wide">
              <label for="h-name">Ad</label>
              <input class="settings-input" id="h-name" name="name" maxlength="100" required value="{{ old('name', $holiday->name) }}">
              @error('name') <span class="err">{{ $message }}</span> @enderror
            </div>
            <div class="crm-field wide">
              <span class="label">Tarix</span>
              <label class="crm-check"><input type="radio" name="date_type" value="fixed" @checked($type === 'fixed')> Hər il eyni tarix</label>
              <label class="crm-check"><input type="radio" name="date_type" value="variable" @checked($type === 'variable')> Tarixi hər il dəyişir (hər il üçün ayrıca yazılır)</label>
              @error('date_type') <span class="err">{{ $message }}</span> @enderror
            </div>
            <div class="crm-field" data-date-type="fixed">
              <label for="h-day">Gün</label>
              <select class="settings-input" id="h-day" name="day">
                <option value="">Gün</option>
                @for ($day = 1; $day <= 31; $day++)
                  <option value="{{ $day }}" @selected((int) old('day', $holiday->day) === $day)>{{ $day }}</option>
                @endfor
              </select>
              @error('day') <span class="err">{{ $message }}</span> @enderror
            </div>
            <div class="crm-field" data-date-type="fixed">
              <label for="h-month">Ay</label>
              <select class="settings-input" id="h-month" name="month">
                <option value="">Ay</option>
                @foreach ($months as $number => $name)
                  <option value="{{ $number }}" @selected((int) old('month', $holiday->month) === $number)>{{ $name }}</option>
                @endforeach
              </select>
              @error('month') <span class="err">{{ $message }}</span> @enderror
            </div>
            <div class="crm-field wide">
              <label for="h-note">Qeyd</label>
              <input class="settings-input" id="h-note" name="note" maxlength="255" value="{{ old('note', $holiday->note) }}">
              @error('note') <span class="err">{{ $message }}</span> @enderror
            </div>
            <div class="crm-field wide">
              <input type="hidden" name="is_active" value="0">
              <label class="crm-check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $holiday->is_active))> Aktiv — bu bayram üçün kampaniyalar işləyir</label>
            </div>
          </div>
          <div class="crm-form-actions">
            <a class="tb-btn" href="{{ route('admin.holidays.index') }}">Ləğv et</a>
            <button class="tb-btn tb-btn-p" type="submit"><i class="ti ti-check"></i>Yadda saxla</button>
          </div>
        </section>
      </form>

      @if ($holiday->exists)
        <div class="crm-col">
          @if (! $holiday->isFixed())
            <section class="crm-panel" id="dates">
              <div class="crm-panel-hd"><span class="crm-panel-title">İllər üzrə tarixlər</span></div>
              @if ($holiday->dates->isEmpty())
                <div class="crm-empty">Tarix yazılmayıb — bayram üçün kampaniya işləmir.</div>
              @else
                <ul class="crm-list">
                  @foreach ($holiday->dates as $date)
                    <li class="crm-row crm-row-between">
                      <span>{{ \App\Support\Crm\Calendar::date($date->day()) }}</span>
                      <form method="POST" action="{{ route('admin.holidays.dates.destroy', [$holiday, $date]) }}" onsubmit="return confirm('Bu tarix silinsin?')">
                        @csrf
                        @method('DELETE')
                        <button class="crm-link-btn" type="submit">Sil</button>
                      </form>
                    </li>
                  @endforeach
                </ul>
              @endif
              <form class="crm-consent-form" method="POST" action="{{ route('admin.holidays.dates.store', $holiday) }}">
                @csrf
                <input class="settings-input" type="date" name="date" required aria-label="Tarix" value="{{ old('date') }}">
                @error('date') <span class="err">{{ $message }}</span> @enderror
                <span class="hint">Rəsmi təqvimdən baxıb yazın; hər il üçün bir tarix.</span>
                <div><button class="tb-btn" type="submit"><i class="ti ti-plus"></i>Tarix əlavə et</button></div>
              </form>
            </section>
          @endif

          <section class="crm-panel">
            <div class="crm-panel-hd">
              <span class="crm-panel-title">Kampaniyalar</span>
              <a class="crm-panel-link" href="{{ route('admin.campaigns.create', ['holiday' => $holiday->id]) }}"><i class="ti ti-plus"></i>Yeni</a>
            </div>
            @if ($campaigns->isEmpty())
              <div class="crm-empty">Bu bayram üçün kampaniya yoxdur.</div>
            @else
              <ul class="crm-list">
                @foreach ($campaigns as $campaign)
                  <li class="crm-row crm-row-between">
                    <a class="crm-name" href="{{ route('admin.campaigns.show', $campaign) }}">{{ $campaign->name }}</a>
                    <span class="crm-chip {{ $campaign->status->tone() }}">{{ $campaign->status->label() }}</span>
                  </li>
                @endforeach
              </ul>
            @endif
          </section>

          @if ($holiday->campaigns()->withTrashed()->doesntExist())
            <form method="POST" action="{{ route('admin.holidays.destroy', $holiday) }}" onsubmit="return confirm('Bayram silinsin?')">
              @csrf
              @method('DELETE')
              <button class="crm-link-btn crm-danger" type="submit"><i class="ti ti-trash"></i> Bayramı sil</button>
            </form>
          @endif
        </div>
      @endif
    </div>
  </div>
@endsection

@push('scripts')
  <script>
    (function () {
      var radios = document.querySelectorAll('input[name="date_type"]');
      function sync() {
        var checked = document.querySelector('input[name="date_type"]:checked');
        document.querySelectorAll('[data-date-type]').forEach(function (el) {
          el.hidden = !checked || el.getAttribute('data-date-type') !== checked.value;
        });
      }
      radios.forEach(function (radio) { radio.addEventListener('change', sync); });
      sync();
    })();
  </script>
@endpush
