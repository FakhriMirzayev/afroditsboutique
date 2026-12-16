@extends('admin.shell', ['active' => 'customers'])

@section('title', $event->exists ? 'Xüsusi günü düzəlt' : 'Yeni xüsusi gün')

@section('page')
  <div class="crm-page">
    <a class="crm-back" href="{{ route('admin.customers.show', $customer) }}#events"><i class="ti ti-arrow-left"></i>{{ $customer->full_name ?: 'Müştəri' }}</a>

    <div class="crm-hd">
      <div>
        <h1 class="page-title">{{ $event->exists ? 'Xüsusi günü düzəlt' : 'Yeni xüsusi gün' }}</h1>
        <p class="page-sub">Tarixi yalnız müştərinin dediyi kimi yazın. Admin tərəfindən yazılan tarix təsdiqli sayılır.</p>
      </div>
    </div>

    <form class="crm-form" method="POST" action="{{ $event->exists ? route('admin.customers.events.update', [$customer, $event]) : route('admin.customers.events.store', $customer) }}">
      @csrf
      @if ($event->exists)
        @method('PUT')
      @endif

      <section class="crm-panel">
        <div class="crm-panel-body">
          <div class="crm-field">
            <label for="e-type">Münasibət</label>
            <select class="settings-input" id="e-type" name="event_type_id" required>
              <option value="">Seçin</option>
              @foreach ($eventTypes as $type)
                <option value="{{ $type->id }}" @selected((int) old('event_type_id', $event->event_type_id) === $type->id)>{{ $type->name }}</option>
              @endforeach
            </select>
            @error('event_type_id') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field">
            <label for="e-relationship">Müştəriyə kimdir?</label>
            <select class="settings-input" id="e-relationship" name="relationship">
              <option value="">Seçilməyib</option>
              @foreach ($relationships as $relationship)
                <option value="{{ $relationship->value }}" @selected(old('relationship', $event->relationship?->value) === $relationship->value)>{{ $relationship->label() }}</option>
              @endforeach
            </select>
            @error('relationship') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field wide">
            <label for="e-name">Kimin xüsusi günüdür? <span class="crm-sub-inline">— ad</span></label>
            <input class="settings-input" id="e-name" name="recipient_name" value="{{ old('recipient_name', $event->recipient_name) }}" maxlength="150">
            @error('recipient_name') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field">
            <span class="label">Tarix</span>
            <div class="crm-row">
              <select class="settings-input" name="event_day" aria-label="Gün" required>
                <option value="">Gün</option>
                @for ($day = 1; $day <= 31; $day++)
                  <option value="{{ $day }}" @selected((int) old('event_day', $event->event_day) === $day)>{{ $day }}</option>
                @endfor
              </select>
              <select class="settings-input" name="event_month" aria-label="Ay" required>
                <option value="">Ay</option>
                @foreach ($months as $number => $name)
                  <option value="{{ $number }}" @selected((int) old('event_month', $event->event_month) === $number)>{{ $name }}</option>
                @endforeach
              </select>
            </div>
            @error('event_day') <span class="err">{{ $message }}</span> @enderror
            @error('event_month') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field">
            <label for="e-year">İl <span class="crm-sub-inline">— yalnız bir dəfəlik tarix üçün</span></label>
            <input class="settings-input" id="e-year" name="event_year" type="number" min="1900" max="2200" value="{{ old('event_year', $event->event_year) }}">
            @error('event_year') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field wide">
            <input type="hidden" name="is_recurring" value="0">
            <label class="crm-check"><input type="checkbox" name="is_recurring" value="1" @checked(old('is_recurring', $event->is_recurring ?? true))> Hər il təkrarlanır</label>
            <input type="hidden" name="reminder_enabled" value="0">
            <label class="crm-check"><input type="checkbox" name="reminder_enabled" value="1" @checked(old('reminder_enabled', $event->reminder_enabled))> Bu gün üçün xatırlatma</label>
            <span class="hint">Xatırlatma yalnız müştərinin WhatsApp xatırlatma razılığı olduqda göndərilə bilər.</span>
            <input type="hidden" name="marketing_enabled" value="0">
            <label class="crm-check"><input type="checkbox" name="marketing_enabled" value="1" @checked(old('marketing_enabled', $event->marketing_enabled))> Bu tarixə kampaniya təklifi göndərilə bilər</label>
            <span class="hint">Yalnız kampaniya razılığı olan müştərilərə aiddir.</span>
          </div>
          <div class="crm-field wide">
            <label for="e-notes">Qeyd</label>
            <textarea class="settings-input" id="e-notes" name="notes" rows="2" maxlength="1000">{{ old('notes', $event->notes) }}</textarea>
            @error('notes') <span class="err">{{ $message }}</span> @enderror
          </div>
        </div>
        <div class="crm-form-actions">
          <a class="tb-btn" href="{{ route('admin.customers.show', $customer) }}#events">Ləğv et</a>
          <button class="tb-btn tb-btn-p" type="submit"><i class="ti ti-check"></i>Yadda saxla</button>
        </div>
      </section>
    </form>
  </div>
@endsection
