@extends('admin.shell', ['active' => 'customers'])

@section('title', $customer->exists ? 'Müştərini düzəlt' : 'Yeni müştəri')

@section('page')
  <div class="crm-page">
    <a class="crm-back" href="{{ $customer->exists ? route('admin.customers.show', $customer) : route('admin.customers.index') }}">
      <i class="ti ti-arrow-left"></i>{{ $customer->exists ? ($customer->full_name ?: 'Müştəri') : 'Müştərilər' }}
    </a>

    <div class="crm-hd">
      <div>
        <h1 class="page-title">{{ $customer->exists ? 'Müştərini düzəlt' : 'Yeni müştəri' }}</h1>
        <p class="page-sub">Müştəri telefon nömrəsi ilə tanınır: eyni nömrə ilə ikinci müştəri yaratmaq olmur.</p>
      </div>
    </div>

    <form class="crm-form" method="POST" action="{{ $customer->exists ? route('admin.customers.update', $customer) : route('admin.customers.store') }}">
      @csrf
      @if ($customer->exists)
        @method('PUT')
      @endif

      <section class="crm-panel">
        <div class="crm-panel-body">
          <div class="crm-field wide">
            <label for="c-name">Ad, soyad</label>
            <input class="settings-input" id="c-name" name="full_name" value="{{ old('full_name', $customer->full_name) }}" maxlength="150" required>
            @error('full_name') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field">
            <label for="c-phone">Mobil nömrə</label>
            <input class="settings-input" id="c-phone" name="phone" type="tel" value="{{ old('phone', $customer->phone()?->formatted()) }}" placeholder="050 123 45 67" maxlength="40" required>
            @error('phone') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field">
            <label for="c-whatsapp">WhatsApp nömrəsi <span class="crm-sub-inline">— fərqlidirsə</span></label>
            <input class="settings-input" id="c-whatsapp" name="whatsapp" type="tel" value="{{ old('whatsapp', $customer->whatsapp_e164 ? \App\Support\Phone\PhoneNumber::tryParse($customer->whatsapp_e164)?->formatted() : '') }}" maxlength="40">
            @error('whatsapp') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field">
            <label for="c-email">Email</label>
            <input class="settings-input" id="c-email" name="email" type="email" value="{{ old('email', $customer->email) }}" maxlength="191">
            @error('email') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field">
            <label for="c-channel">Əlaqə kanalı</label>
            <select class="settings-input" id="c-channel" name="preferred_channel">
              @foreach (\App\Enums\Channel::cases() as $channel)
                <option value="{{ $channel->value }}" @selected(old('preferred_channel', $customer->preferred_channel?->value ?? 'whatsapp') === $channel->value)>{{ $channel->label() }}</option>
              @endforeach
            </select>
            @error('preferred_channel') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field wide">
            <label for="c-address">Ünvan</label>
            <textarea class="settings-input" id="c-address" name="address" rows="2" maxlength="500">{{ old('address', $customer->address) }}</textarea>
            @error('address') <span class="err">{{ $message }}</span> @enderror
          </div>
          @if ($customer->exists)
            <div class="crm-field">
              <label for="c-status">Status</label>
              <select class="settings-input" id="c-status" name="status">
                <option value="active" @selected(old('status', $customer->status?->value) === 'active')>Aktiv</option>
                <option value="blocked" @selected(old('status', $customer->status?->value) === 'blocked')>Bloklanıb — heç bir mesaj göndərilmir</option>
              </select>
              @error('status') <span class="err">{{ $message }}</span> @enderror
            </div>
          @endif
        </div>
        <div class="crm-form-actions">
          <a class="tb-btn" href="{{ $customer->exists ? route('admin.customers.show', $customer) : route('admin.customers.index') }}">Ləğv et</a>
          <button class="tb-btn tb-btn-p" type="submit"><i class="ti ti-check"></i>Yadda saxla</button>
        </div>
      </section>
    </form>
  </div>
@endsection
