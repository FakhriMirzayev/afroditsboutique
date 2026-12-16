'use strict';

window.dashboardData = window.dashboardData || {};

window.PRODUCTS = dashboardData.products || [];
window.ORDERS = dashboardData.orders || [];
window.CATEGORIES = dashboardData.categories || [];

window.currentView = "dashboard";

const TITLES = {
    dashboard: "Bu gün",
    orders: "Sifarişlər",
    products: "Məhsullar",
    categories: "Kateqoriyalar"
};

window.showView = function (name) {

    if (!document.getElementById("view-" + name)) {
        name = "dashboard";
    }

    document.querySelectorAll(".view").forEach(v => {
        v.classList.remove("active");
    });

    document.getElementById("view-" + name).classList.add("active");

    document.querySelectorAll(".nav-link").forEach(link => {
        link.classList.toggle("active", link.dataset.view === name);
    });

    document.getElementById("topbar-title").textContent = TITLES[name] ?? name;

    currentView = name;

    if (window.renderDashboard && name === "dashboard")
        renderDashboard();

    if (window.renderProducts && name === "products")
        renderProducts();

    if (window.renderCategories && name === "categories")
        renderCategories();

}

document.addEventListener("DOMContentLoaded", () => {

    // Sidebar links are real links (they also work from the CRM pages); on
    // this page, the ones that have a view here just switch to it.
    document.querySelectorAll(".nav-link[data-view]").forEach(link => {
        link.addEventListener("click", e => {
            if (!document.getElementById("view-" + link.dataset.view)) return;
            e.preventDefault();
            showView(link.dataset.view);
            history.replaceState(null, "", "#" + link.dataset.view);
            if (window.closeMobNav) closeMobNav();
        });
    });

    // /admin/dashboard#products opens the products view directly.
    showView(location.hash.slice(1) || "dashboard");

});
