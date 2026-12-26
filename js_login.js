/* js_login.js - show/hide password, caps-lock hint, prevent double submit */
(function () {
    var pass = document.getElementById('password');
    var toggle = document.getElementById('togglePass');
    var caps = document.getElementById('capsWarning');
    var form = document.getElementById('loginForm');
    var btn = document.getElementById('loginBtn');

    toggle.addEventListener('click', function () {
        var show = pass.type === 'password';
        pass.type = show ? 'text' : 'password';
        toggle.setAttribute('aria-pressed', show ? 'true' : 'false');
        toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        toggle.classList.toggle('on', show);
    });

    pass.addEventListener('keyup', function (e) {
        caps.hidden = !(e.getModifierState && e.getModifierState('CapsLock'));
    });
    pass.addEventListener('blur', function () { caps.hidden = true; });

    form.addEventListener('submit', function (e) {
        if (!form.username.value.trim() || !pass.value) {
            e.preventDefault();
            (form.username.value.trim() ? pass : form.username).focus();
            return;
        }
        btn.disabled = true;
        btn.textContent = 'Signing in…';
    });
})();
