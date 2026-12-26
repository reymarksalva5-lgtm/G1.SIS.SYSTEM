/* js_app.js - small interactions used on every logged-in page */
(function () {
    // Mobile sidebar open/close
    var toggle = document.getElementById('menuToggle');
    var backdrop = document.getElementById('sidebarBackdrop');
    function setMenu(open) {
        document.body.classList.toggle('menu-open', open);
        if (toggle) toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    if (toggle) toggle.addEventListener('click', function () { setMenu(!document.body.classList.contains('menu-open')); });
    if (backdrop) backdrop.addEventListener('click', function () { setMenu(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setMenu(false); });

    // Dismiss alert boxes
    document.addEventListener('click', function (e) {
        if (e.target.classList.contains('alert-close')) e.target.parentElement.remove();
    });

    // Confirm before dangerous actions: <button data-confirm="Are you sure?">
    document.addEventListener('submit', function (e) {
        var msg = e.submitter && e.submitter.getAttribute('data-confirm');
        if (!msg) msg = e.target.getAttribute('data-confirm');
        if (msg && !window.confirm(msg)) e.preventDefault();
    });

    // Auto-submit filter forms when a <select data-autosubmit> changes
    document.querySelectorAll('select[data-autosubmit]').forEach(function (el) {
        el.addEventListener('change', function () { el.form.submit(); });
    });

    // "Check all" boxes: <input type="checkbox" data-check-all="name">
    document.querySelectorAll('[data-check-all]').forEach(function (master) {
        master.addEventListener('change', function () {
            document.querySelectorAll('input[type=checkbox][name="' + master.dataset.checkAll + '"]')
                .forEach(function (box) { box.checked = master.checked; });
        });
    });

    // Attendance: "Mark all present" button
    var allPresent = document.getElementById('markAllPresent');
    if (allPresent) {
        allPresent.addEventListener('click', function () {
            document.querySelectorAll('input[type=radio][value=present]').forEach(function (r) { r.checked = true; });
        });
    }

    // Student attendance panel clock; reload at school-day rollover to show the new day's records.
    var attendanceClock = document.getElementById('studentAttendanceClock');
    if (attendanceClock) {
        var serverTime = Number(attendanceClock.getAttribute('data-server-time')) * 1000;
        var refreshAt = Number(attendanceClock.getAttribute('data-refresh-at')) * 1000;
        var clientStart = Date.now();
        var clockOptions = {
            weekday: 'long', year: 'numeric', month: 'long', day: 'numeric',
            hour: 'numeric', minute: '2-digit', second: '2-digit'
        };
        var timeZone = attendanceClock.getAttribute('data-time-zone');
        if (timeZone) clockOptions.timeZone = timeZone;
        var clockFormat = new Intl.DateTimeFormat(undefined, clockOptions);
        function updateAttendanceClock() {
            var now = new Date(serverTime + Date.now() - clientStart);
            attendanceClock.textContent = clockFormat.format(now);
            attendanceClock.dateTime = now.toISOString();
            if (now.getTime() >= refreshAt) window.location.reload();
        }
        updateAttendanceClock();
        window.setInterval(updateAttendanceClock, 1000);
    }

    // Print buttons
    document.querySelectorAll('[data-print]').forEach(function (b) {
        b.addEventListener('click', function () { window.print(); });
    });
})();
