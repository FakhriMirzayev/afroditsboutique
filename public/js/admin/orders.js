'use strict';

const ORDER_STATUS_LABELS = {
    pending: 'Gözləyir',
    confirmed: 'Təsdiqlənib',
    preparing: 'Hazırlanır',
    delivering: 'Çatdırılır',
    completed: 'Tamamlandı',
    cancelled: 'Ləğv edildi'
};

const ORDER_STATUS_STEPS = ['pending', 'confirmed', 'preparing', 'delivering', 'completed'];

const ORDER_STATUS_NEXT = {
    pending: 'confirmed',
    confirmed: 'preparing',
    preparing: 'delivering',
    delivering: 'completed'
};

const ORDER_STATUS_NEXT_LABEL = {
    pending: 'Təsdiqlə',
    confirmed: 'Hazırlamağa başla',
    preparing: 'Çatdırılmaya göndər',
    delivering: 'Tamamla'
};

function csrfTokenOrders() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.content : '';
}

function moneyFmt(value) {
    return Number(value ?? 0).toFixed(2);
}

function canOrders(permission) {
    return !!(window.dashboardData && window.dashboardData.can && window.dashboardData.can[permission]);
}

// "2026-10-21T00:00:00.000000Z" or "2026-10-21" -> "21.10.2026"
function dateFmt(value) {
    const match = String(value ?? '').match(/^(\d{4})-(\d{2})-(\d{2})/);
    return match ? `${match[3]}.${match[2]}.${match[1]}` : (value || '-');
}

// +994501234567 -> "+994 50 ••• •• 67" for admins who may not see contacts.
function maskedPhone(phone) {
    const digits = String(phone ?? '').replace(/\D/g, '');
    return digits.length === 12 ? `+${digits.slice(0, 3)} ${digits.slice(3, 5)} ••• •• ${digits.slice(10)}` : '•••';
}

// Only digits and a leading "+" survive, so the result is always a valid,
// harmless tel: target no matter what was typed into the phone field.
function telHref(phone) {
    const raw = String(phone ?? '').trim();
    return 'tel:' + (raw.startsWith('+') ? '+' : '') + raw.replace(/\D/g, '');
}

window.openPanel = function (orderId) {

    const order = ORDERS.find(o => o.id === orderId);

    if (!order) return;

    document.getElementById('panel-title').textContent = order.customer_name;
    document.getElementById('panel-id').textContent = '#' + order.id;

    const itemsHtml = (order.items && order.items.length)
        ? order.items.map(item => `
            <div class="info-row">
                <span class="info-label">${esc(item.product_name || (item.product ? item.product.name : 'Məhsul'))}</span>
                <span class="info-val">${esc(item.quantity)} × ₼ ${moneyFmt(item.price)}</span>
            </div>
        `).join('')
        : '<div class="info-row"><span class="info-val">Məhsul məlumatı yoxdur</span></div>';

    let timelineHtml = '';

    if (order.status === 'cancelled') {

        timelineHtml = `<span class="spill cancelled">${ORDER_STATUS_LABELS.cancelled}</span>`;

    } else {

        const curIdx = ORDER_STATUS_STEPS.indexOf(order.status);

        timelineHtml = ORDER_STATUS_STEPS.map((step, i) => {

            const done = i < curIdx;
            const current = i === curIdx;

            return `
                <div class="tl-item">
                    <div class="tl-dot${done ? ' done' : current ? ' current' : ''}"></div>
                    <div class="tl-text">
                        <div class="tl-label" style="color:${done || current ? 'var(--t1)' : 'var(--t3)'}">
                            ${ORDER_STATUS_LABELS[step]}
                        </div>
                        ${done ? '<div class="tl-time">Tamamlandı</div>' : ''}
                    </div>
                </div>
            `;

        }).join('');

    }

    document.getElementById('panel-body').innerHTML = `

        <div class="panel-section">
            <span class="panel-section-label">Çatdırılma</span>
            <div class="info-grid">
                <div class="info-row"><span class="info-label">Alan şəxs</span><span class="info-val">${esc(order.recipient_name || '-')}</span></div>
                <div class="info-row"><span class="info-label">Ünvan</span><span class="info-val">${esc(order.delivery_address || '-')}</span></div>
                <div class="info-row"><span class="info-label">Tarix</span><span class="info-val">${esc(dateFmt(order.delivery_date))}</span></div>
                <div class="info-row"><span class="info-label">Saat</span><span class="info-val">${esc(order.delivery_time || '-')}</span></div>
                <div class="info-row"><span class="info-label">Status</span><span class="info-val"><span class="spill ${esc(order.status)}">${esc(ORDER_STATUS_LABELS[order.status] || order.status)}</span></span></div>
            </div>
        </div>

        <div class="panel-section">
            <span class="panel-section-label">Müştəri</span>
            <div class="info-grid">
                <div class="info-row"><span class="info-label">Ad</span><span class="info-val">${esc(order.customer_name)}</span></div>
                <div class="info-row"><span class="info-label">Telefon</span><span class="info-val">${canOrders('viewContact')
                    ? `<a href="${esc(telHref(order.customer_phone))}">${esc(order.customer_phone || '-')}</a>`
                    : esc(maskedPhone(order.customer_phone))}</span></div>
            </div>
        </div>

        <div class="panel-section">
            <span class="panel-section-label">Məhsullar</span>
            <div class="info-grid">
                ${itemsHtml}
                ${Number(order.discount_amount) > 0 ? `<div class="info-row"><span class="info-label">${esc(order.discount_percent ? 'İlk sifariş endirimi · ' + order.discount_percent + '%' : 'Endirim')}</span><span class="info-val">− ₼ ${moneyFmt(order.discount_amount)}</span></div>` : ''}
                ${Number(order.delivery_fee) > 0 ? `<div class="info-row"><span class="info-label">Çatdırılma</span><span class="info-val">₼ ${moneyFmt(order.delivery_fee)}</span></div>` : ''}
                <div class="info-row"><span class="info-label">Cəmi</span><span class="info-val">₼ ${moneyFmt(order.total_price)}</span></div>
            </div>
        </div>

        ${order.card_message ? `
        <div class="panel-section">
            <span class="panel-section-label">Kart mesajı</span>
            <div class="info-grid">
                <div class="info-row"><span class="info-val note" style="text-align:left;white-space:pre-line">${esc(order.card_message)}</span></div>
            </div>
        </div>` : ''}

        <div class="panel-section">
            <span class="panel-section-label">Status xətti</span>
            <div class="timeline">${timelineHtml}</div>
        </div>

    `;

    const next = ORDER_STATUS_NEXT[order.status];
    const urls = (window.dashboardData && window.dashboardData.urls) || {};

    document.getElementById('panel-ft').innerHTML = `
        ${canOrders('viewContact') ? `
        <button class="panel-btn panel-btn-g" onclick="callCustomer(${Number(order.id)})">
            <i class="ti ti-phone"></i>Zəng et
        </button>` : ''}
        ${canOrders('viewCustomers') && order.customer_id && urls.customers ? `
        <a class="panel-btn panel-btn-g" href="${esc(urls.customers + '/' + Number(order.customer_id))}">
            <i class="ti ti-user"></i>Müştəri
        </a>` : ''}
        ${urls.orders ? `
        <a class="panel-btn panel-btn-g" href="${esc(urls.orders + '/' + Number(order.id))}">
            <i class="ti ti-file-text"></i>Ətraflı
        </a>` : ''}
        ${!canOrders('manageOrders') ? '' : next
            ? `<button class="panel-btn panel-btn-p" onclick="advanceStatus(${Number(order.id)})"><i class="ti ti-arrow-right"></i>${ORDER_STATUS_NEXT_LABEL[order.status]}</button>`
            : `<button class="panel-btn panel-btn-g" style="opacity:.5" disabled>${order.status === 'cancelled' ? 'Ləğv edilib' : 'Tamamlandı'}</button>`
        }
    `;

    document.getElementById('order-panel').classList.add('open');
    document.getElementById('panel-bg').classList.add('on');
    document.body.style.overflow = 'hidden';

}

window.closePanel = function () {

    const panel = document.getElementById('order-panel');
    const bg = document.getElementById('panel-bg');

    if (panel) panel.classList.remove('open');
    if (bg) bg.classList.remove('on');

    document.body.style.overflow = '';

}

// Takes the order id (not the raw phone string) so customer input is never
// placed inside an inline onclick="..." attribute.
window.callCustomer = function (orderId) {

    const order = ORDERS.find(o => o.id === orderId);

    if (!order || !order.customer_phone) return;

    window.location.href = telHref(order.customer_phone);

}

window.advanceStatus = function (orderId) {

    const order = ORDERS.find(o => o.id === orderId);

    if (!order) return;

    const next = ORDER_STATUS_NEXT[order.status];

    if (!next) return;

    fetch('/admin/orders/' + orderId + '/status', {
        method: 'PATCH',
        headers: {
            'X-CSRF-TOKEN': csrfTokenOrders(),
            'Content-Type': 'application/json',
            'Accept': 'application/json'
        },
        body: JSON.stringify({ status: next })
    })
        .then(response => {

            if (!response.ok) {
                throw new Error('Status dəyişdirilmədi');
            }

            return response.json();

        })
        .then(() => {

            order.status = next;

            if (window.toast) toast('Status dəyişdirildi: ' + ORDER_STATUS_LABELS[next]);

            closePanel();

            if (window.renderDashboard && window.currentView === 'dashboard') {
                renderDashboard();
            }

        })
        .catch(() => {

            if (window.toast) toast('Xəta: status dəyişdirilmədi');

        });

}

document.addEventListener('keydown', function (e) {

    if (e.key === 'Escape') {
        closePanel();
    }

});
