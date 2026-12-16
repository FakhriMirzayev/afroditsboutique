/*
 * Cart and checkout page. The cart (ids and quantities) comes from the
 * browser; names, prices and stock come from the page (#checkout-data).
 * The order is placed with POST /api/orders; the server re-checks prices,
 * stock and every field, and decides the total.
 */

import { cart, MAX_QTY } from './cart-store';
import { formatMoney } from './ui';

const dataElement = document.getElementById('checkout-data');

if (dataElement) {
  start(JSON.parse(dataElement.textContent));
}

function start(config) {
  const catalog = new Map(config.catalog.map((product) => [product.id, product]));

  const form = document.getElementById('checkout-form');
  const emptyState = document.getElementById('cart-empty');
  const pageHeader = document.getElementById('cart-hd');
  const lines = document.getElementById('cart-lines');
  const notice = document.getElementById('cart-notice');
  const alertBox = document.getElementById('form-alert');
  const submitButton = document.getElementById('submit-order');
  const confirmation = document.getElementById('confirmation');
  const placeholder = document.getElementById('line-placeholder');

  const subtotalOutput = document.getElementById('sum-subtotal');
  const deliveryRow = document.getElementById('sum-delivery-row');
  const deliveryOutput = document.getElementById('sum-delivery');
  const totalOutput = document.getElementById('sum-total');
  const freeHint = document.getElementById('sum-free-hint');
  const discountRow = document.getElementById('sum-discount-row');
  const discountLabel = document.getElementById('sum-discount-label');
  const discountOutput = document.getElementById('sum-discount');
  const offerHint = document.getElementById('sum-offer-hint');
  const phoneInput = document.getElementById('f-customer_phone');

  const occasionType = form.querySelector('[data-occasion-type]');
  const occasionExtra = document.getElementById('occasion-extra');
  const occasionDate = document.getElementById('occasion-date');
  const occasionDay = document.getElementById('f-occasion_day');
  const occasionMonth = document.getElementById('f-occasion_month');
  const occasionName = document.getElementById('f-occasion_name');
  const remindersRow = document.getElementById('consent-reminders-row');
  const remindersBox = document.getElementById('f-consent-reminders');
  const marketingBox = document.getElementById('f-consent-marketing');

  const submitLabel = submitButton.textContent;
  let submitting = false;
  let placed = false;

  /* ── Cart lines ─────────────────────────────────────────────────── */

  // Drop products that are no longer on sale and cap quantities at stock.
  function reconcile() {
    const items = cart.items();
    const kept = [];
    let changed = false;

    for (const item of items) {
      const product = catalog.get(item.id);

      if (!product || product.stock < 1) {
        changed = true;
        continue;
      }

      const qty = Math.min(item.qty, product.stock, MAX_QTY);
      changed = changed || qty !== item.qty;
      kept.push({ id: item.id, qty });
    }

    if (changed) {
      cart.replace(kept);
      notice.textContent = 'Səbətiniz yeniləndi: bəzi məhsullar artıq satışda deyil və ya stokda azdır.';
      notice.hidden = false;
    }

    return kept;
  }

  function lineElement(item) {
    const product = catalog.get(item.id);
    const line = document.createElement('li');
    line.className = 'line';

    const media = document.createElement('a');
    media.className = 'line-media';
    media.href = product.url;
    media.tabIndex = -1;
    media.setAttribute('aria-hidden', 'true');

    if (product.image) {
      const image = document.createElement('img');
      image.src = product.image;
      image.alt = '';
      image.loading = 'lazy';
      media.append(image);
    } else if (placeholder) {
      media.append(placeholder.content.cloneNode(true));
    }

    const info = document.createElement('div');
    info.className = 'line-info';

    const name = document.createElement('a');
    name.className = 'line-name';
    name.href = product.url;
    name.textContent = product.name;

    const meta = document.createElement('p');
    meta.className = 'line-meta';
    meta.textContent = `${formatMoney(product.price)} · ədəd`;

    const controls = document.createElement('div');
    controls.className = 'line-controls';

    const qty = document.createElement('div');
    qty.className = 'qty';
    qty.append(
      stepButton('−', 'dec', item.id, `${product.name}: azalt`, item.qty <= 1),
      Object.assign(document.createElement('output'), { textContent: String(item.qty) }),
      stepButton('+', 'inc', item.id, `${product.name}: artır`, item.qty >= Math.min(product.stock, MAX_QTY)),
    );

    const remove = document.createElement('button');
    remove.type = 'button';
    remove.className = 'line-remove';
    remove.dataset.action = 'remove';
    remove.dataset.id = String(item.id);
    remove.textContent = 'Sil';
    remove.setAttribute('aria-label', `${product.name}: səbətdən sil`);

    controls.append(qty, remove);
    info.append(name, meta, controls);

    const price = document.createElement('span');
    price.className = 'line-price';
    price.textContent = formatMoney((Math.round(product.price * 100) * item.qty) / 100);

    line.append(media, info, price);

    return line;
  }

  function stepButton(label, action, id, ariaLabel, disabled) {
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = label;
    button.dataset.action = action;
    button.dataset.id = String(id);
    button.disabled = disabled;
    button.setAttribute('aria-label', ariaLabel);
    return button;
  }

  lines.addEventListener('click', (event) => {
    const button = event.target.closest('button[data-action]');

    if (!button) {
      return;
    }

    const id = Number(button.dataset.id);
    const item = cart.items().find((line) => line.id === id);
    const product = catalog.get(id);

    if (!item || !product) {
      return;
    }

    if (button.dataset.action === 'remove') {
      cart.remove(id);
    } else if (button.dataset.action === 'inc') {
      cart.set(id, Math.min(item.qty + 1, product.stock, MAX_QTY));
    } else if (button.dataset.action === 'dec' && item.qty > 1) {
      cart.set(id, item.qty - 1);
    }
  });

  /* ── Totals (the server calculates the same way) ────────────────── */

  function deliveryFee(subtotal) {
    const fee = Math.round((config.delivery.fee || 0) * 100);
    const freeFrom = Math.round((config.delivery.freeFrom || 0) * 100);

    if (fee <= 0 || (freeFrom > 0 && subtotal >= freeFrom)) {
      return 0;
    }

    return fee;
  }

  /*
   * Welcome discount for a first order. The server decides it again from
   * the phone number when the order is placed; this only shows the number
   * the customer is about to pay.
   */
  const offer = config.firstOrder || { enabled: false, percent: 0, minTotal: 0 };
  let offerEligible = false;

  function discountAmount(subtotal) {
    const minimum = Math.round((offer.minTotal || 0) * 100);

    if (!offer.enabled || !offerEligible || subtotal < minimum) {
      return 0;
    }

    return Math.min(subtotal, Math.floor((subtotal * offer.percent) / 100));
  }

  function renderTotals(items) {
    const subtotal = items.reduce((sum, item) => sum + Math.round(catalog.get(item.id).price * 100) * item.qty, 0);
    const discount = discountAmount(subtotal);
    const fee = deliveryFee(subtotal);

    subtotalOutput.textContent = formatMoney(subtotal / 100);
    totalOutput.textContent = formatMoney((subtotal - discount + fee) / 100);

    discountRow.hidden = discount <= 0;
    discountLabel.textContent = `İlk sifariş endirimi · ${offer.percent}%`;
    discountOutput.textContent = '− ' + formatMoney(discount / 100);

    renderOfferHint(subtotal, discount);

    deliveryRow.hidden = !(config.delivery.fee > 0);
    deliveryOutput.textContent = fee === 0 ? 'Pulsuz' : formatMoney(fee / 100);

    const freeFrom = Math.round((config.delivery.freeFrom || 0) * 100);
    const missing = freeFrom - subtotal;
    freeHint.hidden = !(config.delivery.fee > 0 && freeFrom > 0 && missing > 0);
    freeHint.textContent = freeHint.hidden ? '' : `Daha ${formatMoney(missing / 100)} dəyərində məhsul əlavə etsəniz, çatdırılma pulsuz olacaq.`;
  }

  /** The line under the totals that explains the offer. */
  function renderOfferHint(subtotal, discount) {
    if (!offer.enabled || discount > 0) {
      offerHint.hidden = true;
      offerHint.textContent = '';
      return;
    }

    const minimum = Math.round((offer.minTotal || 0) * 100);

    if (offerEligible && minimum > subtotal) {
      offerHint.textContent = `İlk sifariş endirimi (${offer.percent}%) ${formatMoney(minimum / 100)} və yuxarı sifarişlərə aiddir.`;
    } else if (!offerChecked) {
      offerHint.textContent = `İlk sifarişinizdirsə, ${offer.percent}% endirim nömrənizə görə avtomatik tətbiq olunur.`;
    } else {
      offerHint.textContent = '';
    }

    offerHint.hidden = offerHint.textContent === '';
  }

  /*
   * Asks the server whether this number has ordered before. Only the
   * number is sent (in the body), and the answer is a yes/no.
   */
  let offerChecked = false;
  let offerRequest = 0;

  async function checkOffer() {
    if (!offer.enabled || !phoneInput) {
      return;
    }

    const typed = phoneInput.value.trim();
    const digits = typed.replace(/\D/g, '');

    if (digits.length < 9) {
      offerEligible = false;
      offerChecked = false;
      render();
      return;
    }

    const request = ++offerRequest;

    try {
      const response = await fetch(config.discountUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ phone: typed }),
      });

      if (!response.ok) {
        return;
      }

      const data = await response.json();

      // A slower answer to an older number must not overwrite a newer one.
      if (request !== offerRequest) {
        return;
      }

      offerEligible = Boolean(data.eligible);
      offerChecked = true;
      render();
    } catch {
      // Offline or blocked: the basket simply shows no discount, and the
      // server still applies it when the order is placed.
    }
  }

  if (phoneInput && offer.enabled) {
    let timer = 0;

    phoneInput.addEventListener('input', () => {
      window.clearTimeout(timer);
      timer = window.setTimeout(checkOffer, 400);
    });

    phoneInput.addEventListener('blur', checkOffer);

    if (phoneInput.value.trim() !== '') {
      checkOffer();
    }
  }

  function render() {
    if (placed) {
      return;
    }

    const items = reconcile();

    if (items.length === 0) {
      form.hidden = true;
      emptyState.hidden = false;
      return;
    }

    emptyState.hidden = true;
    form.hidden = false;
    lines.replaceChildren(...items.map(lineElement));
    renderTotals(items);
  }

  render();
  cart.subscribe(render);

  /* ── Special day ────────────────────────────────────────────────── */

  const daysInMonth = (month) => (month === 2 ? 29 : [4, 6, 9, 11].includes(month) ? 30 : 31);

  function syncOccasion() {
    if (!occasionType) {
      return;
    }

    const option = occasionType.selectedOptions[0];
    const chosen = occasionType.value !== '';
    const recurring = chosen && option && option.dataset.recurring === '1';

    occasionExtra.hidden = !chosen;
    occasionDate.hidden = !recurring;

    // 30 February does not exist; 29 February is fine for a yearly date.
    const month = Number(occasionMonth.value);
    const last = month ? daysInMonth(month) : 31;
    [...occasionDay.options].forEach((day) => {
      day.disabled = Number(day.value) > last;
    });
    if (Number(occasionDay.value) > last) {
      occasionDay.value = '';
    }

    const hasDate = recurring && occasionDay.value !== '' && occasionMonth.value !== '';
    remindersRow.hidden = !hasDate;
    if (!hasDate) {
      remindersBox.checked = false;
    }
  }

  if (occasionType) {
    occasionType.addEventListener('change', () => {
      const recipient = form.elements.recipient_name.value.trim();

      if (occasionType.value && !occasionName.value.trim() && recipient) {
        occasionName.value = recipient;
      }

      syncOccasion();
    });
    occasionDay.addEventListener('change', syncOccasion);
    occasionMonth.addEventListener('change', syncOccasion);
    syncOccasion();
  }

  /* ── Errors ─────────────────────────────────────────────────────── */

  function clearErrors() {
    form.querySelectorAll('.field-error').forEach((element) => {
      element.textContent = '';
      element.hidden = true;
    });
    form.querySelectorAll('[aria-invalid="true"]').forEach((element) => {
      element.removeAttribute('aria-invalid');
      element.classList.remove('invalid');
    });
    alertBox.hidden = true;
    alertBox.textContent = '';
  }

  function showFieldError(key, message) {
    const target = form.querySelector(`[data-error-for="${CSS.escape(key)}"]`);

    if (!target) {
      return false;
    }

    target.textContent = message;
    target.hidden = false;

    const field = form.querySelector(`[data-field="${CSS.escape(key)}"]`);
    if (field) {
      field.classList.add('invalid');
      field.setAttribute('aria-invalid', 'true');
    }

    return true;
  }

  // A field's message disappears as soon as the visitor corrects it.
  form.addEventListener('input', (event) => {
    const key = event.target.dataset ? event.target.dataset.field : null;

    if (!key || event.target.getAttribute('aria-invalid') !== 'true') {
      return;
    }

    event.target.removeAttribute('aria-invalid');
    event.target.classList.remove('invalid');

    const message = form.querySelector(`[data-error-for="${CSS.escape(key)}"]`);
    if (message) {
      message.hidden = true;
      message.textContent = '';
    }
  });

  function showAlert(message) {
    alertBox.textContent = message;
    alertBox.hidden = false;
  }

  function focusFirstError() {
    const field = form.querySelector('[aria-invalid="true"]');
    const target = field || form.querySelector('.field-error:not([hidden])') || alertBox;

    target.scrollIntoView({ behavior: 'smooth', block: 'center' });

    if (field) {
      field.focus({ preventScroll: true });
    }
  }

  function showServerErrors(errors) {
    const unplaced = [];

    for (const [key, messages] of Object.entries(errors)) {
      const message = Array.isArray(messages) ? messages[0] : String(messages);
      const fieldKey = key.startsWith('items') ? 'items' : key;

      if (!showFieldError(fieldKey, message)) {
        unplaced.push(message);
      }
    }

    if (unplaced.length) {
      showAlert(unplaced.join(' '));
    }
  }

  /* ── Submit ─────────────────────────────────────────────────────── */

  const value = (name) => (form.elements[name] ? form.elements[name].value.trim() : '');

  function collect(items) {
    const payload = {
      customer_name: value('customer_name'),
      customer_phone: value('customer_phone'),
      recipient_name: value('recipient_name') || null,
      recipient_phone: value('recipient_phone') || null,
      delivery_address: value('delivery_address'),
      delivery_date: value('delivery_date'),
      delivery_time: value('delivery_time'),
      card_message: value('card_message') || null,
      items: items.map((item) => ({ id: item.id, qty: item.qty })),
      consents: {
        marketing: marketingBox.checked,
        event_reminders: !remindersRow.hidden && remindersBox.checked,
      },
    };

    if (occasionType && occasionType.value) {
      const occasion = { event_type_id: Number(occasionType.value) };
      const name = value('occasion[recipient_name]');
      const relationship = value('occasion[relationship]');

      if (name) {
        occasion.recipient_name = name;
      }
      if (relationship) {
        occasion.relationship = relationship;
      }
      if (!occasionDate.hidden && occasionDay.value && occasionMonth.value) {
        occasion.day = Number(occasionDay.value);
        occasion.month = Number(occasionMonth.value);
      }

      payload.occasion = occasion;
    }

    return payload;
  }

  function validate(payload) {
    let valid = true;
    const fail = (key, message) => {
      showFieldError(key, message);
      valid = false;
    };

    if (!payload.customer_name) {
      fail('customer_name', 'Adınızı yazın.');
    }

    const phoneDigits = payload.customer_phone.replace(/\D/g, '');
    if (!payload.customer_phone) {
      fail('customer_phone', 'Mobil nömrənizi yazın.');
    } else if (phoneDigits.length < 9) {
      fail('customer_phone', 'Nömrəni tam yazın, məsələn: 050 123 45 67.');
    }

    if (!payload.delivery_address) {
      fail('delivery_address', 'Çatdırılma ünvanını yazın.');
    }

    if (!payload.delivery_date) {
      fail('delivery_date', 'Çatdırılma tarixini seçin.');
    } else if (payload.delivery_date < config.minDate) {
      fail('delivery_date', 'Çatdırılma tarixi bugündən əvvəl ola bilməz.');
    }

    if (!payload.delivery_time) {
      fail('delivery_time', 'Çatdırılma saatını qeyd edin.');
    }

    if (occasionType && occasionType.value && !occasionDate.hidden) {
      if (occasionDay.value && !occasionMonth.value) {
        fail('occasion.month', 'Tarix üçün ayı da seçin.');
      }
      if (occasionMonth.value && !occasionDay.value) {
        fail('occasion.day', 'Tarix üçün günü də seçin.');
      }
    }

    return valid;
  }

  function showConfirmation(order) {
    placed = true;
    form.hidden = true;
    emptyState.hidden = true;
    notice.hidden = true;
    if (pageHeader) {
      pageHeader.hidden = true;
    }

    document.getElementById('confirmation-number').textContent = `Sifariş № ${order.id}`;
    document.getElementById('confirmation-total').textContent = Number(order.discount) > 0
      ? `${order.discount_label || 'Endirim'}: − ${formatMoney(Number(order.discount))} · Cəmi: ${formatMoney(Number(order.total))}`
      : `Cəmi: ${formatMoney(Number(order.total))}`;

    const whatsapp = document.getElementById('confirmation-whatsapp');
    if (config.whatsapp) {
      whatsapp.href = `${config.whatsapp}?text=${encodeURIComponent(`Salam! Sifariş № ${order.id} barədə yazıram.`)}`;
      whatsapp.hidden = false;
    }

    confirmation.hidden = false;
    window.scrollTo({ top: 0 });
    confirmation.focus({ preventScroll: true });
  }

  form.addEventListener('submit', async (event) => {
    event.preventDefault();

    if (submitting) {
      return;
    }

    clearErrors();

    const items = reconcile();

    if (items.length === 0) {
      render();
      return;
    }

    const payload = collect(items);

    if (!validate(payload)) {
      focusFirstError();
      return;
    }

    submitting = true;
    submitButton.disabled = true;
    submitButton.textContent = 'Göndərilir…';

    try {
      const response = await fetch(config.orderUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(payload),
      });

      let body = null;
      try {
        body = await response.json();
      } catch (error) {
        body = null;
      }

      if (response.ok && body && body.success) {
        cart.clear();
        showConfirmation(body.order);
        return;
      }

      if (response.status === 422 && body && body.errors) {
        showServerErrors(body.errors);
      } else {
        showAlert((body && body.message) || 'Sifarişi göndərmək mümkün olmadı. Bir az sonra yenidən cəhd edin.');
      }

      focusFirstError();
    } catch (error) {
      showAlert('Bağlantı alınmadı. İnternet bağlantınızı yoxlayıb yenidən cəhd edin.');
      focusFirstError();
    } finally {
      submitting = false;
      submitButton.disabled = false;
      submitButton.textContent = submitLabel;
    }
  });
}
