@extends('store.layout', ['title' => 'Səbət'])

@section('content')

  <section class="page-hd" id="cart-hd">
    <div class="wrap">
      <p class="eyebrow">Sifariş</p>
      <h1 class="display">Səbət</h1>
    </div>
  </section>

  <div class="wrap">
    <noscript>
      <div class="empty">
        <p>Sifariş vermək üçün brauzerinizdə JavaScript aktiv olmalıdır.</p>
      </div>
    </noscript>

    <div class="empty" id="cart-empty" hidden>
      <h2 class="title">Səbətiniz boşdur</h2>
      <p>Bəyəndiyiniz buketi səbətə əlavə edin — sifarişi burada tamamlayacaqsınız.</p>
      <a class="btn" href="{{ route('shop') }}">Buketlərə bax</a>
    </div>

    <form class="checkout" id="checkout-form" novalidate hidden>
      <div class="checkout-main">
        <p class="form-notice" id="cart-notice" role="status" hidden></p>

        <section class="step" aria-labelledby="step-items">
          <div class="step-hd">
            <span class="step-num">01</span>
            <h2 class="step-title" id="step-items">Seçdikləriniz</h2>
          </div>
          <ul class="lines" id="cart-lines"></ul>
          <p class="field-error" data-error-for="items" hidden></p>
        </section>

        <section class="step" aria-labelledby="step-contact">
          <div class="step-hd">
            <span class="step-num">02</span>
            <h2 class="step-title" id="step-contact">Əlaqə məlumatlarınız</h2>
          </div>
          <div class="fields">
            <div class="field">
              <label for="f-customer_name">Adınız</label>
              <input class="input" id="f-customer_name" name="customer_name" data-field="customer_name" autocomplete="name" maxlength="255" required>
              <p class="field-error" data-error-for="customer_name" hidden></p>
            </div>
            <div class="field">
              <label for="f-customer_phone">Mobil nömrəniz</label>
              <input class="input" id="f-customer_phone" name="customer_phone" data-field="customer_phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="050 123 45 67" maxlength="30" required aria-describedby="customer-phone-hint">
              <p class="hint" id="customer-phone-hint">Sifarişi təsdiqləmək üçün bu nömrə ilə əlaqə saxlayacağıq.</p>
              <p class="field-error" data-error-for="customer_phone" hidden></p>
            </div>
          </div>
        </section>

        <section class="step" aria-labelledby="step-delivery">
          <div class="step-hd">
            <span class="step-num">03</span>
            <h2 class="step-title" id="step-delivery">Çatdırılma</h2>
          </div>
          @if ($shop->deliveryNote())
            <p class="step-sub pre">{{ $shop->deliveryNote() }}</p>
          @endif
          <div class="fields">
            <div class="field">
              <label for="f-recipient_name">Alan şəxsin adı <span class="optional">— istəyə bağlı</span></label>
              <input class="input" id="f-recipient_name" name="recipient_name" data-field="recipient_name" maxlength="255" autocomplete="off">
              <p class="field-error" data-error-for="recipient_name" hidden></p>
            </div>
            <div class="field">
              <label for="f-recipient_phone">Alan şəxsin nömrəsi <span class="optional">— istəyə bağlı</span></label>
              <input class="input" id="f-recipient_phone" name="recipient_phone" data-field="recipient_phone" type="tel" inputmode="tel" maxlength="30" autocomplete="off">
              <p class="field-error" data-error-for="recipient_phone" hidden></p>
            </div>
            <div class="field wide">
              <label for="f-delivery_address">Ünvan</label>
              <input class="input" id="f-delivery_address" name="delivery_address" data-field="delivery_address" autocomplete="street-address" maxlength="500" placeholder="Küçə, bina, mənzil" required>
              <p class="field-error" data-error-for="delivery_address" hidden></p>
            </div>
            <div class="field">
              <label for="f-delivery_date">Tarix</label>
              <input class="input" id="f-delivery_date" name="delivery_date" data-field="delivery_date" type="date" min="{{ $checkout['minDate'] }}" required>
              <p class="field-error" data-error-for="delivery_date" hidden></p>
            </div>
            <div class="field">
              <label for="f-delivery_time">Saat</label>
              @if (count($timeSlots) > 0)
                <select class="input" id="f-delivery_time" name="delivery_time" data-field="delivery_time" required>
                  <option value="">Seçin</option>
                  @foreach ($timeSlots as $slot)
                    <option value="{{ $slot }}">{{ $slot }}</option>
                  @endforeach
                </select>
              @else
                <input class="input" id="f-delivery_time" name="delivery_time" data-field="delivery_time" maxlength="100" placeholder="Məs.: 14:00–16:00" required>
              @endif
              <p class="field-error" data-error-for="delivery_time" hidden></p>
            </div>
          </div>
        </section>

        <section class="step" aria-labelledby="step-card">
          <div class="step-hd">
            <span class="step-num">04</span>
            <h2 class="step-title" id="step-card">Kart mesajı <span class="optional">— istəyə bağlı</span></h2>
          </div>
          <p class="step-sub">Buketlə birlikdə göndəriləcək kartda nə yazılsın?</p>
          <div class="field">
            <label class="sr-only" for="f-card_message">Kart mesajı</label>
            <textarea class="input" id="f-card_message" name="card_message" data-field="card_message" rows="4" maxlength="1000"></textarea>
            <p class="field-error" data-error-for="card_message" hidden></p>
          </div>
        </section>

        @if ($eventTypes->isNotEmpty())
          <section class="step" aria-labelledby="step-occasion">
            <div class="step-hd">
              <span class="step-num">05</span>
              <h2 class="step-title" id="step-occasion">Xüsusi gün <span class="optional">— istəyə bağlı</span></h2>
            </div>
            <p class="step-sub">Buket hansı münasibətlə göndərilir? Tarixi qeyd etsəniz, növbəti il bu gün yaxınlaşanda sizə xatırlada bilərik.</p>
            <div class="fields">
              <div class="field">
                <label for="f-occasion">Münasibət</label>
                <select class="input" id="f-occasion" name="occasion[event_type_id]" data-field="occasion.event_type_id" data-occasion-type>
                  <option value="">Seçilməyib</option>
                  @foreach ($eventTypes as $eventType)
                    <option value="{{ $eventType->id }}" data-recurring="{{ $eventType->is_recurring_default ? '1' : '0' }}">{{ $eventType->name }}</option>
                  @endforeach
                </select>
                <p class="field-error" data-error-for="occasion.event_type_id" hidden></p>
              </div>
            </div>

            <div class="occasion-extra" id="occasion-extra" hidden>
              <div class="field">
                <label for="f-occasion_name">Kimin xüsusi günüdür? <span class="optional">— ad</span></label>
                <input class="input" id="f-occasion_name" name="occasion[recipient_name]" data-field="occasion.recipient_name" maxlength="150" autocomplete="off">
                <p class="field-error" data-error-for="occasion.recipient_name" hidden></p>
              </div>
              <div class="field">
                <label for="f-occasion_relationship">Sizə kimdir?</label>
                <select class="input" id="f-occasion_relationship" name="occasion[relationship]" data-field="occasion.relationship">
                  <option value="">Seçilməyib</option>
                  @foreach ($relationships as $relationship)
                    <option value="{{ $relationship->value }}">{{ $relationship === \App\Enums\Relationship::Myself ? 'Özüm' : $relationship->label() }}</option>
                  @endforeach
                </select>
                <p class="field-error" data-error-for="occasion.relationship" hidden></p>
              </div>
              <div class="field wide" id="occasion-date">
                <span class="label" id="occasion-date-label">Tarix <span class="optional">— gün və ay, il lazım deyil</span></span>
                <div class="date-row" role="group" aria-labelledby="occasion-date-label">
                  <select class="input" id="f-occasion_day" name="occasion[day]" data-field="occasion.day" aria-label="Gün">
                    <option value="">Gün</option>
                    @for ($day = 1; $day <= 31; $day++)
                      <option value="{{ $day }}">{{ $day }}</option>
                    @endfor
                  </select>
                  <select class="input" id="f-occasion_month" name="occasion[month]" data-field="occasion.month" aria-label="Ay">
                    <option value="">Ay</option>
                    @foreach ($months as $number => $monthName)
                      <option value="{{ $number }}">{{ $monthName }}</option>
                    @endforeach
                  </select>
                </div>
                <p class="field-error" data-error-for="occasion.day" hidden></p>
                <p class="field-error" data-error-for="occasion.month" hidden></p>
              </div>
            </div>
          </section>
        @endif
      </div>

      <aside class="summary" aria-labelledby="summary-title">
        <h2 id="summary-title">Sifarişiniz</h2>
        <div class="sum-row"><span>Məhsullar</span><span id="sum-subtotal">—</span></div>
        <div class="sum-row sum-discount" id="sum-discount-row" hidden><span id="sum-discount-label">İlk sifariş endirimi</span><span id="sum-discount"></span></div>
        <div class="sum-row" id="sum-delivery-row" hidden><span>Çatdırılma</span><span id="sum-delivery"></span></div>
        <div class="sum-total"><span>Cəmi</span><b id="sum-total">—</b></div>
        <p class="hint" id="sum-free-hint" hidden></p>
        <p class="hint sum-offer" id="sum-offer-hint" hidden></p>

        <div class="consents">
          <label class="check" id="consent-reminders-row" hidden>
            <input type="checkbox" id="f-consent-reminders" name="consents[event_reminders]" value="1">
            <span>{{ config('crm.consent_wording.event_reminders.text') }}</span>
          </label>
          <label class="check">
            <input type="checkbox" id="f-consent-marketing" name="consents[marketing]" value="1">
            <span>{{ config('crm.consent_wording.marketing.text') }}</span>
          </label>
        </div>

        <div class="form-alert" id="form-alert" role="alert" hidden></div>
        <button class="btn btn-block" type="submit" id="submit-order">Sifarişi göndər</button>
        <p class="hint">Sifariş göndərildikdən sonra təsdiq üçün sizinlə əlaqə saxlayacağıq.</p>
      </aside>
    </form>

    <section class="confirmation" id="confirmation" tabindex="-1" hidden>
      <div class="arch">@include('store.partials.logo', ['symbol' => 'mark', 'class' => 'arch-mark'])</div>
      <p class="eyebrow" id="confirmation-number"></p>
      <h2 class="display">Təşəkkür edirik.</h2>
      <p>Sifarişiniz qəbul edildi. Təsdiq üçün tezliklə sizinlə əlaqə saxlayacağıq.</p>
      <p class="confirmation-total" id="confirmation-total"></p>
      <div class="actions">
        <a class="btn" href="{{ route('shop') }}">Mağazaya qayıt</a>
        <a class="btn btn-outline" id="confirmation-whatsapp" href="{{ route('home') }}" target="_blank" rel="noopener" hidden>WhatsApp-da yazın</a>
      </div>
    </section>

    <template id="line-placeholder">
      <span class="placeholder">@include('store.partials.logo', ['symbol' => 'mark'])</span>
    </template>
  </div>

  <script type="application/json" id="checkout-data">@json($checkout)</script>

@endsection

@push('scripts')
  @vite('resources/js/checkout.js')
@endpush
