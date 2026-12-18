(function () {
    'use strict';

    function copyText(text) {
        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
            return navigator.clipboard.writeText(text);
        }
        return new Promise(function (resolve, reject) {
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.top = '-1000px';
            document.body.appendChild(ta);
            ta.select();
            try {
                var ok = document.execCommand('copy');
                document.body.removeChild(ta);
                if (ok) {
                    resolve();
                } else {
                    reject(new Error('copy_failed'));
                }
            } catch (err) {
                document.body.removeChild(ta);
                reject(err);
            }
        });
    }

    function renderDiagnosticResult(container, state, headline, details) {
        container.className = 'remesita-diag-result is-visible remesita-diag-result--' + state;
        while (container.firstChild) {
            container.removeChild(container.firstChild);
        }

        var strong = document.createElement('strong');
        strong.textContent = headline;
        container.appendChild(strong);

        if (Array.isArray(details) && details.length > 0) {
            var metaWrap = document.createElement('div');
            metaWrap.className = 'remesita-diag-meta';
            details.forEach(function (label) {
                var chip = document.createElement('span');
                chip.className = 'remesita-diag-chip';
                chip.textContent = label;
                metaWrap.appendChild(chip);
            });
            container.appendChild(metaWrap);
        }
    }

    function attachSecretToggle(inputId, i18n) {
        var input = document.getElementById(inputId);
        if (!input || !input.parentNode || input.dataset.remesitaToggleAttached === '1') {
            return;
        }
        input.dataset.remesitaToggleAttached = '1';

        var wrap = document.createElement('div');
        wrap.className = 'remesita-secret-wrap';
        input.parentNode.insertBefore(wrap, input);
        wrap.appendChild(input);

        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'button button-secondary remesita-secret-toggle';
        btn.textContent = i18n.showSecret || 'Show';
        btn.setAttribute('aria-pressed', 'false');

        btn.addEventListener('click', function () {
            var showing = input.type === 'text';
            input.type = showing ? 'password' : 'text';
            btn.setAttribute('aria-pressed', showing ? 'false' : 'true');
            btn.textContent = showing ? (i18n.showSecret || 'Show') : (i18n.hideSecret || 'Hide');
        });

        wrap.appendChild(btn);
    }

    document.addEventListener('DOMContentLoaded', function () {
        var config = window.remesitaPayAdmin || {};
        var i18n = config.i18n || {};

        // 1. Secret visibility toggles for API Secret & Webhook Secret
        attachSecretToggle('woocommerce_remesita-pay_api_secret', i18n);
        attachSecretToggle('woocommerce_remesita-pay_webhook_secret', i18n);

        // 2. Live API Connection Tester
        var testBtn = document.getElementById('remesita-pay-test-btn');
        var testResult = document.getElementById('remesita-pay-test-status');
        if (testBtn && testResult) {
            testBtn.addEventListener('click', function () {
                if (!config.ajaxUrl || !config.testNonce) {
                    return;
                }
                testBtn.disabled = true;
                renderDiagnosticResult(
                    testResult,
                    'loading',
                    i18n.checkingConnection || 'Checking connection to Remesita API...',
                    []
                );

                var body = new URLSearchParams({
                    action: 'remesita_pay_test_connection',
                    nonce: config.testNonce
                });

                fetch(config.ajaxUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                    body: body.toString()
                })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        if (res && res.success) {
                            var data = res.data || {};
                            var chips = [];
                            if (data.email) {
                                chips.push((i18n.accountLabel || 'Account') + ': ' + data.email);
                            }
                            if (typeof data.business_count === 'number') {
                                chips.push((i18n.businessesLabel || 'Business Units') + ': ' + data.business_count);
                            }
                            if (data.business_matched) {
                                var buText = (i18n.matchedUnitLabel || 'Active Unit') + ': ' + (data.business_name || data.business_unit_id);
                                if (data.business_status) {
                                    buText += ' (' + data.business_status + ')';
                                }
                                chips.push(buText);
                            }
                            if (typeof data.latency_ms === 'number') {
                                chips.push((i18n.latencyLabel || 'Latency') + ': ' + data.latency_ms + ' ms');
                            }

                            var state = data.business_warning ? 'warning' : 'success';
                            renderDiagnosticResult(
                                testResult,
                                state,
                                data.message || (i18n.connected || 'Connected to Remesita API'),
                                chips
                            );
                        } else {
                            var errMsg = (res && res.data && res.data.message)
                                ? res.data.message
                                : (i18n.connectionFailed || 'Connection failed');
                            renderDiagnosticResult(testResult, 'error', errMsg, []);
                        }
                    })
                    .catch(function () {
                        renderDiagnosticResult(
                            testResult,
                            'error',
                            i18n.networkError || 'Network error while testing connection.',
                            []
                        );
                    })
                    .finally(function () {
                        testBtn.disabled = false;
                    });
            });
        }

        // 3. Copy IPN Endpoint URL
        var copyBtn = document.getElementById('remesita-pay-copy-ipn');
        var ipnCodeEl = document.getElementById('remesita-pay-ipn-url');
        if (copyBtn && ipnCodeEl) {
            var defaultCopyLabel = copyBtn.textContent;
            copyBtn.addEventListener('click', function () {
                var text = (ipnCodeEl.textContent || '').trim();
                if (!text) {
                    return;
                }
                copyText(text).then(function () {
                    copyBtn.textContent = i18n.copied || 'Copied!';
                    setTimeout(function () {
                        copyBtn.textContent = defaultCopyLabel;
                    }, 2000);
                });
            });
        }

        // 4. Regenerate IPN Endpoint Token
        var regenBtn = document.getElementById('remesita-pay-regen-ipn');
        var regenStatus = document.getElementById('remesita-pay-regen-status');
        var ipnHashInput = document.getElementById('woocommerce_remesita-pay_ipn_hash');
        if (regenBtn && ipnCodeEl) {
            regenBtn.addEventListener('click', function () {
                if (!config.ajaxUrl || !config.regenNonce) {
                    return;
                }
                if (!window.confirm(i18n.confirmRegenerate || 'Regenerating your IPN token will invalidate the previous callback URL. Continue?')) {
                    return;
                }
                regenBtn.disabled = true;
                if (regenStatus) {
                    regenStatus.textContent = i18n.regenerating || 'Regenerating...';
                }

                var body = new URLSearchParams({
                    action: 'remesita_pay_regenerate_ipn_token',
                    nonce: config.regenNonce
                });

                fetch(config.ajaxUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                    body: body.toString()
                })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        if (res && res.success && res.data) {
                            if (res.data.ipn_url) {
                                ipnCodeEl.textContent = res.data.ipn_url;
                            }
                            if (ipnHashInput && res.data.ipn_hash) {
                                ipnHashInput.value = res.data.ipn_hash;
                            }
                            if (regenStatus) {
                                regenStatus.textContent = res.data.message || (i18n.regenerated || 'Token regenerated.');
                            }
                        } else if (regenStatus) {
                            regenStatus.textContent = (res && res.data && res.data.message) || (i18n.regenFailed || 'Could not regenerate token.');
                        }
                    })
                    .catch(function () {
                        if (regenStatus) {
                            regenStatus.textContent = i18n.networkError || 'Network error while regenerating token.';
                        }
                    })
                    .finally(function () {
                        regenBtn.disabled = false;
                    });
            });
        }
    });
})();
