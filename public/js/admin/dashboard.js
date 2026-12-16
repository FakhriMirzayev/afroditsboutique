'use strict';

const AZ_MONTHS = ["yanvar", "fevral", "mart", "aprel", "may", "iyun", "iyul", "avqust", "sentyabr", "oktyabr", "noyabr", "dekabr"];
const AZ_WEEKDAYS = ["bazar", "bazar ertəsi", "çərşənbə axşamı", "çərşənbə", "cümə axşamı", "cümə", "şənbə"];

function localYmd(date) {
    const pad = n => String(n).padStart(2, "0");
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

// Today's date and three numbers above the board.
function renderDashSummary() {

    const now = new Date();
    const dateEl = document.getElementById("dash-date");

    if (dateEl) {
        dateEl.textContent = `${now.getDate()} ${AZ_MONTHS[now.getMonth()]} ${now.getFullYear()}, ${AZ_WEEKDAYS[now.getDay()]}`;
    }

    const summary = document.getElementById("dash-summary");

    if (!summary) return;

    const today = localYmd(now);
    const open = order => !["completed", "cancelled"].includes(order.status);

    const pending = ORDERS.filter(order => order.status === "pending").length;
    const deliverToday = ORDERS.filter(order => open(order) && String(order.delivery_date || "").slice(0, 10) === today).length;
    const placedToday = ORDERS.filter(order => order.created_at && localYmd(new Date(order.created_at)) === today);
    const revenueToday = placedToday
        .filter(order => order.status !== "cancelled")
        .reduce((sum, order) => sum + Number(order.total_price || 0), 0);

    summary.innerHTML = `
        <div class="dash-stat"><span class="dash-stat-label">Təsdiq gözləyir</span><b>${pending}</b></div>
        <div class="dash-stat"><span class="dash-stat-label">Bu gün çatdırılacaq</span><b>${deliverToday}</b></div>
        <div class="dash-stat"><span class="dash-stat-label">Bu gün gələn sifariş</span><b>${placedToday.length}</b></div>
        <div class="dash-stat"><span class="dash-stat-label">Bu günün məbləği</span><b>₼ ${revenueToday.toFixed(2)}</b></div>
    `;
}

window.renderDashboard = function () {

    renderDashSummary();

    const cols = document.getElementById("dash-cols");

    if (!cols) return;

    const groups = {
        pending: [],
        confirmed: [],
        preparing: [],
        delivering: [],
        completed: [],
        cancelled: []
    };

    ORDERS.forEach(order => {

        if (groups[order.status]) {
            groups[order.status].push(order);
        }

    });

    const titles = {
        pending: "Gözləyir",
        confirmed: "Təsdiqlənib",
        preparing: "Hazırlanır",
        delivering: "Çatdırılır",
        completed: "Tamamlandı",
        cancelled: "Ləğv edildi"
    };

    cols.innerHTML = "";

    Object.keys(groups).forEach(status => {

        const column = document.createElement("div");
        column.className = "dash-col";

        let html = `
            <div class="dash-col-hd">

                <span class="sdot ${status}"></span>

                <span class="dash-col-label">
                    ${titles[status]}
                </span>

                <span class="dash-col-count">
                    ${groups[status].length}
                </span>

            </div>
        `;

        if (groups[status].length === 0) {

            html += `
                <div class="dash-empty">
                    Sifariş yoxdur
                </div>
            `;

        } else {

            groups[status].forEach(order => {

                html += `

                <div class="dash-order"
                    onclick="openPanel(${Number(order.id)})">

                    <div class="dash-order-top">

                        <span class="dash-order-customer">
                            ${esc(order.customer_name)}
                        </span>

                        <span class="dash-order-time">
                            ${esc(order.delivery_time)}
                        </span>

                    </div>

                    <div class="dash-order-product">
                        ${esc(order.recipient_name)}
                    </div>

                    <div class="dash-order-recipient">

                        № ${Number(order.id)} · ₼ ${Number(order.total_price || 0).toFixed(2)}

                    </div>

                </div>

                `;

            });

        }

        column.innerHTML = html;

        cols.appendChild(column);

    });

};