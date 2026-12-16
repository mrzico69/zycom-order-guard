(function () {
    const cfg = window.zycomOgCheckoutCfg || {};
    if (!cfg.ajax_url) return;

    const TOKEN_KEY = 'zycom_io_token';
    const getOrCreateToken = () => {
        let t = '';
        try { t = sessionStorage.getItem(TOKEN_KEY) || ''; } catch (e) {}
        if (!t) {
            const m = document.cookie.match(/(?:^|;\s*)zycom_io_token=([a-zA-Z0-9_-]+)/);
            if (m) t = m[1];
        }
        if (!t || t.length < 8) {
            t = 'zy_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 10);
        }
        try { sessionStorage.setItem(TOKEN_KEY, t); } catch (e) {}
        document.cookie = `zycom_io_token=${t}; path=/; max-age=86400; SameSite=Lax`;
        return t;
    };

    const token = getOrCreateToken();
    let timer = null;
    let lastSig = '';
    let isSubmitting = false;

    const val = (selectors) => {
        for (const s of selectors) {
            const el = document.querySelector(s);
            if (el && el.value) return el.value.trim();
        }
        return '';
    };

    const collectPayload = () => ({
        action: 'zycom_capture_incomplete',
        nonce: cfg.capture_nonce,
        session_token: token,
        customer_name: val(['#billing_first_name', 'input[id*="billing-first_name"]', 'input[name="billing_first_name"]']),
        phone: val(['#billing_phone', 'input[id*="billing-phone"]', 'input[name="billing_phone"]', 'input[type="tel"]']),
        email: val(['#billing_email', 'input[id*="billing-email"]', 'input[name="billing_email"]']),
        address: val(['#billing_address_1', 'input[id*="billing-address_1"]', 'input[name="billing_address_1"]']),
        city: val(['#billing_city', 'input[id*="billing-city"]', 'input[name="billing_city"]']),
        state_code: val(['#billing_state', 'select[id*="billing-state"]', 'select[name="billing_state"]']),
        order_note: val(['#order_comments', 'textarea[name="order_comments"]']),
        checkout_url: window.location.href,
    });

    const sendCapture = (useBeacon = false) => {
        if (!cfg.incomplete_enabled || isSubmitting) return;
        const p = collectPayload();
        const digits = p.phone.replace(/[^\d০-৯]/g, '');
        if (p.customer_name.length < 2 && digits.length < 3 && p.address.length < 3) return;

        const sig = JSON.stringify([p.customer_name, p.phone, p.address, p.city, p.state_code]);
        if (sig === lastSig) return;
        lastSig = sig;

        const fd = new FormData();
        Object.keys(p).forEach((k) => fd.append(k, p[k]));

        if (useBeacon && navigator.sendBeacon) {
            navigator.sendBeacon(cfg.ajax_url, fd);
            return;
        }
        fetch(cfg.ajax_url, { method: 'POST', body: fd, credentials: 'same-origin' }).catch(() => {});
    };

    const scheduleCapture = () => {
        clearTimeout(timer);
        timer = setTimeout(() => sendCapture(false), 700);
    };

    document.addEventListener('input', (e) => {
        if (e.target && e.target.closest('form.woocommerce-checkout, .wc-block-checkout')) {
            scheduleCapture();
        }
    });
    document.addEventListener('change', (e) => {
        if (e.target && e.target.closest('form.woocommerce-checkout, .wc-block-checkout')) {
            scheduleCapture();
        }
    });

    const form = document.querySelector('form.woocommerce-checkout');
    if (form) {
        form.addEventListener('submit', () => { isSubmitting = true; });
    }
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') sendCapture(true);
    });
    window.addEventListener('pagehide', () => sendCapture(true));

    // --- OTP Modal Handler for Smart DP% Filter ---
    const openOtpModal = (phone) => {
        if (document.getElementById('zy-otp-backdrop')) return;
        const wrap = document.createElement('div');
        wrap.id = 'zy-otp-backdrop';
        wrap.className = 'zy-otp-backdrop';
        wrap.innerHTML = `
            <div class="zy-otp-modal">
                <button type="button" class="zy-otp-close" id="zy-otp-close" aria-label="Close">&times;</button>
                <h3>মোবাইল নম্বর ভেরিফিকেশন (OTP)</h3>
                <p>নিরাপত্তার জন্য <strong id="zy-otp-phone-label"></strong> নম্বরে একটি ৬ ডিজিটের OTP পাঠানো হচ্ছে।</p>
                <div class="zy-otp-msg" id="zy-otp-msg"></div>
                <input type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" class="zy-otp-input" id="zy-otp-code" placeholder="••••••">
                <div class="zy-otp-actions">
                    <button type="button" class="zy-otp-btn zy-otp-btn-secondary" id="zy-otp-resend">Resend OTP</button>
                    <button type="button" class="zy-otp-btn zy-otp-btn-primary" id="zy-otp-verify">Verify &amp; Order</button>
                </div>
            </div>
        `;
        document.body.appendChild(wrap);
        document.getElementById('zy-otp-phone-label').textContent = phone;
        document.getElementById('zy-otp-close').addEventListener('click', () => wrap.remove());

        const msgEl = document.getElementById('zy-otp-msg');
        const sendOtp = () => {
            const fd = new FormData();
            fd.append('action', 'zycom_send_otp');
            fd.append('nonce', cfg.otp_nonce);
            fd.append('phone', phone);
            fetch(cfg.ajax_url, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then((r) => r.json())
                .then((res) => {
                    msgEl.className = 'zy-otp-msg ' + (res.success ? 'ok' : 'err');
                    msgEl.textContent = (res.data && res.data.message) || '';
                });
        };
        sendOtp();

        document.getElementById('zy-otp-resend').addEventListener('click', sendOtp);
        document.getElementById('zy-otp-verify').addEventListener('click', () => {
            const code = document.getElementById('zy-otp-code').value.trim();
            const fd = new FormData();
            fd.append('action', 'zycom_verify_otp');
            fd.append('nonce', cfg.otp_nonce);
            fd.append('phone', phone);
            fd.append('otp', code);
            fetch(cfg.ajax_url, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then((r) => r.json())
                .then((res) => {
                    if (res.success) {
                        wrap.remove();
                        const blockSubmit = document.querySelector('.wc-block-components-checkout-place-order-button');
                        if (blockSubmit) {
                            blockSubmit.click();
                        } else if (window.jQuery && document.querySelector('form.woocommerce-checkout')) {
                            window.jQuery('form.woocommerce-checkout').trigger('submit');
                        }
                    } else {
                        msgEl.className = 'zy-otp-msg err';
                        msgEl.textContent = (res.data && res.data.message) || 'Invalid OTP';
                    }
                });
        });
    };

    const inspectNoticeForOtp = (root) => {
        if (!root || !root.querySelectorAll) return;
        const nodes = root.querySelectorAll('.woocommerce-error, .wc-block-components-notice-banner, .wc-block-store-notice');
        nodes.forEach((el) => {
            const txt = el.textContent || '';
            const m = txt.match(/ZYCOM_OTP_REQUIRED:([0-9]+)/);
            if (m) {
                el.style.display = 'none';
                openOtpModal(m[1]);
            }
        });
    };

    if (window.jQuery) {
        window.jQuery(document.body).on('checkout_error', () => inspectNoticeForOtp(document));
    }

    // WooCommerce Block Checkout (Store API fetch + notice observer) support.
    if (window.fetch) {
        const origFetch = window.fetch.bind(window);
        window.fetch = function (...args) {
            return origFetch(...args).then((resp) => {
                const url = typeof args[0] === 'string' ? args[0] : (args[0] && args[0].url) || '';
                if (!resp.ok && url.indexOf('/wc/store/') !== -1 && url.indexOf('checkout') !== -1) {
                    resp.clone().text().then((txt) => {
                        const m = txt.match(/ZYCOM_OTP_REQUIRED:([0-9]+)/);
                        if (m) openOtpModal(m[1]);
                    }).catch(() => {});
                }
                return resp;
            });
        };
    }

    if (window.MutationObserver && document.body) {
        const obs = new MutationObserver(() => inspectNoticeForOtp(document));
        obs.observe(document.body, { childList: true, subtree: true });
    }
})();
