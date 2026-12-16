@extends('admin.shell', ['active' => 'templates'])

@section('title', 'Şablonlar')

@section('page')
  <div class="crm-page">
    <div class="crm-hd">
      <div>
        <h1 class="page-title">Şablonlar</h1>
        <p class="page-sub">WhatsApp biznesin başlatdığı mesajı yalnız Meta-nın təsdiqlədiyi şablonla göndərməyə icazə verir. Hər mesaj şablonun dəyişənlərini (@{{1}}, @{{2}} ...) doldurur.</p>
      </div>
      <div class="crm-hd-actions">
        @if ($canReachMeta)
          <form method="POST" action="{{ route('admin.templates.sync') }}">
            @csrf
            <button class="tb-btn" type="submit"><i class="ti ti-refresh"></i>Meta-dan yenilə</button>
          </form>
        @endif
        <a class="tb-btn tb-btn-p" href="{{ route('admin.templates.create') }}"><i class="ti ti-plus"></i>Yeni şablon</a>
      </div>
    </div>

    @unless ($canReachMeta)
      <div class="crm-flash info" role="status">
        <i class="ti ti-info-circle"></i>
        <span>WhatsApp inteqrasiyası qoşulmayıb: şablonu indi hazırlamaq olar, Meta-ya göndərmək üçün inteqrasiya məlumatları lazımdır.</span>
      </div>
    @endunless

    <div class="crm-table-wrap">
      @if ($templates->isEmpty())
        <div class="crm-empty">
          Hələ şablon yoxdur. Yeni şablon yaradın və ya WhatsApp Manager-də yaradılmış şablonları «Meta-dan yenilə» ilə gətirin.
        </div>
      @else
        <table class="crm-table">
          <thead>
            <tr>
              <th>Şablon</th>
              <th class="hide-sm">Təyinat</th>
              <th>Status</th>
              <th class="hide-sm">İstifadə</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($templates as $template)
              <tr>
                <td>
                  <a class="crm-name" href="{{ route('admin.templates.edit', $template) }}">{{ $template->name }}</a>
                  <span class="crm-sub">{{ \App\Models\MessageTemplate::LANGUAGES[$template->language] ?? $template->language }} · {{ $template->category?->label() }}</span>
                </td>
                <td class="hide-sm">{{ $template->purpose?->label() }}</td>
                <td>
                  <span class="crm-chip {{ $template->status->tone() }}">{{ $template->status->label() }}</span>
                  @if (! $template->hasAllSources())
                    <span class="crm-chip warn">Dəyişən mənbəyi seçilməyib</span>
                  @endif
                  @if ($template->rejection_reason)
                    <span class="crm-sub">{{ $template->rejection_reason }}</span>
                  @endif
                </td>
                <td class="hide-sm">
                  @if ($template->campaigns_count + $template->reminder_rules_count === 0)
                    <span class="crm-sub">İstifadə olunmur</span>
                  @else
                    @if ($template->campaigns_count) {{ $template->campaigns_count }} kampaniya @endif
                    @if ($template->reminder_rules_count) {{ $template->reminder_rules_count }} xatırlatma qaydası @endif
                  @endif
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      @endif
    </div>
  </div>
@endsection
