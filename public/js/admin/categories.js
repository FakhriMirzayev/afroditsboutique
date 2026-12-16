'use strict';

function csrfTokenCat() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.content : '';
}

window.renderCategories = function () {

    const list = document.querySelector(".cat-list");

    if (!list) return;

    if (!CATEGORIES.length) {
        list.innerHTML = '<p class="empty">Kateqoriya yoxdur.</p>';
        return;
    }

    const canEdit = !!(window.dashboardData && window.dashboardData.can && window.dashboardData.can.manageProducts);

    list.innerHTML = CATEGORIES.map(category => `

        <div class="card cat-row">

            <div>
                <h3 class="cat-name">${esc(category.name)}</h3>
                <small class="cat-meta">${Number(category.products_count || 0)} məhsul · ${esc(category.slug)}</small>
            </div>

            ${canEdit ? `
            <div class="cat-actions">
                <button class="tb-btn" onclick="editCategory(${Number(category.id)})">Düzəlt</button>
                <button class="tb-btn" onclick="deleteCategory(${Number(category.id)})">Sil</button>
            </div>` : ''}

        </div>

    `).join("");

}

window.editCategory = function (id) {

    window.location.href = `/admin/categories/${id}/edit`;

}

window.deleteCategory = function (id) {

    const category = CATEGORIES.find(c => c.id === id);

    if (!category) return;

    if (!confirm(`"${category.name}" kateqoriyası silinsin?`)) return;

    const formData = new FormData();
    formData.append("_method", "DELETE");

    fetch(`/admin/categories/${id}`, {
        method: "POST",
        headers: {
            "X-CSRF-TOKEN": csrfTokenCat(),
            "Accept": "application/json"
        },
        body: formData
    })
        .then(async response => {

            const body = await response.json().catch(() => null);

            if (!response.ok) {
                throw new Error(body && body.message ? body.message : "Xəta: kateqoriya silinmədi");
            }

            const idx = CATEGORIES.findIndex(c => c.id === id);

            if (idx > -1) {
                CATEGORIES.splice(idx, 1);
            }

            renderCategories();

            if (window.toast) toast("Kateqoriya silindi");

        })
        .catch(error => {

            if (window.toast) toast(error.message || "Xəta: kateqoriya silinmədi");

        });

}
