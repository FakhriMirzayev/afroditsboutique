@extends('admin.shell', ['active' => 'reminders'])

@section('title', $rule->exists ? 'Xatırlatma qaydası' : 'Yeni xatırlatma qaydası')

@section('page')
  <div class="crm-page">
    <a class="crm-back" href="{{ route('admin.reminders.index') }}"><i class="ti ti-arrow-left"></i>Xatırlatmalar</a>

    <div class="crm-hd">
      <div>
        <h1 class="page-title">{{ $rule->exists ? 'Xatırlatma qaydası' : 'Yeni xatırlatma qaydası' }}</h1>
        <p class="page-sub">Xüsusi gün növü üçün ayrıca qayda «Bütün xüsusi günlər» qaydasından üstündür.</p>
      </div>
    </div>

    <form class="crm-form" method="POST" action="{{ $rule->exists ? route('admin.reminders.update', $rule) : route('admin.reminders.store') }}">
      @csrf
      @if ($rule->exists)
        @method('PUT')
      @endif

      <section class="crm-panel">
        <div class="crm-panel-body">
          <div class="crm-field wide">
            <label for="r-type">Xüsusi gün</label>
            <select class="settings-input" id="r-type" name="event_type_id">
              <option value="">Bütün xüsusi günlər</option>
              @foreach ($eventTypes as $type)
                <option value="{{ $type->id }}" @selected((int) old('event_type_id', $rule->event_type_id) === $type->id)>{{ $type->name }}</option>
              @endforeach
            </select>
            @error('event_type_id') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field">
            <label for="r-days">Neçə gün əvvəl</label>
            <input class="settings-input" id="r-days" name="days_before" type="number" min="0" max="{{ \App\Models\ReminderRule::MAX_DAYS_BEFORE }}" required value="{{ old('days_before', $rule->days_before) }}">
            <span class="hint">0 — xüsusi günün özündə.</span>
            @error('days_before') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field">
            <label for="r-time">Saat (Bakı vaxtı)</label>
            <input class="settings-input" id="r-time" name="send_time" type="time" required value="{{ old('send_time', $rule->send_time) }}">
            @error('send_time') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field wide">
            <label for="r-template">Şablon</label>
            <select class="settings-input" id="r-template" name="message_template_id" required>
              <option value="">Seçin</option>
              @foreach ($templates as $template)
                <option value="{{ $template->id }}" @selected((int) old('message_template_id', $rule->message_template_id) === $template->id)>{{ $template->displayName() }} — {{ $template->status->label() }}</option>
              @endforeach
            </select>
            @if ($templates->isEmpty())
              <span class="hint">Xatırlatma şablonu yoxdur. <a class="crm-name" href="{{ route('admin.templates.create') }}">Şablon yaradın</a> (təyinat: «Xüsusi gün xatırlatması»).</span>
            @endif
            @error('message_template_id') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field wide">
            <input type="hidden" name="is_active" value="0">
            <label class="crm-check"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $rule->is_active))> Aktiv — xatırlatmalar bu qayda ilə göndərilir</label>
            <span class="hint">Aktiv etmək üçün şablon Meta tərəfindən təsdiqlənməlidir.</span>
            @error('is_active') <span class="err">{{ $message }}</span> @enderror
          </div>
        </div>
        <div class="crm-form-actions">
          <a class="tb-btn" href="{{ route('admin.reminders.index') }}">Ləğv et</a>
          <button class="tb-btn tb-btn-p" type="submit"><i class="ti ti-check"></i>Yadda saxla</button>
        </div>
      </section>
    </form>

    @if ($rule->exists)
      <form class="crm-gap-top" method="POST" action="{{ route('admin.reminders.destroy', $rule) }}" onsubmit="return confirm('Qayda silinsin?')">
        @csrf
        @method('DELETE')
        <button class="crm-link-btn crm-danger" type="submit"><i class="ti ti-trash"></i> Qaydanı sil</button>
      </form>
    @endif
  </div>
@endsection
