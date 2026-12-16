/* Small helpers shared by the storefront scripts. */

const NBSP = ' ';

/** 45 → "45 ₼", 45.5 → "45,50 ₼", 1250 → "1 250 ₼" (same as App\Support\Money). */
export function formatMoney(amount) {
  const value = Math.round(Number(amount) * 100) / 100;
  const whole = Math.abs(value - Math.round(value)) < 0.005;
  const [integer, fraction] = (whole ? String(Math.round(value)) : value.toFixed(2)).split('.');
  const grouped = integer.replace(/\B(?=(\d{3})+(?!\d))/g, NBSP);

  return (fraction ? `${grouped},${fraction}` : grouped) + NBSP + '₼';
}

let toastTimer = null;

/** A short message at the bottom of the screen, optionally with a link. */
export function toast(message, link = null) {
  const element = document.getElementById('toast');

  if (!element) {
    return;
  }

  const text = document.createElement('span');
  text.textContent = message;
  element.replaceChildren(text);

  if (link) {
    const anchor = document.createElement('a');
    anchor.href = link.href;
    anchor.textContent = link.label;
    element.append(anchor);
  }

  element.classList.add('on');
  window.clearTimeout(toastTimer);
  toastTimer = window.setTimeout(() => element.classList.remove('on'), link ? 4200 : 2800);
}
