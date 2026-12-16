/*
 * Admin → WhatsApp → Şablonlar form: shows the fields that apply (header
 * text or image, link example), the rows of the variables used in the text
 * with the sources allowed for the chosen purpose, and a live preview with
 * the example values. Plain text only - nothing is inserted as HTML.
 */
(function () {
  'use strict';

  var form = document.getElementById('template-form');
  if (!form) return;

  var field = function (name) { return form.querySelector('[name="' + name + '"]'); };
  var preview = document.getElementById('wa-preview');
  var part = function (name) { return preview ? preview.querySelector('[data-preview="' + name + '"]') : null; };

  function numbers(text) {
    var found = {};
    var re = /\{\{\s*(\d+)\s*\}\}/g;
    var match;
    while ((match = re.exec(text)) !== null) found[parseInt(match[1], 10)] = true;
    return Object.keys(found).map(Number).sort(function (a, b) { return a - b; });
  }

  function syncHeader() {
    var type = field('header_type').value;
    form.querySelectorAll('[data-header]').forEach(function (el) {
      el.hidden = el.getAttribute('data-header') !== type;
    });
  }

  function syncUrl() {
    var url = field('url_button_url').value || '';
    var dynamic = form.querySelector('[data-dynamic-url]');
    if (dynamic) dynamic.hidden = url.indexOf('{{') === -1;
  }

  function syncVariables() {
    var used = numbers(field('body').value || '');
    var purpose = field('purpose').value;
    var empty = form.querySelector('.crm-var-empty');
    if (empty) empty.hidden = used.length > 0;

    form.querySelectorAll('.crm-var-row').forEach(function (row) {
      var n = parseInt(row.getAttribute('data-var'), 10);
      row.hidden = used.indexOf(n) === -1;

      var select = row.querySelector('select');
      var current = select.options[select.selectedIndex];
      select.querySelectorAll('option[data-purpose]').forEach(function (option) {
        var allowed = option.getAttribute('data-purpose') === purpose;
        option.hidden = !allowed;
        option.disabled = !allowed;
      });
      if (current && current.disabled) select.value = '';
    });
  }

  function example(n) {
    var input = field('variables[' + n + '][example]');
    var value = input ? input.value.trim() : '';
    return value !== '' ? value : '{{' + n + '}}';
  }

  function renderPreview() {
    if (!preview) return;

    var header = part('header');
    var type = field('header_type').value;
    header.textContent = type === 'text' ? field('header_text').value : (type === 'image' ? '[Şəkil]' : '');
    header.hidden = header.textContent === '';
    header.classList.toggle('is-image', type === 'image');

    var body = field('body').value || '';
    part('body').textContent = body.replace(/\{\{\s*(\d+)\s*\}\}/g, function (all, n) { return example(n); }) || '—';

    var footer = part('footer');
    footer.textContent = field('footer').value || '';
    footer.hidden = footer.textContent === '';

    var buttons = part('buttons');
    buttons.textContent = '';
    var urlText = field('url_button_text').value.trim();
    var optOut = field('opt_out_text').value.trim();
    [urlText, optOut].forEach(function (text, index) {
      if (text === '') return;
      var button = document.createElement('span');
      button.className = 'wa-button';
      button.textContent = (index === 0 ? '↗ ' : '') + text;
      buttons.appendChild(button);
    });
    buttons.hidden = buttons.childNodes.length === 0;
  }

  function update() {
    syncHeader();
    syncUrl();
    syncVariables();
    renderPreview();
  }

  form.addEventListener('input', update);
  form.addEventListener('change', update);
  update();
})();
