(function () {
    'use strict';

    // Config publique de l'appel dont le conteneur porte data-clp-theme="..."
    function cfgFor(el) {
        if (typeof CLP_DATA === 'undefined' || !CLP_DATA.themes) {
            return null;
        }
        var t = el.getAttribute('data-clp-theme') || '';
        return CLP_DATA.themes[t] || null;
    }

    function parseAjax(r) {
        return r.text().then(function (txt) {
            var data;
            try { data = JSON.parse(txt); } catch (e) {
                data = { success: false, message: 'Réponse serveur illisible (début : ' + txt.slice(0, 120) + ') — rechargez la page (Ctrl+F5).' };
            }
            return data;
        });
    }

    function setMessage(el, text, ok) {
        if (!el) { return; }
        el.textContent = text;
        el.classList.toggle('clp-ok', !!ok);
        el.classList.toggle('clp-err', !ok);
    }

    // Bloc « Vérification dépôt » (microcode [clp_verification_depot theme="..."])
    function initChecks() {
        var wraps = document.querySelectorAll('.clp-check-wrap');
        for (var i = 0; i < wraps.length; i++) {
            (function (wrap) {
                var cfg = cfgFor(wrap);
                var toggle = wrap.querySelector('.clp-check-toggle');
                var box = wrap.querySelector('.clp-check');
                var email = wrap.querySelector('.clp-check-email');
                var btn = wrap.querySelector('.clp-check-btn');
                var msg = wrap.querySelector('.clp-check-message');
                if (toggle && box) {
                    toggle.addEventListener('click', function () {
                        box.classList.toggle('clp-hidden');
                    });
                }
                if (!btn || !cfg) {
                    return;
                }
                btn.addEventListener('click', function () {
                    if (msg) { msg.textContent = ''; msg.className = 'clp-message clp-check-message'; }
                    var fd = new FormData();
                    fd.append('action', 'clp_check_deposit');
                    fd.append('nonce', CLP_DATA.nonce_check);
                    fd.append('theme', cfg.theme);
                    fd.append('email', email ? email.value : '');
                    fetch(CLP_DATA.ajax_url, { method: 'POST', body: fd, credentials: 'same-origin' })
                        .then(parseAjax)
                        .then(function (data) {
                            data = data || {};
                            if (msg) {
                                msg.textContent = data.message || (data.success ? 'Un e-mail vient de vous être envoyé.' : "Échec de l'envoi.");
                                msg.classList.toggle('clp-ok', !!data.success);
                                msg.classList.toggle('clp-err', !data.success);
                            }
                        })
                        .catch(function (err) {
                            if (msg) { msg.textContent = 'Erreur réseau : ' + (err && err.message ? err.message : 'inconnue') + ' — rechargez la page (Ctrl+F5).'; msg.classList.add('clp-err'); }
                        });
                });
            })(wraps[i]);
        }
    }

    // Bloc dépôt (microcode [contribalapelle theme="..."])
    function initDepot(root) {
        var cfg = cfgFor(root);
        var form = root.querySelector('#clp-form');
        if (!cfg || !form) {
            return;
        }
        var q = function (sel) { return root.querySelector(sel); };

        var toggle = q('#clp-toggle');
        var ticketInput = q('#clp-ticket');
        var emailInput = q('#clp-email');
        var verifyBtn = q('#clp-verify-btn');
        var verifyMsg = q('#clp-verify-message');
        var stepCat = q('#clp-step-cat');
        var stepFile = q('#clp-step-file');
        var subSelect = q('#clp-subcategory');
        var toFileBtn = q('#clp-to-file');
        var fileInput = q('#clp-file');
        var fileHint = q('#clp-file-hint');
        var depositMsg = q('#clp-deposit-message');
        var depositDetail = q('#clp-deposit-detail');
        var confirmWrap = q('#clp-confirm-wrap');
        var confirmBox = q('#clp-confirm-replace');
        var alreadyDeposited = false;

        if (toggle) {
            toggle.addEventListener('click', function () {
                form.classList.toggle('clp-hidden');
            });
        }

        function currentType() {
            var found = cfg.subcategories.filter(function (s) { return s.key === subSelect.value; })[0];
            return found ? found.type : 'texte';
        }

        function fillSubcategories() {
            subSelect.innerHTML = '';
            cfg.subcategories.forEach(function (sub) {
                var opt = document.createElement('option');
                opt.value = sub.key;
                opt.textContent = sub.label;
                subSelect.appendChild(opt);
            });
            subSelect.disabled = !!cfg.read_only;
            updateFileHint();
        }

        function updateFileHint() {
            var type = currentType();
            var exts = cfg.ext[type] || [];
            fileHint.textContent = 'Formats acceptés : ' + exts.join(', ') + ' — poids maximum ' + cfg.max_mb + ' Mo. Un seul fichier par dépôt.';
            fileInput.setAttribute('accept', exts.map(function (e) { return '.' + e; }).join(','));
        }

        subSelect.addEventListener('change', function () {
            updateFileHint();
        });

        verifyBtn.addEventListener('click', function () {
            setMessage(verifyMsg, '', true);
            var fd = new FormData();
            fd.append('action', 'clp_verify');
            fd.append('nonce', CLP_DATA.nonce_verify);
            fd.append('theme', cfg.theme);
            fd.append('ticket', ticketInput.value);
            fetch(CLP_DATA.ajax_url, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(parseAjax)
                .then(function (data) {
                    data = data || {};
                    if (data.success && data.valid) {
                        alreadyDeposited = !!data.already_deposited;
                        fillSubcategories();
                        if (confirmWrap) {
                            confirmWrap.classList.toggle('clp-hidden', !alreadyDeposited);
                        }
                        setMessage(verifyMsg, cfg.msg_verify_ok || ('Vous êtes bien inscrit à cet appel ' + (cfg.appel_label || '') + '.'), true);
                        stepCat.classList.remove('clp-hidden');
                    } else {
                        setMessage(verifyMsg, data.message || 'Identifiant invalide.', false);
                    }
                })
                .catch(function (err) {
                    setMessage(verifyMsg, 'Erreur réseau : ' + (err && err.message ? err.message : 'inconnue') + ' — rechargez la page (Ctrl+F5).', false);
                });
        });

        toFileBtn.addEventListener('click', function () {
            stepFile.classList.remove('clp-hidden');
        });

        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            setMessage(depositMsg, '', true);
            if (depositDetail) { depositDetail.textContent = ''; }
            if (!fileInput.files || fileInput.files.length === 0) {
                setMessage(depositMsg, 'Aucun fichier sélectionné.', false);
                return;
            }
            var fd = new FormData();
            fd.append('action', 'clp_deposit');
            fd.append('nonce', CLP_DATA.nonce_deposit);
            fd.append('theme', cfg.theme);
            fd.append('ticket', ticketInput.value);
            fd.append('email', emailInput.value);
            fd.append('subcategory', subSelect.value);
            fd.append('confirm_replace', alreadyDeposited && confirmBox && confirmBox.checked ? '1' : '0');
            fd.append('file', fileInput.files[0]);
            var submitBtn = q('#clp-submit');
            submitBtn.disabled = true;
            fetch(CLP_DATA.ajax_url, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(parseAjax)
                .then(function (data) {
                    data = data || {};
                    if (data.success) {
                        setMessage(depositMsg, data.message || 'Votre contribution a bien été déposée. Merci !', true);
                        if (depositDetail) {
                            var lines = [];
                            if (data.uploaded_name) {
                                lines.push('Document déposé : ' + data.uploaded_name + (data.size ? ' (' + data.size + ')' : ''));
                            }
                            if (data.subcategory_label) {
                                lines.push('Nature de la contribution : ' + data.subcategory_label);
                            }
                            if (data.filename) {
                                lines.push('Nom anonymisé dans notre espace : ' + data.filename);
                            }
                            if (data.replaced) {
                                lines.push('Ce dépôt remplace votre contribution précédente, qui a été effacée.');
                            }
                            if (data.email_sent && data.email) {
                                lines.push('Un e-mail récapitulatif vient de vous être envoyé à ' + data.email + '.');
                            } else if (!data.email_sent) {
                                lines.push("Aucun e-mail de confirmation n'a pu être envoyé (adresse e-mail introuvable).");
                            }
                            depositDetail.textContent = lines.join('\n');
                        }
                    } else {
                        setMessage(depositMsg, data.message || 'Le dépôt a été refusé.', false);
                    }
                })
                .catch(function (err) {
                    setMessage(depositMsg, 'Erreur réseau : ' + (err && err.message ? err.message : 'inconnue') + ' — rechargez la page (Ctrl+F5).', false);
                })
                .finally(function () {
                    submitBtn.disabled = false;
                });
        });

        fillSubcategories();
    }

    function init() {
        if (typeof CLP_DATA === 'undefined') {
            return;
        }
        initChecks();
        var roots = document.querySelectorAll('.clp-depot');
        for (var i = 0; i < roots.length; i++) {
            initDepot(roots[i]);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
