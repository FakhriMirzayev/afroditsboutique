/*
 * The shopping cart, kept in the visitor's browser (localStorage "ab_cart")
 * as [{ id, qty }]. Names, prices and stock always come from the server;
 * only product ids and quantities are stored here.
 */

const KEY = 'ab_cart';
export const MAX_QTY = 99;

const listeners = new Set();
let memory = []; // used when the browser refuses localStorage (private mode)

function sanitize(list) {
  if (!Array.isArray(list)) {
    return [];
  }

  const merged = new Map();

  for (const item of list) {
    const id = Number(item && item.id);
    const qty = Number(item && item.qty);

    if (!Number.isInteger(id) || id <= 0 || !Number.isInteger(qty) || qty <= 0) {
      continue;
    }

    merged.set(id, Math.min(MAX_QTY, (merged.get(id) || 0) + qty));
  }

  return [...merged].map(([id, qty]) => ({ id, qty }));
}

function read() {
  try {
    const raw = window.localStorage.getItem(KEY);
    return raw === null ? sanitize(memory) : sanitize(JSON.parse(raw));
  } catch (error) {
    return sanitize(memory);
  }
}

function write(items) {
  const clean = sanitize(items);
  memory = clean;

  try {
    window.localStorage.setItem(KEY, JSON.stringify(clean));
  } catch (error) {
    // Storage unavailable: the cart lives in memory for this page.
  }

  listeners.forEach((listener) => listener(clean));

  return clean;
}

export const cart = {
  items: read,

  count() {
    return read().reduce((sum, item) => sum + item.qty, 0);
  },

  /**
   * Adds qty of a product, never above max (its stock).
   * Returns how many were really added and the new quantity in the cart.
   */
  add(id, qty = 1, max = MAX_QTY) {
    const items = read();
    const limit = Math.max(0, Math.min(MAX_QTY, max));
    const line = items.find((item) => item.id === id);
    const before = line ? line.qty : 0;
    const after = Math.min(limit, before + qty);

    if (line) {
      line.qty = after;
    } else if (after > 0) {
      items.push({ id, qty: after });
    }

    write(items);

    return { added: Math.max(0, after - before), total: after, limited: before + qty > limit };
  },

  set(id, qty) {
    const items = read().filter((item) => item.id !== id || qty > 0);
    const line = items.find((item) => item.id === id);

    if (line) {
      line.qty = Math.min(MAX_QTY, qty);
    } else if (qty > 0) {
      items.push({ id, qty: Math.min(MAX_QTY, qty) });
    }

    write(items);
  },

  remove(id) {
    write(read().filter((item) => item.id !== id));
  },

  replace(items) {
    write(items);
  },

  clear() {
    write([]);
  },

  subscribe(listener) {
    listeners.add(listener);
    return () => listeners.delete(listener);
  },
};

// Another tab changed the cart.
window.addEventListener('storage', (event) => {
  if (event.key === KEY) {
    const items = read();
    listeners.forEach((listener) => listener(items));
  }
});
