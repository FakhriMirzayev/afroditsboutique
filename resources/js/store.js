/* Storefront behaviour on every page: cart count, add to cart, menu, header. */

import { cart, MAX_QTY } from './cart-store';
import { toast } from './ui';

const cartUrl = document.body.dataset.cartUrl || '/cart';

/* ── Cart count in the header ─────────────────────────────────────── */

function renderCount() {
  const count = cart.count();

  document.querySelectorAll('[data-cart-count]').forEach((badge) => {
    badge.textContent = count > 99 ? '99+' : String(count);
    badge.hidden = count === 0;
  });
}

renderCount();
cart.subscribe(renderCount);

/* ── Add to cart ──────────────────────────────────────────────────── */

document.addEventListener('click', (event) => {
  const button = event.target.closest('[data-add-to-cart]');

  if (!button) {
    return;
  }

  const id = Number(button.dataset.id);
  const max = Math.min(MAX_QTY, Number(button.dataset.max) || MAX_QTY);
  const scope = button.closest('[data-product]');
  const quantity = scope ? Number(scope.querySelector('[data-qty-value]')?.textContent) || 1 : 1;
  const result = cart.add(id, quantity, max);

  if (result.added === 0) {
    toast(`Bu məhsuldan stokda ${max} ədəd var və hamısı artıq səbətinizdədir.`, { href: cartUrl, label: 'Səbətə keç' });
    return;
  }

  if (result.limited) {
    toast(`Stokda ${max} ədəd var — səbətinizdə ${result.total} ədəd oldu.`, { href: cartUrl, label: 'Səbətə keç' });
  } else {
    toast(`«${button.dataset.name}» səbətə əlavə edildi.`, { href: cartUrl, label: 'Səbətə keç' });
  }

  button.classList.add('done');
  window.setTimeout(() => button.classList.remove('done'), 1400);
});

/* ── Quantity on the product page ─────────────────────────────────── */

document.querySelectorAll('[data-qty]').forEach((box) => {
  const output = box.querySelector('[data-qty-value]');
  const max = Math.max(1, Math.min(MAX_QTY, Number(box.dataset.max) || MAX_QTY));

  box.addEventListener('click', (event) => {
    const step = event.target.closest('[data-step]');

    if (!step) {
      return;
    }

    const next = (Number(output.textContent) || 1) + Number(step.dataset.step);
    output.textContent = String(Math.min(max, Math.max(1, next)));
  });
});

/* ── Categories behind the three-line button ──────────────────────── */

const catalog = document.getElementById('catalog');
const catalogBackdrop = document.querySelector('.catalog-backdrop');
const catalogButtons = document.querySelectorAll('[data-catalog-toggle]');
let lastFocus = null;

function setCatalog(open) {
  if (!catalog) {
    return;
  }

  catalog.hidden = !open;

  if (catalogBackdrop) {
    catalogBackdrop.hidden = !open;
  }

  document.body.classList.toggle('catalog-open', open);
  catalogButtons.forEach((button) => button.setAttribute('aria-expanded', String(open)));

  if (open) {
    lastFocus = document.activeElement;
    catalog.querySelector('a, button')?.focus();
  } else if (lastFocus) {
    lastFocus.focus();
    lastFocus = null;
  }
}

catalogButtons.forEach((button) => {
  button.addEventListener('click', () => setCatalog(catalog?.hidden !== false));
});

document.querySelectorAll('[data-catalog-close]').forEach((closer) => {
  closer.addEventListener('click', () => setCatalog(false));
});

// Same-page links (#xususi-gunler) do not reload the page, so close it here.
catalog?.querySelectorAll('a').forEach((link) => {
  link.addEventListener('click', () => setCatalog(false));
});

document.addEventListener('keydown', (event) => {
  if (event.key === 'Escape' && document.body.classList.contains('catalog-open')) {
    setCatalog(false);
  }
});

/* ── Hero slider (home page) ──────────────────────────────────────── */

const hero = document.querySelector('[data-hero]');

if (hero) {
  const slides = [...hero.querySelectorAll('[data-hero-slide]')];
  const dots = [...hero.querySelectorAll('[data-hero-dot]')];
  const calm = window.matchMedia('(prefers-reduced-motion: reduce)');
  let index = 0;
  let timer = 0;

  const show = (next) => {
    index = (next + slides.length) % slides.length;

    slides.forEach((slide, i) => {
      slide.classList.toggle('on', i === index);
      slide.setAttribute('aria-hidden', String(i !== index));
    });

    dots.forEach((dot, i) => {
      dot.classList.toggle('on', i === index);
      dot.setAttribute('aria-current', String(i === index));
    });
  };

  const play = () => {
    window.clearInterval(timer);

    if (slides.length > 1 && !calm.matches) {
      timer = window.setInterval(() => show(index + 1), 6000);
    }
  };

  dots.forEach((dot, i) => dot.addEventListener('click', () => {
    show(i);
    play();
  }));

  hero.querySelectorAll('[data-hero-step]').forEach((button) => {
    button.addEventListener('click', () => {
      show(index + Number(button.dataset.heroStep));
      play();
    });
  });

  // Swipe on a touch screen.
  let startX = null;

  hero.addEventListener('touchstart', (event) => {
    startX = event.changedTouches[0].clientX;
  }, { passive: true });

  hero.addEventListener('touchend', (event) => {
    if (startX === null) {
      return;
    }

    const moved = event.changedTouches[0].clientX - startX;
    startX = null;

    if (Math.abs(moved) > 45) {
      show(index + (moved < 0 ? 1 : -1));
      play();
    }
  }, { passive: true });

  hero.addEventListener('mouseenter', () => window.clearInterval(timer));
  hero.addEventListener('mouseleave', play);
  calm.addEventListener('change', play);

  show(0);
  play();
}

/* ── Header border once the page scrolls ──────────────────────────── */

const header = document.getElementById('site-header');

if (header) {
  const update = () => header.classList.toggle('scrolled', window.scrollY > 8);
  update();
  window.addEventListener('scroll', update, { passive: true });
}

/* ── Catalogue: sort applies at once, search icon focuses the field ─ */

document.querySelectorAll('select[data-autosubmit]').forEach((select) => {
  select.addEventListener('change', () => {
    const form = select.form;

    if (form) {
      form.requestSubmit ? form.requestSubmit() : form.submit();
    }
  });
});

function focusSearch() {
  if (window.location.hash === '#axtar') {
    document.getElementById('axtar')?.focus();
  }
}

focusSearch();
window.addEventListener('hashchange', focusSearch);
