/**
 * TripClaim MY — Frontend ES6+ Controller (Strict CSP, Safe textContent DOM, Fetch + CSRF)
 */
(function () {
    'use strict';

    const metaCsrf = document.querySelector('meta[name="csrf-token"]');
    const metaBase = document.querySelector('meta[name="app-base"]');
    let csrfToken = metaCsrf ? metaCsrf.getAttribute('content') || '' : '';
    const appBase = metaBase ? (metaBase.getAttribute('content') || '').replace(/\/$/, '') : '';

    function url(path) {
        return appBase + path;
    }

    function showToast(message, type) {
        const container = document.getElementById('toast-container');
        if (!container) return;
        const box = document.createElement('div');
        box.className = 'alert alert-' + (type === 'danger' ? 'danger' : (type === 'info' ? 'info' : 'success'));
        box.textContent = message;
        container.appendChild(box);
        setTimeout(() => box.remove(), 4500);
    }

    async function apiFetch(path, options) {
        const opts = Object.assign({ method: 'GET', headers: {} }, options || {});
        if (opts.method !== 'GET' && opts.method !== 'HEAD') {
            opts.headers['X-CSRF-Token'] = csrfToken;
        }
        if (opts.body && !(opts.body instanceof FormData) && !opts.headers['Content-Type']) {
            opts.headers['Content-Type'] = 'application/json';
            if (typeof opts.body !== 'string') {
                opts.body = JSON.stringify(opts.body);
            }
        }
        opts.headers['Accept'] = 'application/json';

        const resp = await fetch(url(path), opts);
        const json = await resp.json().catch(() => ({ success: false, error: 'Invalid server response' }));
        if (!resp.ok || !json.success) {
            throw new Error(json.error || 'Request failed (' + resp.status + ')');
        }
        if (json.data && json.data.csrf_token) {
            csrfToken = json.data.csrf_token;
        }
        return json.data || {};
    }

    function clearEl(el) {
        while (el && el.firstChild) {
            el.removeChild(el.firstChild);
        }
    }

    function td(text) {
        const cell = document.createElement('td');
        cell.textContent = text == null ? '' : String(text);
        return cell;
    }

    function badgeCell(status) {
        const cell = document.createElement('td');
        const span = document.createElement('span');
        const clean = String(status || 'draft');
        span.className = 'badge badge-' + clean.replace(/[^a-z0-9_]/gi, '_');
        span.textContent = clean.replace(/_/g, ' ');
        cell.appendChild(span);
        return cell;
    }

    function actionBtn(label, className, onClick) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-sm ' + className;
        btn.textContent = label;
        btn.addEventListener('click', onClick);
        return btn;
    }

    // ---------- Auth Forms (Login / Register / Forgot / Reset) ----------
    function bindAuthForms() {
        const loginForm = document.getElementById('login-form');
        if (loginForm) {
            loginForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const formData = new FormData(loginForm);
                try {
                    const data = await apiFetch('/api/auth/login', {
                        method: 'POST',
                        body: Object.fromEntries(formData.entries()),
                    });
                    window.location.href = url(data.redirect || '/dashboard');
                } catch (err) {
                    showToast(err.message, 'danger');
                }
            });
        }

        const regForm = document.getElementById('register-form');
        if (regForm) {
            regForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const formData = new FormData(regForm);
                try {
                    const data = await apiFetch('/api/auth/register', {
                        method: 'POST',
                        body: Object.fromEntries(formData.entries()),
                    });
                    showToast(data.message || 'Company registered.', 'success');
                    regForm.reset();
                } catch (err) {
                    showToast(err.message, 'danger');
                }
            });
        }

        const forgotForm = document.getElementById('forgot-form');
        if (forgotForm) {
            forgotForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const formData = new FormData(forgotForm);
                try {
                    const data = await apiFetch('/api/auth/forgot-password', {
                        method: 'POST',
                        body: Object.fromEntries(formData.entries()),
                    });
                    showToast(data.message || 'Reset email sent if account exists.', 'info');
                } catch (err) {
                    showToast(err.message, 'danger');
                }
            });
        }

        const resetForm = document.getElementById('reset-form');
        if (resetForm) {
            resetForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const formData = new FormData(resetForm);
                try {
                    const data = await apiFetch('/api/auth/reset-password', {
                        method: 'POST',
                        body: Object.fromEntries(formData.entries()),
                    });
                    showToast(data.message || 'Password updated.', 'success');
                    setTimeout(() => { window.location.href = url('/login'); }, 1200);
                } catch (err) {
                    showToast(err.message, 'danger');
                }
            });
        }
    }

    // ---------- Dashboard Shell & Navigation ----------
    const state = {
        me: null,
        overview: null,
        trips: [],
        claims: [],
        advances: [],
        reimbursements: [],
        budgets: [],
    };

    function switchTab(tabId) {
        document.querySelectorAll('.tab-panel').forEach((p) => {
            p.classList.toggle('active', p.id === 'tab-' + tabId);
        });
        document.querySelectorAll('[data-tab]').forEach((btn) => {
            btn.classList.toggle('active', btn.getAttribute('data-tab') === tabId);
        });
        const sidebar = document.getElementById('app-sidebar');
        if (sidebar) sidebar.classList.remove('open');

        loadTabData(tabId);
    }

    async function loadTabData(tabId) {
        try {
            if (tabId === 'overview') await loadOverview();
            if (tabId === 'trips') await loadTrips();
            if (tabId === 'claims') await loadClaims();
            if (tabId === 'advances') await loadAdvances();
            if (tabId === 'reimbursements') await loadReimbursements();
            if (tabId === 'budgets') await loadBudgets();
            if (tabId === 'company') await loadCompanyAdmin();
            if (tabId === 'platform') await loadPlatformAdmin();
        } catch (err) {
            showToast(err.message, 'danger');
        }
    }

    async function loadOverview() {
        const data = await apiFetch('/api/dashboard');
        const kpis = data.kpis || {};
        const grid = document.getElementById('kpi-grid');
        if (grid) {
            clearEl(grid);
            Object.entries(kpis).forEach(([key, val]) => {
                const card = document.createElement('div');
                card.className = 'kpi-card';
                const lbl = document.createElement('div');
                lbl.className = 'kpi-label';
                lbl.textContent = key.replace(/_/g, ' ');
                const v = document.createElement('div');
                v.className = 'kpi-value';
                v.textContent = key.endsWith('_myr') ? 'RM ' + val : String(val);
                card.appendChild(lbl);
                card.appendChild(v);
                grid.appendChild(card);
            });
        }

        const charts = data.charts || {};
        const catCanvas = document.getElementById('chart-categories');
        if (catCanvas && window.TripClaimCharts) {
            const catRows = charts.by_category || [];
            window.TripClaimCharts.renderBarChart(
                catCanvas,
                catRows.map((r) => r.category),
                catRows.map((r) => r.total_myr),
                'By Category'
            );
        }
        const trendCanvas = document.getElementById('chart-monthly');
        if (trendCanvas && window.TripClaimCharts) {
            const trendRows = charts.monthly_trend || [];
            window.TripClaimCharts.renderBarChart(
                trendCanvas,
                trendRows.map((r) => r.ym),
                trendRows.map((r) => r.total_myr),
                'Monthly Spend'
            );
        }

        await loadNotifications();
    }

    async function loadNotifications() {
        const list = document.getElementById('notifications-list');
        if (!list) return;
        const data = await apiFetch('/api/notifications');
        clearEl(list);
        const items = data.notifications || [];
        if (items.length === 0) {
            const empty = document.createElement('p');
            empty.textContent = 'No notifications.';
            list.appendChild(empty);
            return;
        }
        items.forEach((n) => {
            const row = document.createElement('div');
            row.className = 'alert ' + (n.is_read ? 'alert-info' : 'alert-success');
            const title = document.createElement('strong');
            title.textContent = n.title + ': ';
            row.appendChild(title);
            row.appendChild(document.createTextNode(n.message));
            if (!n.is_read) {
                const markBtn = actionBtn('Mark Read', 'btn-secondary', async () => {
                    await apiFetch('/api/notifications/' + n.id + '/read', { method: 'POST', body: {} });
                    await loadNotifications();
                });
                row.appendChild(document.createTextNode(' '));
                row.appendChild(markBtn);
            }
            list.appendChild(row);
        });
    }

    async function loadTrips() {
        const statusFilter = document.getElementById('trip-filter-status');
        const q = statusFilter && statusFilter.value ? '?status=' + encodeURIComponent(statusFilter.value) : '';
        const data = await apiFetch('/api/trips' + q);
        state.trips = data.trips || [];
        const tbody = document.getElementById('trips-tbody');
        if (!tbody) return;
        clearEl(tbody);

        const role = state.me ? state.me.role_code : 'employee';
        state.trips.forEach((t) => {
            const tr = document.createElement('tr');
            tr.appendChild(td(t.trip_code));
            tr.appendChild(td(t.title));
            tr.appendChild(td(t.destination));
            tr.appendChild(td(t.departure_date + ' → ' + t.return_date));
            tr.appendChild(td('RM ' + t.estimated_budget_myr));
            tr.appendChild(td(t.employee_name));
            tr.appendChild(badgeCell(t.status));

            const actions = document.createElement('td');
            if ((role === 'manager' || role === 'company_admin') && ['submitted', 'under_review'].includes(t.status) && Number(t.user_id) !== Number(state.me.user_id)) {
                actions.appendChild(actionBtn('Approve', 'btn-success', async () => {
                    await apiFetch('/api/trips/' + t.id + '/decide', { method: 'POST', body: { decision: 'approved', comments: 'Approved' } });
                    showToast('Trip approved.', 'success');
                    await loadTrips();
                }));
                actions.appendChild(document.createTextNode(' '));
                actions.appendChild(actionBtn('Reject', 'btn-danger', async () => {
                    const reason = prompt('Enter rejection reason:');
                    if (!reason) return;
                    await apiFetch('/api/trips/' + t.id + '/decide', { method: 'POST', body: { decision: 'rejected', comments: reason } });
                    showToast('Trip rejected.', 'info');
                    await loadTrips();
                }));
            } else if (t.status === 'approved' && Number(t.user_id) === Number(state.me.user_id)) {
                actions.appendChild(actionBtn('Start Trip', 'btn-primary', async () => {
                    await apiFetch('/api/trips/' + t.id + '/activate', { method: 'POST', body: {} });
                    showToast('Trip is now active.', 'success');
                    await loadTrips();
                }));
            }
            tr.appendChild(actions);
            tbody.appendChild(tr);
        });
    }

    async function loadClaims() {
        const statusFilter = document.getElementById('claim-filter-status');
        const q = statusFilter && statusFilter.value ? '?status=' + encodeURIComponent(statusFilter.value) : '';
        const data = await apiFetch('/api/claims' + q);
        state.claims = data.claims || [];
        const tbody = document.getElementById('claims-tbody');
        if (!tbody) return;
        clearEl(tbody);

        const role = state.me ? state.me.role_code : 'employee';
        state.claims.forEach((c) => {
            const tr = document.createElement('tr');
            tr.appendChild(td(c.claim_code));
            tr.appendChild(td(c.title));
            tr.appendChild(td(c.employee_name));
            tr.appendChild(td('RM ' + c.total_myr_amount));
            tr.appendChild(td('RM ' + c.advance_offset_myr));
            tr.appendChild(td('RM ' + c.net_payable_myr));
            tr.appendChild(badgeCell(c.status));

            const actions = document.createElement('td');
            actions.appendChild(actionBtn('Manage / View', 'btn-secondary', () => openClaimModal(c.id)));

            if (['draft', 'revision_requested'].includes(c.status) && Number(c.user_id) === Number(state.me.user_id)) {
                actions.appendChild(document.createTextNode(' '));
                actions.appendChild(actionBtn('Submit', 'btn-primary', async () => {
                    try {
                        await apiFetch('/api/claims/' + c.id + '/submit', { method: 'POST', body: {} });
                        showToast('Claim submitted.', 'success');
                        await loadClaims();
                    } catch (err) {
                        showToast(err.message, 'danger');
                    }
                }));
            }

            if ((role === 'manager' || role === 'company_admin') && ['submitted', 'under_review'].includes(c.status) && Number(c.user_id) !== Number(state.me.user_id)) {
                actions.appendChild(document.createTextNode(' '));
                actions.appendChild(actionBtn('Mgr Approve', 'btn-success', async () => {
                    await apiFetch('/api/claims/' + c.id + '/manager-decide', { method: 'POST', body: { decision: 'approved', comments: 'Manager approved' } });
                    showToast('Manager approved claim.', 'success');
                    await loadClaims();
                }));
            }

            if (role === 'finance' && c.status === 'manager_approved' && Number(c.user_id) !== Number(state.me.user_id)) {
                actions.appendChild(document.createTextNode(' '));
                actions.appendChild(actionBtn('Finance Verify & Approve', 'btn-success', async () => {
                    await apiFetch('/api/claims/' + c.id + '/finance-decide', { method: 'POST', body: { decision: 'approved', comments: 'Verified by Finance' } });
                    showToast('Claim verified & settled.', 'success');
                    await loadClaims();
                }));
            }

            tr.appendChild(actions);
            tbody.appendChild(tr);
        });
    }

    async function openClaimModal(claimId) {
        const modal = document.getElementById('claim-detail-modal');
        const body = document.getElementById('claim-modal-body');
        if (!modal || !body) return;
        const data = await apiFetch('/api/claims/' + claimId);
        const claim = data.claim;

        const itemClaimIdInput = document.getElementById('item-claim-id');
        if (itemClaimIdInput) itemClaimIdInput.value = String(claim.id);

        clearEl(body);
        const meta = document.createElement('p');
        meta.textContent = claim.claim_code + ' — ' + claim.title + ' | Total: RM ' + claim.total_myr_amount + ' | Status: ' + claim.status;
        body.appendChild(meta);

        const tbl = document.createElement('table');
        tbl.className = 'data-table';
        const thead = document.createElement('thead');
        const hr = document.createElement('tr');
        ['Date', 'Category', 'Description', 'Original', 'MYR', 'Receipts', 'Flag'].forEach((h) => {
            const th = document.createElement('th');
            th.textContent = h;
            hr.appendChild(th);
        });
        thead.appendChild(hr);
        tbl.appendChild(thead);

        const tb = document.createElement('tbody');
        (claim.items || []).forEach((it) => {
            const r = document.createElement('tr');
            r.appendChild(td(it.expense_date));
            r.appendChild(td(it.category + (it.is_mileage ? ' (Mileage)' : '')));
            r.appendChild(td(it.description));
            r.appendChild(td(it.original_currency + ' ' + it.original_amount));
            r.appendChild(td('RM ' + it.myr_amount));

            const recCell = document.createElement('td');
            recCell.textContent = String(it.receipt_count || 0) + ' file(s) ';
            if (['draft', 'revision_requested'].includes(claim.status) && Number(claim.user_id) === Number(state.me.user_id)) {
                recCell.appendChild(actionBtn('Upload', 'btn-secondary', () => {
                    const rid = document.getElementById('upload-item-id');
                    if (rid) rid.value = String(it.id);
                    showToast('Selected item #' + it.id + ' for receipt upload below.', 'info');
                }));
            }
            r.appendChild(recCell);
            r.appendChild(td(it.policy_flag || 'OK'));
            tb.appendChild(r);
        });
        tbl.appendChild(tb);
        body.appendChild(tbl);

        if ((claim.receipts || []).length > 0) {
            const recHeader = document.createElement('h4');
            recHeader.textContent = 'Attached Receipts & e-Invoice Docs';
            body.appendChild(recHeader);
            (claim.receipts || []).forEach((rec) => {
                const line = document.createElement('div');
                line.className = 'toolbar';
                line.appendChild(document.createTextNode(rec.original_filename + ' [' + rec.doc_classification + '] '));
                const dl = document.createElement('a');
                dl.href = url('/api/receipts/' + rec.id + '/download');
                dl.className = 'btn btn-sm btn-secondary';
                dl.textContent = 'Download';
                line.appendChild(dl);
                line.appendChild(actionBtn('Run OCR', 'btn-secondary', async () => {
                    try {
                        const o = await apiFetch('/api/receipts/' + rec.id + '/ocr', { method: 'POST', body: {} });
                        showToast('OCR detected: ' + (o.ocr.merchant_name || '') + ' RM ' + (o.ocr.detected_total || ''), 'info');
                    } catch (err) {
                        showToast(err.message, 'danger');
                    }
                }));
                body.appendChild(line);
            });
        }

        modal.classList.remove('hidden');
    }

    async function loadAdvances() {
        const data = await apiFetch('/api/advances');
        state.advances = data.advances || [];
        const tbody = document.getElementById('advances-tbody');
        if (!tbody) return;
        clearEl(tbody);

        const role = state.me ? state.me.role_code : 'employee';
        state.advances.forEach((a) => {
            const tr = document.createElement('tr');
            tr.appendChild(td(a.advance_code));
            tr.appendChild(td(a.employee_name));
            tr.appendChild(td(a.purpose));
            tr.appendChild(td('RM ' + a.requested_amount_myr));
            tr.appendChild(td('RM ' + a.disbursed_amount_myr));
            tr.appendChild(td('RM ' + a.remaining_balance_myr));
            tr.appendChild(badgeCell(a.status));

            const actions = document.createElement('td');
            if ((role === 'manager' || role === 'finance') && a.status === 'requested' && Number(a.user_id) !== Number(state.me.user_id)) {
                actions.appendChild(actionBtn('Approve', 'btn-success', async () => {
                    await apiFetch('/api/advances/' + a.id + '/decide', { method: 'POST', body: { decision: 'approved' } });
                    showToast('Advance approved.', 'success');
                    await loadAdvances();
                }));
            }
            if (role === 'finance' && a.status === 'approved') {
                actions.appendChild(actionBtn('Disburse', 'btn-primary', async () => {
                    const ref = prompt('Enter payment disbursement reference:');
                    if (!ref) return;
                    await apiFetch('/api/advances/' + a.id + '/disburse', { method: 'POST', body: { disbursement_ref: ref } });
                    showToast('Advance disbursed.', 'success');
                    await loadAdvances();
                }));
            }
            if (role === 'finance' && ['disbursed', 'partially_settled'].includes(a.status)) {
                actions.appendChild(actionBtn('Record Refund', 'btn-warning', async () => {
                    const amt = prompt('Refund amount RM (max ' + a.remaining_balance_myr + '):');
                    const ref = prompt('Refund reference:');
                    if (!amt || !ref) return;
                    await apiFetch('/api/advances/' + a.id + '/refund', { method: 'POST', body: { amount_myr: amt, reference_no: ref } });
                    showToast('Refund recorded.', 'success');
                    await loadAdvances();
                }));
            }
            tr.appendChild(actions);
            tbody.appendChild(tr);
        });
    }

    async function loadReimbursements() {
        const data = await apiFetch('/api/reimbursements');
        state.reimbursements = data.reimbursements || [];
        const tbody = document.getElementById('reimbursements-tbody');
        if (!tbody) return;
        clearEl(tbody);

        const role = state.me ? state.me.role_code : 'employee';
        state.reimbursements.forEach((r) => {
            const tr = document.createElement('tr');
            tr.appendChild(td(r.reimbursement_code));
            tr.appendChild(td(r.claim_code));
            tr.appendChild(td(r.payee_name));
            tr.appendChild(td('RM ' + r.gross_claim_myr));
            tr.appendChild(td('RM ' + r.advance_deducted_myr));
            tr.appendChild(td('RM ' + r.payable_amount_myr));
            tr.appendChild(badgeCell(r.status));
            tr.appendChild(td(r.payment_reference || '-'));

            const actions = document.createElement('td');
            if (role === 'finance' && r.status !== 'paid' && r.status !== 'rejected') {
                actions.appendChild(actionBtn('Mark Paid', 'btn-success', async () => {
                    const ref = prompt('Enter Bank / DuitNow payment reference:');
                    if (!ref) return;
                    const today = new Date().toISOString().slice(0, 10);
                    await apiFetch('/api/reimbursements/' + r.id + '/payment', {
                        method: 'POST',
                        body: { status: 'paid', payment_method: 'duitnow_manual', payment_reference: ref, payment_date: today },
                    });
                    showToast('Reimbursement marked as paid.', 'success');
                    await loadReimbursements();
                }));
            }
            tr.appendChild(actions);
            tbody.appendChild(tr);
        });
    }

    async function loadBudgets() {
        const data = await apiFetch('/api/budgets');
        state.budgets = data.budgets || [];
        const tbody = document.getElementById('budgets-tbody');
        if (!tbody) return;
        clearEl(tbody);

        state.budgets.forEach((b) => {
            const tr = document.createElement('tr');
            const label = b.department_name || b.project_name || b.trip_title || '-';
            tr.appendChild(td(b.scope_type.toUpperCase() + ': ' + label));
            tr.appendChild(td(b.period_start + ' to ' + b.period_end));
            tr.appendChild(td('RM ' + b.budget_amount_myr));
            tr.appendChild(td('RM ' + b.utilized_myr));
            tr.appendChild(td('RM ' + b.remaining_myr + ' (' + b.utilization_pct + '%)'));
            tr.appendChild(badgeCell(b.alert_state));
            tbody.appendChild(tr);
        });
    }

    async function loadCompanyAdmin() {
        const data = await apiFetch('/api/company/overview');
        state.overview = data;

        const profileForm = document.getElementById('company-profile-form');
        if (profileForm && data.company) {
            ['name', 'ssm_reg_no', 'tin_no', 'sst_no', 'email', 'phone', 'address', 'state', 'postcode'].forEach((f) => {
                const input = profileForm.querySelector('[name="' + f + '"]');
                if (input) input.value = data.company[f] || '';
            });
        }

        const empBody = document.getElementById('employees-tbody');
        if (empBody) {
            clearEl(empBody);
            (data.users || []).forEach((u) => {
                const tr = document.createElement('tr');
                tr.appendChild(td(u.employee_code || '-'));
                tr.appendChild(td(u.full_name));
                tr.appendChild(td(u.email));
                tr.appendChild(td(u.role_name));
                tr.appendChild(td(u.department_name || '-'));
                tr.appendChild(badgeCell(u.status));
                empBody.appendChild(tr);
            });
        }

        const subInfo = document.getElementById('subscription-summary');
        if (subInfo && data.subscription) {
            subInfo.textContent = 'Current Plan: ' + data.subscription.plan_name + ' (RM ' + data.subscription.monthly_price_myr + '/mo, up to ' + data.subscription.max_employees + ' employees) — Status: ' + data.subscription.status;
        }
    }

    async function loadPlatformAdmin() {
        const data = await apiFetch('/api/platform/companies');
        const tbody = document.getElementById('platform-companies-tbody');
        if (!tbody) return;
        clearEl(tbody);

        (data.companies || []).forEach((c) => {
            const tr = document.createElement('tr');
            tr.appendChild(td(c.name));
            tr.appendChild(td(c.ssm_reg_no));
            tr.appendChild(td((c.plan_name || 'None') + ' (' + (c.subscription_status || '-') + ')'));
            tr.appendChild(td(String(c.user_count || 0) + ' / ' + String(c.max_employees || '-')));
            tr.appendChild(badgeCell(c.status));
            const actions = document.createElement('td');
            const nextStatus = c.status === 'active' ? 'suspended' : 'active';
            actions.appendChild(actionBtn(nextStatus === 'suspended' ? 'Suspend' : 'Activate', nextStatus === 'suspended' ? 'btn-danger' : 'btn-success', async () => {
                await apiFetch('/api/platform/companies/' + c.id + '/status', { method: 'POST', body: { status: nextStatus } });
                showToast('Company status updated.', 'success');
                await loadPlatformAdmin();
            }));
            tr.appendChild(actions);
            tbody.appendChild(tr);
        });
    }

    function bindDashboardForms() {
        const tripForm = document.getElementById('trip-create-form');
        if (tripForm) {
            tripForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const fd = new FormData(tripForm);
                try {
                    await apiFetch('/api/trips', { method: 'POST', body: Object.fromEntries(fd.entries()) });
                    showToast('Business trip request submitted.', 'success');
                    tripForm.reset();
                    await loadTrips();
                } catch (err) {
                    showToast(err.message, 'danger');
                }
            });
        }

        const claimForm = document.getElementById('claim-create-form');
        if (claimForm) {
            claimForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const fd = new FormData(claimForm);
                try {
                    const res = await apiFetch('/api/claims', { method: 'POST', body: Object.fromEntries(fd.entries()) });
                    showToast('Draft claim created (#' + res.claim_id + ').', 'success');
                    claimForm.reset();
                    await loadClaims();
                    await openClaimModal(res.claim_id);
                } catch (err) {
                    showToast(err.message, 'danger');
                }
            });
        }

        const itemForm = document.getElementById('claim-item-form');
        if (itemForm) {
            itemForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const fd = new FormData(itemForm);
                const payload = Object.fromEntries(fd.entries());
                const claimId = payload.claim_id;
                try {
                    await apiFetch('/api/claims/' + claimId + '/items', { method: 'POST', body: payload });
                    showToast('Expense item added & converted to MYR.', 'success');
                    itemForm.reset();
                    await openClaimModal(claimId);
                    await loadClaims();
                } catch (err) {
                    showToast(err.message, 'danger');
                }
            });
        }

        const receiptForm = document.getElementById('receipt-upload-form');
        if (receiptForm) {
            receiptForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const itemId = document.getElementById('upload-item-id').value;
                if (!itemId) {
                    showToast('Select an item first by clicking Upload on its row.', 'danger');
                    return;
                }
                const fd = new FormData(receiptForm);
                try {
                    await apiFetch('/api/expense-items/' + itemId + '/receipts', { method: 'POST', body: fd });
                    showToast('Receipt uploaded securely.', 'success');
                    receiptForm.reset();
                    const claimId = document.getElementById('item-claim-id').value;
                    if (claimId) await openClaimModal(claimId);
                } catch (err) {
                    showToast(err.message, 'danger');
                }
            });
        }

        const advForm = document.getElementById('advance-create-form');
        if (advForm) {
            advForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const fd = new FormData(advForm);
                try {
                    await apiFetch('/api/advances', { method: 'POST', body: Object.fromEntries(fd.entries()) });
                    showToast('Cash advance requested.', 'success');
                    advForm.reset();
                    await loadAdvances();
                } catch (err) {
                    showToast(err.message, 'danger');
                }
            });
        }

        const budgetForm = document.getElementById('budget-create-form');
        if (budgetForm) {
            budgetForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const fd = new FormData(budgetForm);
                try {
                    await apiFetch('/api/budgets', { method: 'POST', body: Object.fromEntries(fd.entries()) });
                    showToast('Budget created.', 'success');
                    budgetForm.reset();
                    await loadBudgets();
                } catch (err) {
                    showToast(err.message, 'danger');
                }
            });
        }

        const profileForm = document.getElementById('company-profile-form');
        if (profileForm) {
            profileForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const fd = new FormData(profileForm);
                try {
                    await apiFetch('/api/company/profile', { method: 'POST', body: Object.fromEntries(fd.entries()) });
                    showToast('Company profile saved.', 'success');
                } catch (err) {
                    showToast(err.message, 'danger');
                }
            });
        }

        const inviteForm = document.getElementById('invite-employee-form');
        if (inviteForm) {
            inviteForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const fd = new FormData(inviteForm);
                try {
                    await apiFetch('/api/company/employees', { method: 'POST', body: Object.fromEntries(fd.entries()) });
                    showToast('Employee invitation sent.', 'success');
                    inviteForm.reset();
                    await loadCompanyAdmin();
                } catch (err) {
                    showToast(err.message, 'danger');
                }
            });
        }

        const subForm = document.getElementById('subscription-change-form');
        if (subForm) {
            subForm.addEventListener('submit', async (e) => {
                e.preventDefault();
                const fd = new FormData(subForm);
                try {
                    await apiFetch('/api/company/subscription', { method: 'POST', body: Object.fromEntries(fd.entries()) });
                    showToast('Subscription plan updated.', 'success');
                    await loadCompanyAdmin();
                } catch (err) {
                    showToast(err.message, 'danger');
                }
            });
        }
    }

    async function initDashboard() {
        const shell = document.querySelector('.app-shell');
        if (!shell) return;

        document.querySelectorAll('[data-tab]').forEach((btn) => {
            btn.addEventListener('click', () => switchTab(btn.getAttribute('data-tab')));
        });

        const menuBtn = document.getElementById('mobile-menu-toggle');
        const sidebar = document.getElementById('app-sidebar');
        if (menuBtn && sidebar) {
            menuBtn.addEventListener('click', () => sidebar.classList.toggle('open'));
        }

        const closeModalBtn = document.getElementById('close-claim-modal');
        const claimModal = document.getElementById('claim-detail-modal');
        if (closeModalBtn && claimModal) {
            closeModalBtn.addEventListener('click', () => claimModal.classList.add('hidden'));
        }

        const logoutBtn = document.getElementById('logout-btn');
        if (logoutBtn) {
            logoutBtn.addEventListener('click', async () => {
                try {
                    const data = await apiFetch('/api/auth/logout', { method: 'POST', body: {} });
                    window.location.href = url(data.redirect || '/login');
                } catch (err) {
                    window.location.href = url('/login');
                }
            });
        }

        const tripFilter = document.getElementById('trip-filter-status');
        if (tripFilter) tripFilter.addEventListener('change', loadTrips);

        const claimFilter = document.getElementById('claim-filter-status');
        if (claimFilter) claimFilter.addEventListener('change', loadClaims);

        bindDashboardForms();

        try {
            state.me = await apiFetch('/api/auth/me');
            await loadOverview();
        } catch (err) {
            showToast(err.message, 'danger');
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        bindAuthForms();
        initDashboard();
    });
})();
