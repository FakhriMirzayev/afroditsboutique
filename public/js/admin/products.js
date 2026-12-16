'use strict';

const productModal = document.getElementById("productModal");
const productForm = document.getElementById("productForm");
const productModalTitle = document.getElementById("productModalTitle");
const productIdInput = document.getElementById("product_id");
const imageInput = document.getElementById("productImage");
const imagePreview = document.getElementById("imagePreview");

// Editing the catalogue needs the manage_products permission (checked again by the server).
function canManageProducts() {
    return !!(window.dashboardData && window.dashboardData.can && window.dashboardData.can.manageProducts);
}

function csrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.content : '';
}

window.renderProducts = function () {

    const list = document.getElementById("product-list");

    if (!list) return;

    if (!PRODUCTS.length) {
        list.innerHTML = '<div class="empty">Məhsul yoxdur.</div>';
        return;
    }

    list.innerHTML = PRODUCTS.map(p => `

        <div class="product-row" data-id="${Number(p.id)}">

            <div class="product-thumb">
                ${p.image_url
                    ? `<img src="${esc(p.image_url)}" alt="${esc(p.name)}">`
                    : `<i class="ti ti-photo-off" style="font-size:20px;color:var(--t3)"></i>`}
            </div>

            <div class="product-info">
                <div class="product-name">${esc(p.name)}</div>
                <div class="product-meta">
                    <span>${esc(p.category ? p.category.name : '')}</span>
                    <span>Stok: ${esc(p.stock)}</span>
                    <span class="product-avail ${p.is_active ? 'avail-on' : 'avail-off'}">
                        ${p.is_active ? 'Aktiv' : 'Deaktiv'}
                    </span>
                </div>
            </div>

            <div class="product-price">₼ ${Number(p.price).toFixed(2)}</div>

            ${canManageProducts() ? `
            <button type="button" class="icon-btn" title="Redaktə et"
                onclick="event.stopPropagation();editProduct(${Number(p.id)})">
                <i class="ti ti-edit"></i>
            </button>

            <button type="button" class="icon-btn danger" title="Sil"
                onclick="event.stopPropagation();deleteProduct(${Number(p.id)})">
                <i class="ti ti-trash"></i>
            </button>` : ''}

        </div>

    `).join("");

}

function clearFieldErrors() {

    productForm.querySelectorAll('.field-error').forEach(el => el.remove());
    productForm.querySelectorAll('.has-error').forEach(el => el.classList.remove('has-error'));

}

function showFieldErrors(errors) {

    clearFieldErrors();

    let firstInvalid = null;

    Object.entries(errors).forEach(([field, messages]) => {

        const input = productForm.querySelector(`[name="${field}"]`);

        if (!input) return;

        input.classList.add('has-error');

        const note = document.createElement('span');
        note.className = 'field-error';
        note.textContent = messages[0];

        (input.closest('.form-group') || input.parentNode).appendChild(note);

        if (!firstInvalid) firstInvalid = input;

    });

    if (firstInvalid) {
        if (typeof firstInvalid.scrollIntoView === 'function') {
            firstInvalid.scrollIntoView({ block: 'center', behavior: 'smooth' });
        }
        firstInvalid.focus({ preventScroll: true });
    }

}

function resetProductForm() {

    productForm.reset();
    productIdInput.value = "";

    clearFieldErrors();
    hideModalError();

    imagePreview.src = "";
    imagePreview.style.display = "none";

}

window.openProductModal = function () {

    if (!productModal) return;

    productModalTitle.textContent = "Yeni məhsul";
    resetProductForm();

    productModal.classList.add("active");
    document.body.style.overflow = "hidden";

}

window.editProduct = function (id) {

    const product = PRODUCTS.find(p => p.id === id);

    if (!product || !productModal) return;

    productModalTitle.textContent = "Məhsulu redaktə et";
    resetProductForm();

    productIdInput.value = product.id;

    const setVal = (name, value) => {
        const el = productForm.querySelector(`[name="${name}"]`);
        if (el) el.value = value ?? "";
    };

    setVal("name", product.name);
    setVal("category_id", product.category_id);
    setVal("price", product.price);
    setVal("old_price", product.old_price);
    setVal("stock", product.stock);
    setVal("badge", product.badge);
    setVal("description", product.description);

    const featuredEl = productForm.querySelector('[name="featured"]');
    if (featuredEl) featuredEl.checked = !!product.featured;

    const activeEl = productForm.querySelector('[name="is_active"]');
    if (activeEl) activeEl.checked = !!product.is_active;

    if (product.image_url) {
        imagePreview.src = product.image_url;
        imagePreview.style.display = "block";
    }

    productModal.classList.add("active");
    document.body.style.overflow = "hidden";

}

window.deleteProduct = function (id) {

    const product = PRODUCTS.find(p => p.id === id);

    if (!product) return;

    if (!confirm(`"${product.name}" silinsin?`)) return;

    const formData = new FormData();
    formData.append("_method", "DELETE");

    fetch(`/admin/products/${id}`, {
        method: "POST",
        headers: {
            "X-CSRF-TOKEN": csrfToken(),
            "Accept": "application/json"
        },
        body: formData
    })
        .then(async response => {

            const body = await response.json().catch(() => null);

            if (!response.ok) {
                throw new Error(body && body.message ? body.message : "Xəta: məhsul silinmədi");
            }

            const idx = PRODUCTS.findIndex(p => p.id === id);

            if (idx > -1) {
                PRODUCTS.splice(idx, 1);
            }

            renderProducts();

            if (window.toast) toast("Məhsul silindi");

        })
        .catch(error => {

            if (window.toast) toast(error.message || "Xəta: məhsul silinmədi");

        });

}

window.closeProductModal = function () {

    if (!productModal) return;

    productModal.classList.remove("active");

    document.body.style.overflow = "";

    resetProductForm();

}

document.addEventListener("keydown", function (e) {

    if (e.key === "Escape") {

        closeProductModal();

    }

});

productModal?.addEventListener("click", function (e) {

    if (e.target === productModal) {

        closeProductModal();

    }

});

imageInput?.addEventListener("change", function () {

    const file = this.files[0];

    if (!file) return;

    const reader = new FileReader();

    reader.onload = function (e) {

        imagePreview.src = e.target.result;

        imagePreview.style.display = "block";

    }

    reader.readAsDataURL(file);

});

// `detail` is a string or an array of lines. Everything is escaped: server
// messages can echo user input (e.g. a product name) back into this box.
function showModalError(message, detail) {

    let box = document.getElementById('product-form-error');

    if (!box) {
        box = document.createElement('div');
        box.id = 'product-form-error';
        box.className = 'form-error-box';
        const content = productForm.querySelector('.modal-content');
        content.insertBefore(box, content.firstChild);
    }

    const lines = (Array.isArray(detail) ? detail : [detail]).filter(Boolean);

    box.innerHTML = '<strong>' + esc(message) + '</strong>'
        + (lines.length
            ? '<div class="form-error-detail">' + lines.map(line => esc(line)).join('<br>') + '</div>'
            : '');

    if (typeof box.scrollIntoView === 'function') {
        box.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }

}

function hideModalError() {

    const box = document.getElementById('product-form-error');

    if (box) box.remove();

}

// Delegated on document so the handler works no matter when the modal
// enters the DOM, and cannot be lost if the markup is re-rendered.
document.addEventListener('submit', async function (e) {

    const form = e.target;

    if (!form || form.id !== 'productForm') return;

    e.preventDefault();

    hideModalError();
    clearFieldErrors();

    const id = productIdInput.value;
    const isEdit = !!id;

    const formData = new FormData(form);

    if (isEdit) {
        formData.append('_method', 'PUT');
    }

    // Fall back to the form's own action if the data attribute is missing
    // (e.g. a stale compiled Blade view), then to the known route.
    const url = isEdit
        ? '/admin/products/' + id
        : (form.dataset.storeUrl || form.getAttribute('action') || '/admin/products');

    const submitBtn = form.querySelector('button[type="submit"]');
    const originalLabel = submitBtn ? submitBtn.innerHTML : '';

    if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.innerHTML = 'Yadda saxlanılır…';
    }

    try {

        const response = await fetch(url, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            body: formData,
            credentials: 'same-origin',
            redirect: 'follow'
        });

        // Read as text first: a 500 page or a login redirect is HTML, not JSON,
        // and blindly calling response.json() would hide the real reason.
        const raw = await response.text();

        let data = null;
        try { data = JSON.parse(raw); } catch (_) { /* not JSON */ }

        if (response.status === 422) {
            if (data && data.errors) showFieldErrors(data.errors);
            showModalError(
                'Məlumatlar düzgün deyil (422)',
                data && data.errors
                    ? Object.values(data.errors).map(m => m[0])
                    : 'Sahələri yoxla.'
            );
            return;
        }

        if (response.status === 419) {
            showModalError('Sessiya bitib (419)', 'Səhifəni yenilə (Ctrl+Shift+R) və yenidən cəhd et.');
            return;
        }

        if (response.status === 401 || response.status === 403
            || /name="email"|admin\/login/.test(raw)) {
            showModalError('Giriş sessiyası bitib', 'Yenidən admin panelə daxil ol.');
            return;
        }

        if (!response.ok) {
            let hint = '';

            if (data && (data.message || data.exception)) {
                hint = [data.message, data.exception, data.file && (data.file + ':' + data.line)]
                    .filter(Boolean);
            } else {
                // Laravel's HTML error page: the exception message is in <title>.
                const title = raw.match(/<title[^>]*>([\s\S]*?)<\/title>/i);
                hint = title
                    ? title[1].trim()
                    : raw
                        .replace(/<script[\s\S]*?<\/script>/gi, '')
                        .replace(/<style[\s\S]*?<\/style>/gi, '')
                        .replace(/<[^>]+>/g, ' ')
                        .replace(/\s+/g, ' ')
                        .trim()
                        .slice(0, 300);
            }

            showModalError('Server xətası (' + response.status + ')', hint || 'Ətraflı üçün storage/logs/laravel.log');
            return;
        }

        if (!data || !data.product) {
            // Saved, but the response was not the expected JSON: reload so the
            // list is guaranteed to reflect the database.
            window.location.reload();
            return;
        }

        if (isEdit) {
            const idx = PRODUCTS.findIndex(p => p.id === data.product.id);
            if (idx > -1) PRODUCTS[idx] = data.product;
        } else {
            PRODUCTS.unshift(data.product);
        }

        renderProducts();
        closeProductModal();

        if (window.toast) toast(data.message || 'Yadda saxlanıldı');

    } catch (err) {

        showModalError('Şəbəkə xətası', err && err.message ? err.message : 'Serverə qoşulmaq alınmadı.');

    } finally {

        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalLabel;
        }

    }

});
