// Sign-up page (lib.php, local_hikmahaccess_extend_signup_form): ticks the password rules while typing, shows a
// strength bar, says whether the two passwords match, and moves "or / Continue with Google" under Create account.
// Plain script run by $PAGE->requires->js_init_code(); the server checks everything again on submit.
(function() {
    var box = document.querySelector('.hk-pwcheck');
    var pw = document.getElementById('id_password');
    var pw2 = document.getElementById('id_hkpassword2');
    var idp = document.querySelector('.hk-signup-idp');
    var buttons = document.getElementById('fgroup_id_buttonar');
    if (idp && buttons) {
        buttons.parentNode.insertBefore(idp, buttons.nextSibling);
    }
    // The form's checks run in the order the fields were first declared (password before the names); after
    // they have run, put focus on the first invalid field as it appears on the page.
    var form = pw ? pw.form : null;
    if (form) {
        form.addEventListener('submit', function() {
            setTimeout(function() {
                var first = form.querySelector('[aria-invalid="true"], .is-invalid');
                if (first && first !== document.activeElement) {
                    first.focus();
                }
            }, 50);
        });
        // Errors rendered by the server (page reloaded): same rule, after Moodle's own focus code has run.
        setTimeout(function() {
            var first = form.querySelector('[aria-invalid="true"], .is-invalid');
            if (first && first !== document.activeElement) {
                first.focus();
            }
        }, 50);
    }
    if (!box || !pw) {
        return;
    }
    var min = parseInt(box.getAttribute('data-minlength'), 10) || 0;
    var tests = {
        length: function(v) {
            return v.length >= min;
        },
        upper: function(v) {
            return /[A-Z]/.test(v);
        },
        lower: function(v) {
            return /[a-z]/.test(v);
        },
        digit: function(v) {
            return /[0-9]/.test(v);
        }
    };
    var items = box.querySelectorAll('[data-rule]');
    var label = box.querySelector('.hk-pwmeter__label');
    var words = (box.getAttribute('data-words') || '').split('|');
    var match = document.createElement('div');
    match.className = 'hk-pwmatch';
    match.setAttribute('aria-live', 'polite');
    if (pw2) {
        pw2.parentNode.appendChild(match);
    }

    var update = function() {
        var v = pw.value;
        var met = 0;
        items.forEach(function(li) {
            var ok = tests[li.getAttribute('data-rule')](v);
            li.classList.toggle('is-met', ok);
            met += ok ? 1 : 0;
        });
        // 0 = empty, 1 = weak, 2 = fair, 3 = strong (every rule met; 14+ characters also counts as strong).
        var level = 0;
        if (v.length) {
            level = met === items.length ? 3 : (met >= items.length - 1 ? 2 : 1);
        }
        box.setAttribute('data-level', level);
        label.textContent = level ? words[level - 1] || '' : '';
        if (pw2) {
            var same = pw2.value === v;
            match.textContent = pw2.value ? (same ? box.getAttribute('data-match') : box.getAttribute('data-nomatch')) : '';
            match.classList.toggle('is-met', same);
        }
    };
    pw.addEventListener('input', update);
    if (pw2) {
        pw2.addEventListener('input', update);
    }
    update();
})();

// The news question needs an answer before Create account (the server checks it too, but then the passwords must be typed
// again). Cancel must still work without one.
(function() {
    var cancel = document.getElementById('id_cancel');
    if (cancel) {
        cancel.formNoValidate = true;
    }
    document.querySelectorAll('input[name="profile_field_hkconsentcomms"]').forEach(function(radio) {
        radio.required = true;
    });
})();

// Continue with Google: the agreement box must be ticked first. The button then goes through agree.php, which
// remembers the choice in the visitor's session for ten minutes (read by local_hikmahaccess\observer::user_created)
// so the policy tool does not ask again after sign-up.
(function() {
    var box = document.getElementById('id_hkagree');
    if (!box) {
        return;
    }
    document.querySelectorAll('.hk-signup-idp a.login-identityprovider-btn').forEach(function(a) {
        a.addEventListener('click', function(e) {
            if (!box.checked) {
                e.preventDefault();
                box.focus();
                box.reportValidity();
                return;
            }
            e.preventDefault();
            // The news answer goes along when it was given; otherwise the dashboard asks once.
            var news = document.querySelector('input[name="profile_field_hkconsentcomms"]:checked');
            window.location.href = M.cfg.wwwroot + '/local/hikmahaccess/agree.php?sesskey=' +
                encodeURIComponent(M.cfg.sesskey) + (news ? '&news=' + news.value : '') +
                '&next=' + encodeURIComponent(a.href);
        });
    });
})();
