/* =====================================================================
   File: medicare/assets/js/admin.js
   Admin panel behaviour: sidebar, flash auto-hide, delete confirmation,
   image preview, password visibility and confirm-password matching.
   ===================================================================== */
(function () {
    'use strict';

    /* ---------- mobile sidebar ---------- */
    var sidebar = document.getElementById('adminSidebar');
    var overlay = document.getElementById('adminOverlay');
    var openBtn = document.getElementById('sidebarToggle');
    var closeBtn = document.getElementById('sidebarClose');

    function setSidebar(open) {
        if (!sidebar) return;
        sidebar.classList.toggle('open', open);
        if (overlay) overlay.classList.toggle('show', open);
        document.body.style.overflow = open && window.innerWidth < 992 ? 'hidden' : '';
    }
    if (openBtn) openBtn.addEventListener('click', function () { setSidebar(true); });
    if (closeBtn) closeBtn.addEventListener('click', function () { setSidebar(false); });
    if (overlay) overlay.addEventListener('click', function () { setSidebar(false); });
    window.addEventListener('resize', function () {
        if (window.innerWidth >= 992) setSidebar(false);
    });

    /* ---------- auto hide alerts ---------- */
    window.setTimeout(function () {
        document.querySelectorAll('.admin-alert').forEach(function (el) {
            el.classList.remove('show');
            window.setTimeout(function () { el.remove(); }, 300);
        });
    }, 5500);

    /* ---------- confirm forms / links ---------- */
    document.addEventListener('submit', function (ev) {
        var form = ev.target;
        var msg = form.getAttribute('data-confirm');
        if (msg && !window.confirm(msg)) {
            ev.preventDefault();
        }
    });
    document.addEventListener('click', function (ev) {
        var link = ev.target.closest('[data-confirm]');
        if (link && link.tagName === 'A') {
            if (!window.confirm(link.getAttribute('data-confirm'))) ev.preventDefault();
        }
    });

    /* ---------- image input preview ---------- */
    document.querySelectorAll('[data-preview]').forEach(function (input) {
        input.addEventListener('change', function () {
            var target = document.querySelector(input.getAttribute('data-preview'));
            if (!target) return;
            var file = input.files && input.files[0];
            if (!file) return;
            var reader = new FileReader();
            reader.onload = function (e) { target.src = e.target.result; target.style.display = 'block'; };
            reader.readAsDataURL(file);
        });
    });

    /* ---------- password visibility ---------- */
    document.querySelectorAll('.toggle-pass').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById(btn.getAttribute('data-target'));
            if (!input) return;
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.innerHTML = show ? '<i class="fa-solid fa-eye-slash"></i>' : '<i class="fa-solid fa-eye"></i>';
        });
    });

    /* ---------- confirm password match hint ---------- */
    var pass = document.getElementById('newPassword');
    var confirm = document.getElementById('confirmPassword');
    if (pass && confirm) {
        var check = function () {
            confirm.setCustomValidity(confirm.value && confirm.value !== pass.value ? 'Passwords do not match.' : '');
        };
        pass.addEventListener('input', check);
        confirm.addEventListener('input', check);
    }

    /* ---------- auto submit filter selects ---------- */
    document.querySelectorAll('[data-autosubmit]').forEach(function (el) {
        el.addEventListener('change', function () {
            if (el.form) el.form.submit();
        });
    });
})();
