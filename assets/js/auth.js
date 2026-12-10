/* JMK FR FOODHOUSE - login / sign-up UI helpers.
 * Server-side validation is authoritative; this file only adds password
 * visibility toggles and the sign-up strength meter. */
(function () {
    'use strict';

    function byId(id) { return document.getElementById(id); }

    function wirePasswordToggles() {
        var buttons = document.querySelectorAll('.toggle-pw');
        Array.prototype.forEach.call(buttons, function (btn) {
            btn.addEventListener('click', function () {
                var input = byId(btn.getAttribute('data-target'));
                if (!input) { return; }
                var show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                btn.textContent = show ? 'Hide' : 'Show';
                btn.setAttribute('aria-pressed', show ? 'true' : 'false');
                btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            });
        });
    }

    function wireStrengthMeter() {
        var input = byId('password');
        var meter = byId('pw-strength');
        if (!input || !meter) { return; }
        input.addEventListener('input', function () {
            var v = input.value, level = 0;
            if (v.length >= 8) { level++; }
            if (/[A-Za-z]/.test(v) && /\d/.test(v)) { level++; }
            if (v.length >= 12 || /[^A-Za-z0-9]/.test(v)) { level++; }
            meter.setAttribute('data-level', String(v ? Math.max(1, level) : 0));
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            wirePasswordToggles();
            wireStrengthMeter();
        });
    } else {
        wirePasswordToggles();
        wireStrengthMeter();
    }
}());
