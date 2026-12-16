@extends('admin.shell', ['active' => 'settings'])

@section('title', 'Parametrlər')

@section('page')
  <div class="crm-page">
    <div class="crm-hd">
      <div>
        <h1 class="page-title">Parametrlər</h1>
        <p class="page-sub">Saytda göstərilən mağaza məlumatları. Boş saxlanılan xana saytda heç yerdə görünmür.</p>
      </div>
    </div>

    <form class="crm-form" method="POST" action="{{ route('admin.settings.update') }}">
      @csrf
      @method('PUT')

      <section class="crm-panel">
        <div class="crm-panel-hd"><span class="crm-panel-title">Əlaqə</span></div>
        <div class="crm-panel-body">
          <div class="crm-field">
            <label for="s-phone">Telefon</label>
            <input class="settings-input" id="s-phone" name="phone" type="tel" value="{{ old('phone', $values['phone']) }}" placeholder="+994 __ ___ __ __" maxlength="30">
            @error('phone') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field">
            <label for="s-whatsapp">WhatsApp nömrəsi</label>
            <input class="settings-input" id="s-whatsapp" name="whatsapp" type="tel" value="{{ old('whatsapp', $values['whatsapp']) }}" placeholder="+994 __ ___ __ __" maxlength="30">
            <span class="hint">Saytdakı WhatsApp linki bu nömrəyə açılır.</span>
            @error('whatsapp') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field">
            <label for="s-instagram">Instagram</label>
            <input class="settings-input" id="s-instagram" name="instagram" value="{{ old('instagram', $values['instagram']) }}" placeholder="@istifadəçi_adı və ya profil linki" maxlength="100">
            @error('instagram') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field">
            <label for="s-address">Ünvan</label>
            <input class="settings-input" id="s-address" name="address" value="{{ old('address', $values['address']) }}" maxlength="255">
            @error('address') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field wide">
            <label for="s-hours">İş saatları</label>
            <textarea class="settings-input" id="s-hours" name="working_hours" rows="3" maxlength="500">{{ old('working_hours', $values['working_hours']) }}</textarea>
            <span class="hint">Necə yazsanız, saytda elə görünəcək (sətir-sətir).</span>
            @error('working_hours') <span class="err">{{ $message }}</span> @enderror
          </div>
        </div>
      </section>

      <section class="crm-panel">
        <div class="crm-panel-hd"><span class="crm-panel-title">Çatdırılma</span></div>
        <div class="crm-panel-body">
          <div class="crm-field">
            <label for="s-fee">Çatdırılma haqqı, ₼</label>
            <input class="settings-input" id="s-fee" name="delivery_fee" type="number" min="0" step="0.01" inputmode="decimal" value="{{ old('delivery_fee', $values['delivery_fee']) }}">
            <span class="hint">Boş qalsa, sifarişə çatdırılma haqqı əlavə olunmur.</span>
            @error('delivery_fee') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field">
            <label for="s-free">Pulsuz çatdırılma, ₼-dan</label>
            <input class="settings-input" id="s-free" name="delivery_free_threshold" type="number" min="0" step="0.01" inputmode="decimal" value="{{ old('delivery_free_threshold', $values['delivery_free_threshold']) }}">
            <span class="hint">Məhsulların cəmi bu məbləğə çatanda çatdırılma pulsuzdur. Boş = həmişə haqq tutulur.</span>
            @error('delivery_free_threshold') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field wide">
            <label for="s-slots">Çatdırılma saatları</label>
            <textarea class="settings-input" id="s-slots" name="delivery_time_slots" rows="4" maxlength="1000" placeholder="Hər sətirdə bir vaxt aralığı">{{ old('delivery_time_slots', $values['delivery_time_slots']) }}</textarea>
            <span class="hint">Sifariş formunda seçim kimi göstərilir. Boş qalsa, müştəri vaxtı özü yazır.</span>
            @error('delivery_time_slots') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field wide">
            <label for="s-note">Çatdırılma şərtləri</label>
            <textarea class="settings-input" id="s-note" name="delivery_note" rows="4" maxlength="1000">{{ old('delivery_note', $values['delivery_note']) }}</textarea>
            <span class="hint">Məhsul səhifəsində və sifariş formunda göstərilir.</span>
            @error('delivery_note') <span class="err">{{ $message }}</span> @enderror
          </div>
        </div>
      </section>

      <section class="crm-panel">
        <div class="crm-panel-hd">
          <span class="crm-panel-title">İlk sifariş endirimi</span>
          <span class="crm-sub">yeni müştərilər üçün</span>
        </div>
        <div class="crm-panel-body">
          <div class="crm-field wide">
            <label class="crm-check">
              <input type="checkbox" name="first_order_enabled" value="1" @checked(old('first_order_enabled', $values['first_order_enabled']))>
              Endirim aktivdir
            </label>
            <span class="hint">
              Müştərinin nömrəsi ilə əvvəl sifariş yoxdursa, səbətdə endirim avtomatik tətbiq olunur və sifarişdə saxlanılır.
              Ləğv edilmiş sifariş «ilk sifariş» sayılmır.
            </span>
            @error('first_order_enabled') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field">
            <label for="s-first-percent">Endirim faizi, %</label>
            <input class="settings-input" id="s-first-percent" name="first_order_percent" type="number" min="1" max="90" step="1" inputmode="numeric" value="{{ old('first_order_percent', $values['first_order_percent']) }}" placeholder="15">
            <span class="hint">Yalnız məhsulların cəminə tətbiq olunur, çatdırılma haqqına yox.</span>
            @error('first_order_percent') <span class="err">{{ $message }}</span> @enderror
          </div>
          <div class="crm-field">
            <label for="s-first-min">Minimum sifariş, ₼</label>
            <input class="settings-input" id="s-first-min" name="first_order_min_total" type="number" min="0" step="0.01" inputmode="decimal" value="{{ old('first_order_min_total', $values['first_order_min_total']) }}">
            <span class="hint">Boş qalsa, məbləğdən asılı olmayaraq tətbiq olunur.</span>
            @error('first_order_min_total') <span class="err">{{ $message }}</span> @enderror
          </div>
        </div>
      </section>

      <section class="crm-panel">
        <div class="crm-panel-hd"><span class="crm-panel-title">Elan</span></div>
        <div class="crm-panel-body">
          <div class="crm-field wide">
            <label for="s-announcement">Saytın yuxarısındakı qısa elan</label>
            <input class="settings-input" id="s-announcement" name="announcement" value="{{ old('announcement', $values['announcement']) }}" maxlength="160">
            <span class="hint">Məsələn, bayram iş rejimi. Boş qalsa, göstərilmir.</span>
            @error('announcement') <span class="err">{{ $message }}</span> @enderror
          </div>
        </div>
        <div class="crm-form-actions">
          @if ($lastChange)
            <span class="crm-sub crm-last-change">
              Son dəyişiklik: {{ \App\Support\Crm\Calendar::dateTime($lastChange->updated_at) }}@if ($lastChange->updatedBy), {{ $lastChange->updatedBy->name }}@endif
            </span>
          @endif
          <button class="tb-btn tb-btn-p" type="submit"><i class="ti ti-check"></i>Yadda saxla</button>
        </div>
      </section>
    </form>
  </div>
@endsection
