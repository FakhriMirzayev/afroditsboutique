/*
 * Campaign form: shows the text fields the chosen template asks the
 * campaign to fill in, the image field for templates with an image header,
 * and the filters of the chosen audience. Plain text only.
 */
(function () {
  'use strict';

  var form = document.getElementById('campaign-form');
  if (!form) return;

  var config = {};
  try { config = JSON.parse(form.getAttribute('data-config') || '{}'); } catch (e) { config = {}; }
  var templates = config.templates || {};

  function syncTemplate() {
    var select = form.querySelector('[name="message_template_id"]');
    var data = templates[select.value] || null;

    form.querySelectorAll('[data-template-only]').forEach(function (el) { el.hidden = !data; });
    form.querySelectorAll('[data-no-template]').forEach(function (el) { el.hidden = !!data; });

    var body = form.querySelector('[data-template-body]');
    if (body) body.textContent = data ? data.body : '';

    var texts = data ? data.texts : [];
    form.querySelectorAll('[data-text-var]').forEach(function (el) {
      var n = parseInt(el.getAttribute('data-text-var'), 10);
      var input = el.querySelector('input');
      el.hidden = texts.indexOf(n) === -1;
      if (input) input.disabled = el.hidden;
    });

    var image = form.querySelector('[data-image-field]');
    if (image) image.hidden = !(data && data.image) && !image.querySelector('img');

    var hint = form.querySelector('[data-link-hint]');
    if (hint) {
      var text = '';
      if (data && data.dynamicUrl) text = 'Şablonun düyməsi kampaniyanın linkini açır: link «' + data.dynamicUrl + '» ilə başlamalıdır (bu saytın məhsulunu seçin).';
      else if (data && data.link) text = 'Şablonun mətnində kampaniyanın linki var: məhsul seçin və ya link yazın.';
      hint.textContent = text;
      hint.hidden = text === '';
    }
  }

  function syncAudience() {
    var checked = form.querySelector('[name="audience_type"]:checked');
    var value = checked ? checked.value : '';
    form.querySelectorAll('[data-audience]').forEach(function (el) {
      el.hidden = el.getAttribute('data-audience') !== value;
    });
  }

  form.addEventListener('change', function () { syncTemplate(); syncAudience(); });
  syncTemplate();
  syncAudience();
})();
