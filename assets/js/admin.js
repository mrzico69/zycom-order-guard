(function () {
    const cfg = window.zycomOgAdminCfg || {};
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));

    // Copy webhook URL buttons.
    document.addEventListener('click', (e) => {
        const copyBtn = e.target.closest('.zy-copy-btn');
        if (copyBtn && copyBtn.dataset.copy) {
            e.preventDefault();
            navigator.clipboard.writeText(copyBtn.dataset.copy).then(() => {
                const orig = copyBtn.textContent;
                copyBtn.textContent = 'Copied!';
                setTimeout(() => { copyBtn.textContent = orig; }, 1500);
            });
            return;
        }
    });

    if (!cfg.ajax_url || !cfg.nonce) return;

    const postAjax = (data) => {
        const fd = new FormData();
        fd.append('nonce', cfg.nonce);
        Object.keys(data).forEach((k) => fd.append(k, data[k]));
        return fetch(cfg.ajax_url, { method: 'POST', body: fd, credentials: 'same-origin' }).then((r) => r.json());
    };

    document.addEventListener('click', (e) => {
        const convertBtn = e.target.closest('.zy-btn-convert');
        if (convertBtn) {
            e.preventDefault();
            if (!confirm('Convert this incomplete lead into a WooCommerce order?')) return;
            convertBtn.disabled = true;
            postAjax({ action: 'zycom_io_convert_order', lead_id: convertBtn.dataset.leadId }).then((res) => {
                if (res.success) {
                    window.location.reload();
                } else {
                    alert((res.data && res.data.message) || 'Conversion failed');
                    convertBtn.disabled = false;
                }
            });
            return;
        }

        const delBtn = e.target.closest('.zy-btn-delete');
        if (delBtn) {
            e.preventDefault();
            if (!confirm('Delete this lead?')) return;
            postAjax({ action: 'zycom_io_delete_lead', lead_id: delBtn.dataset.leadId }).then((res) => {
                if (res.success) {
                    const row = delBtn.closest('tr');
                    if (row) row.remove();
                }
            });
            return;
        }

        const dpBtn = e.target.closest('.zy-btn-check-dp');
        if (dpBtn) {
            e.preventDefault();
            dpBtn.disabled = true;
            dpBtn.textContent = '...';
            postAjax({ action: 'zycom_og_courier_lookup', phone: dpBtn.dataset.phone }).then((res) => {
                if (res.success && res.data && res.data.courier) {
                    const c = res.data.courier;
                    const dp = Number(c.dp_ratio) || 0;
                    dpBtn.outerHTML = `<span class="zy-badge ${dp >= 75 ? 'zy-badge-ok' : (dp >= 50 ? 'zy-badge-warn' : 'zy-badge-danger')}">DP ${esc(dp)}%</span> <small>(${esc(c.success_parcel)}/${esc(c.total_parcel)})</small>`;
                } else {
                    dpBtn.textContent = 'Retry';
                    dpBtn.disabled = false;
                }
            });
            return;
        }

        const courierBtn = e.target.closest('.zy-btn-send-courier');
        if (courierBtn) {
            e.preventDefault();
            courierBtn.disabled = true;
            postAjax({
                action: 'zycom_send_courier',
                provider: courierBtn.dataset.provider,
                order_id: courierBtn.dataset.orderId,
            }).then((res) => {
                if (res.success) {
                    alert('Parcel sent! Consignment ID: ' + (res.data.consignment_id || 'OK'));
                    window.location.reload();
                } else {
                    alert((res.data && res.data.message) || 'Failed to send');
                    courierBtn.disabled = false;
                }
            });
        }
    });

    document.addEventListener('change', (e) => {
        const sel = e.target.closest('.zy-lead-status');
        if (!sel) return;
        postAjax({ action: 'zycom_io_update_status', lead_id: sel.dataset.leadId, status: sel.value });
    });

    const lookupForm = document.getElementById('zy-lookup-form');
    if (lookupForm) {
        lookupForm.addEventListener('submit', (e) => {
            e.preventDefault();
            const phone = document.getElementById('zy-lookup-phone').value.trim();
            const force = document.getElementById('zy-lookup-force').checked ? '1' : '';
            const out = document.getElementById('zy-lookup-result');
            out.innerHTML = '<p class="zy-empty-hint">Checking BD Courier &amp; local order history...</p>';

            postAjax({ action: 'zycom_og_courier_lookup', phone, force }).then((res) => {
                let html = '';
                if (res.success && res.data && res.data.courier) {
                    const c = res.data.courier;
                    const color = c.dp_ratio >= 75 ? '#16a34a' : (c.dp_ratio >= 50 ? '#d97706' : '#dc2626');
                    html += `<div style="margin-top:16px"><strong>BD Courier DP%: ${esc(c.dp_ratio)}%</strong> (${esc(c.success_parcel)} delivered / ${esc(c.total_parcel)} total)`;
                    html += `<div class="zy-dp-meter"><div class="zy-dp-fill" style="width:${Math.min(100, Number(c.dp_ratio) || 0)}%;background:${color}"></div></div>`;
                    html += '<div class="zy-table-wrap"><table class="zy-table"><thead><tr><th>Courier</th><th>Total</th><th>Delivered</th><th>Cancelled</th><th>DP%</th></tr></thead><tbody>';
                    Object.values(c.couriers || {}).forEach((item) => {
                        html += `<tr><td data-label="Courier"><strong>${esc(item.name)}</strong></td><td data-label="Total">${esc(item.total_parcel)}</td><td data-label="Delivered">${esc(item.success_parcel)}</td><td data-label="Cancelled">${esc(item.cancelled_parcel)}</td><td data-label="DP%"><strong>${esc(item.success_ratio)}%</strong></td></tr>`;
                    });
                    html += '</tbody></table></div></div>';
                } else {
                    html += `<p class="zy-danger" style="margin-top:14px">${esc((res.data && res.data.message) || 'BD Courier lookup failed.')}</p>`;
                }

                const h = res.data && res.data.history;
                if (h) {
                    html += `<h3 class="zy-section-sub">Local Store History: ${esc(h.total_orders)} orders (${esc(h.completed)} completed, ${esc(h.cancelled)} cancelled)</h3>`;
                    if (h.orders && h.orders.length) {
                        html += '<div class="zy-table-wrap"><table class="zy-table"><thead><tr><th>Order</th><th>Status</th><th>Total</th><th>Date</th></tr></thead><tbody>';
                        h.orders.forEach((o) => {
                            html += `<tr><td data-label="Order"><a href="${esc(o.edit_url)}">#${esc(o.number)}</a></td><td data-label="Status">${esc(o.status)}</td><td data-label="Total">${esc(o.total)}</td><td data-label="Date">${esc(o.date)}</td></tr>`;
                        });
                        html += '</tbody></table></div>';
                    }
                }
                out.innerHTML = html;
            });
        });
    }
})();
