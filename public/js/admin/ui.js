'use strict';

/*
 | Escapes a value for safe use inside HTML text and quoted attributes.
 | Every customer- or admin-entered field (names, phones, addresses, card
 | messages, product names...) must pass through this before it is put into
 | innerHTML, otherwise a value such as <img src=x onerror=...> typed at
 | checkout would run inside the admin panel (stored XSS).
 | Loaded first by admin/dashboard.blade.php so every admin script can use it.
 */
window.esc = function (value) {

    if (value === null || value === undefined) return '';

    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

};

window.toast = function (message) {
    const toast = document.getElementById('toast');
    const text = document.getElementById('toast-msg');

    if (!toast || !text) return;

    text.textContent = message;

    toast.classList.add('on');

    clearTimeout(window.toastTimer);

    window.toastTimer = setTimeout(() => {
        toast.classList.remove('on');
    }, 2500);
};

window.updateClock = function () {

    const clock = document.getElementById('clock');

    if (!clock) return;

    clock.textContent = new Date().toLocaleTimeString('az-AZ', {
        hour: '2-digit',
        minute: '2-digit'
    });

};

updateClock();

setInterval(updateClock,10000);

window.toggleMobNav=function(){

    document.getElementById('sidebar').classList.toggle('mob-open');

    document.getElementById('mob-nav-bg').classList.toggle('on');

}

window.closeMobNav=function(){

    document.getElementById('sidebar').classList.remove('mob-open');

    document.getElementById('mob-nav-bg').classList.remove('on');

}