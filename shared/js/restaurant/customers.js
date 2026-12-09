/**
 * Venyo Restaurant - Customers (CRM, Release A)
 * Guest list with tabs, guest profile, Add Customer, file import, High Spender amount.
 * The diner's email address is never shown here (the server does not send it).
 */
$(document).ready(function () {
    REST_AUTH.checkAccess();

    const esc = (v) => VENYO_UI.escapeHtml(v == null ? '' : String(v));
    const LABEL_TEXT = {
        new: 'First-timer', returning: 'Returning', regular: 'Regular', vip: 'VIP',
        inactive: 'Inactive', high_spender: 'High Spender', birthday: 'Birthday'
    };
    const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

    // customers.html?audience=ID shows the people of one saved audience (from the Audiences page)
    const audienceId = new URLSearchParams(window.location.search).get('audience');
    if (audienceId) {
        $('.crm-tab').removeClass('active');
        $('#crm-tabs').before('<div class="crm-small" style="margin-bottom:10px;">Showing one saved audience. <a href="customers.html">Show all customers</a></div>');
    }

    let tab = 'all';
    let q = '';
    let searchTimer = null;
    let currentGuest = null;
    let paused = false;

    $('#sidebar-toggle').on('click', () => $('#sidebar').toggleClass('open'));

    /* ---------- helpers ---------- */
    function money(n) {
        return Number(n || 0).toLocaleString('en-US', { maximumFractionDigits: 2 }) + ' EGP';
    }
    function dateText(d) {
        if (!d) return '-';
        const x = new Date(String(d).substring(0, 10) + 'T00:00:00');
        return isNaN(x) ? '-' : x.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
    }
    function labelsHtml(labels) {
        if (!labels || !labels.length) return '<span class="text-muted">-</span>';
        return labels.map(l => `<span class="crm-label ${esc(l)}">${esc(LABEL_TEXT[l] || l)}</span>`).join('');
    }
    function openModal(id) { $('#' + id).css('display', 'flex'); }
    function closeModal(id) { $('#' + id).hide(); }
    function showError($el, msg) { $el.text(msg).show(); }
    function errorText(xhr, fallback) {
        const r = xhr && xhr.responseJSON;
        if (r && r.errors) {
            const first = Object.values(r.errors)[0];
            return Array.isArray(first) ? first[0] : String(first);
        }
        return (r && r.message) || fallback || 'Something went wrong.';
    }

    $(document).on('click', '[data-close]', function () { closeModal($(this).data('close')); });
    $('.modal-overlay').on('mousedown', function (e) { if (e.target === this) $(this).hide(); });

    /* ---------- list ---------- */
    function loadCounts() {
        VENYO_API.get('/restaurant/crm/tab-counts', null, true).done(function (res) {
            if (!res.success) return;
            Object.keys(res.data.counts).forEach(k => $('[data-n="' + k + '"]').text(res.data.counts[k]));
            paused = !!res.data.paused;
            $('#crm-paused').toggle(paused);
        });
    }

    function loadGuests(page) {
        const params = { tab: tab, page: page || 1, limit: 15 };
        if (audienceId) params.audience = audienceId;
        if (q) params.q = q;
        VENYO_API.get('/restaurant/crm/guests', params, true)
            .done(function (res) {
                if (!res.success) return;
                renderRows(res.data || []);
                VENYO_UI.renderPagination(res, '#pagination-container', (p) => loadGuests(p));
            })
            .fail(function () {
                $('#crm-body').html('<tr><td colspan="6" class="empty-state">Failed to load customers</td></tr>');
            });
    }

    function renderRows(rows) {
        const $b = $('#crm-body').empty();
        if (!rows.length) {
            $b.html('<tr><td colspan="6" class="empty-state"><i class="fa fa-users"></i> No customers here yet. A guest appears after you press Complete on a reservation, or when you add or import customers.</td></tr>');
            return;
        }
        rows.forEach(g => {
            $b.append(`
                <tr class="crm-row" data-id="${esc(g.id)}">
                    <td><strong>${esc(g.name)}</strong></td>
                    <td>${esc(g.phone || '-')}</td>
                    <td>${esc(dateText(g.last_visit))}</td>
                    <td>${esc(g.total_visits)}</td>
                    <td>${esc(money(g.total_spent))}</td>
                    <td>${labelsHtml(g.labels)}</td>
                </tr>`);
        });
    }

    $('#crm-tabs').on('click', '.crm-tab', function () {
        if (audienceId) { window.location.href = 'customers.html'; return; }
        $('.crm-tab').removeClass('active');
        $(this).addClass('active');
        tab = $(this).data('tab');
        loadGuests(1);
    });

    $('#crm-search').on('input', function () {
        clearTimeout(searchTimer);
        const v = $(this).val().trim();
        searchTimer = setTimeout(function () { q = v; loadGuests(1); }, 350);
    });

    /* ---------- profile (Screen 2) ---------- */
    $('#crm-body').on('click', '.crm-row', function () { openProfile($(this).data('id')); });

    function openProfile(id) {
        currentGuest = id;
        $('#pf-name').text('Customer');
        $('#pf-body').html('<div class="loading-skeleton">Loading...</div>');
        openModal('profile-modal');
        loadProfile(id);
    }

    function loadProfile(id) {
        VENYO_API.get('/restaurant/crm/guests/' + encodeURIComponent(id), null, true)
            .done(function (res) { if (res.success) renderProfile(res.data); })
            .fail(function () { $('#pf-body').html('<div class="empty-state">Could not load this customer.</div>'); });
    }

    function renderProfile(g) {
        $('#pf-name').text(g.name);

        let bday = '-';
        if (g.birth_day && g.birth_month) bday = g.birth_day + ' ' + MONTHS[g.birth_month - 1];

        let adj = '';
        if (Number(g.spend_adjustment) !== 0) {
            const sign = g.spend_adjustment > 0 ? '+' : '-';
            adj = `<div class="crm-small">Includes ${sign}${esc(money(Math.abs(g.spend_adjustment)))} added by the manager</div>`;
        }

        const visits = (g.visits || []).map(v => `
            <div class="crm-visit">
                <span>${esc(dateText(v.date))} &middot; ${esc(v.guests_count || '-')} guests${v.occasion ? ' &middot; ' + esc(v.occasion) : ''}</span>
                <span>${v.has_preorder ? 'Pre-order ' + esc(money(v.preorder_total)) : 'No pre-order'}</span>
            </div>`).join('') || '<div class="crm-small">No visits through Venyo yet.</div>';

        const notes = (g.notes || []).map(n => `
            <div class="crm-note">
                <div>${esc(n.body)}<small>${esc(dateText(n.created_at))}</small></div>
                <button type="button" class="pf-del-note" data-note="${esc(n.id)}" title="Delete note"><i class="fa fa-trash"></i></button>
            </div>`).join('') || '<div class="crm-small">No notes yet. Notes are private to your restaurant.</div>';

        const dietary = (g.allergies_and_dietary || []).length
            ? g.allergies_and_dietary.map(x => `<div>${esc(x)}</div>`).join('')
            : '<span class="crm-small">None recorded.</span>';

        $('#pf-body').html(`
            <div>${labelsHtml(g.labels)}</div>
            <div class="crm-grid">
                <div class="crm-stat"><div class="k">Phone</div><div class="v" style="font-size:16px;">${esc(g.phone || '-')}</div></div>
                <div class="crm-stat"><div class="k">Last visit</div><div class="v" style="font-size:16px;">${esc(dateText(g.last_visit))}</div></div>
                <div class="crm-stat"><div class="k">Total visits</div><div class="v">${esc(g.total_visits)}</div>
                    <div class="crm-small">${esc(g.visits_before_venyo)} before Venyo &middot; ${esc(g.visits_through_venyo)} through Venyo</div></div>
                <div class="crm-stat"><div class="k">Total spent</div><div class="v">${esc(money(g.total_spent))}</div>${adj}</div>
                <div class="crm-stat"><div class="k">Birthday</div><div class="v" style="font-size:16px;">${esc(bday)}</div></div>
                <div class="crm-stat"><div class="k">Marketing emails</div><div class="v" style="font-size:16px;">${esc(g.marketing)}</div></div>
            </div>

            <div class="crm-section">
                <h4>Edit total spent</h4>
                <div class="crm-inline">
                    <input type="number" id="pf-spent" class="filter-input" min="0" step="0.01" value="${esc(g.total_spent)}">
                    <button type="button" class="btn-filter" id="pf-save-spent">Save</button>
                </div>
                <div class="crm-small">Pre-orders on completed reservations are added automatically. You can raise or lower the total to match the real bill. It never goes below zero.</div>
            </div>

            <div class="crm-section">
                <h4>Edit total visits (promote or demote)</h4>
                <div class="crm-inline">
                    <input type="number" id="pf-visits" class="filter-input" min="${esc(g.visits_through_venyo)}" step="1" value="${esc(g.total_visits)}">
                    <button type="button" class="btn-filter" id="pf-save-visits">Save</button>
                </div>
                <div class="crm-inline" style="margin-top:6px;">
                    <button type="button" class="btn-filter secondary pf-step" data-v="2">Returning (2)</button>
                    <button type="button" class="btn-filter secondary pf-step" data-v="3">Regular (3)</button>
                    <button type="button" class="btn-filter secondary pf-step" data-v="5">VIP (5)</button>
                </div>
                <div class="crm-small">The ladder: 1 visit First-timer, 2 Returning, 3 or 4 Regular, 5 or more VIP. It sets his label, his badge for your host and his pre-order deposit. Visits through Venyo stay, so the total cannot go below ${esc(g.visits_through_venyo)}.</div>
            </div>

            <div class="crm-section"><h4>Allergies and dietary notes</h4>${dietary}</div>

            <div class="crm-section">
                <h4>Notes</h4>
                ${notes}
                <div class="crm-inline" style="margin-top:8px;">
                    <input type="text" id="pf-note" class="filter-input" style="max-width:none; flex:1;" maxlength="2000" placeholder="Add a private note">
                    <button type="button" class="btn-filter secondary" id="pf-add-note">Add note</button>
                </div>
            </div>

            <div class="crm-section"><h4>Visit history</h4>${visits}</div>
        `);
    }

    $('#pf-body').on('click', '#pf-save-spent', function () {
        const val = $('#pf-spent').val();
        if (val === '' || Number(val) < 0) { VENYO_UI.showToast('Enter a valid amount.', 'warning'); return; }
        VENYO_API.put('/restaurant/crm/guests/' + encodeURIComponent(currentGuest) + '/spend', { total_spent: Number(val) }, true)
            .done(function (res) {
                if (res.success) { renderProfile(res.data); VENYO_UI.showToast('Total spent updated.', 'success'); loadGuests(1); loadCounts(); }
            })
            .fail(function (xhr) { VENYO_UI.showToast(errorText(xhr), 'danger'); });
    });

    // Release C3 (B91): the manager promotes or demotes a guest by setting his total visits.
    $('#pf-body').on('click', '.pf-step', function () {
        $('#pf-visits').val($(this).data('v'));
        $('#pf-save-visits').trigger('click');
    });

    $('#pf-body').on('click', '#pf-save-visits', function () {
        const val = $('#pf-visits').val();
        if (val === '' || Number(val) < 0 || !Number.isInteger(Number(val))) { VENYO_UI.showToast('Enter a whole number of visits.', 'warning'); return; }
        VENYO_API.put('/restaurant/crm/guests/' + encodeURIComponent(currentGuest) + '/visits', { total_visits: Number(val) }, true)
            .done(function (res) {
                if (res.success) { renderProfile(res.data); VENYO_UI.showToast('Visits updated.', 'success'); loadGuests(1); loadCounts(); }
            })
            .fail(function (xhr) { VENYO_UI.showToast(errorText(xhr), 'danger'); });
    });

    $('#pf-body').on('click', '#pf-add-note', function () {
        const body = $('#pf-note').val().trim();
        if (!body) return;
        VENYO_API.post('/restaurant/crm/guests/' + encodeURIComponent(currentGuest) + '/notes', { body: body }, true)
            .done(function (res) { if (res.success) renderProfile(res.data); })
            .fail(function (xhr) { VENYO_UI.showToast(errorText(xhr), 'danger'); });
    });

    $('#pf-body').on('click', '.pf-del-note', function () {
        const noteId = $(this).data('note');
        VENYO_API.delete('/restaurant/crm/guests/' + encodeURIComponent(currentGuest) + '/notes/' + encodeURIComponent(noteId), null, true)
            .done(function (res) { if (res.success) renderProfile(res.data); })
            .fail(function (xhr) { VENYO_UI.showToast(errorText(xhr), 'danger'); });
    });

    /* ---------- Add Customer ---------- */
    $('#btn-add-customer').on('click', function () {
        if (paused) { VENYO_UI.showToast('Importing is paused. Please contact Venyo support.', 'warning'); return; }
        $('#add-modal input[type=text], #add-modal input[type=email], #add-modal input[type=number]:not(#ac-visits), #add-modal input[type=date]').val('');
        $('#ac-visits').val(0);
        $('#ac-consent').prop('checked', false);
        $('#ac-error').hide();
        openModal('add-modal');
    });

    $('#ac-save').on('click', function () {
        const $err = $('#ac-error').hide();
        if (!$('#ac-consent').is(':checked')) { return showError($err, 'Please tick the box confirming that this person has dealt with your restaurant.'); }
        const data = {
            name: $('#ac-name').val().trim(),
            phone: $('#ac-phone').val().trim(),
            email: $('#ac-email').val().trim(),
            birthday: $('#ac-birthday').val().trim(),
            previous_visits: $('#ac-visits').val(),
            last_visit_date: $('#ac-last').val(),
            total_spent: $('#ac-spent').val(),
            notes: $('#ac-notes').val().trim(),
            consent_confirmed: true
        };
        const $btn = $(this);
        VENYO_UI.setLoading($btn, true);
        VENYO_API.post('/restaurant/crm/guests', data, true)
            .done(function (res) {
                if (res.success) {
                    closeModal('add-modal');
                    VENYO_UI.showToast('Guest added.', 'success');
                    loadGuests(1); loadCounts();
                }
            })
            .fail(function (xhr) { showError($err, errorText(xhr, 'Could not add this customer.')); })
            .always(function () { VENYO_UI.setLoading($btn, false); });
    });

    /* ---------- Import ---------- */
    $('#btn-import').on('click', function () {
        if (paused) { VENYO_UI.showToast('Importing is paused. Please contact Venyo support.', 'warning'); return; }
        $('#im-file').val('');
        $('#im-consent').prop('checked', false);
        $('#im-error').hide();
        $('#im-result').hide().empty();
        openModal('import-modal');
    });

    function authHeaders() {
        const token = localStorage.getItem(VENYO_CONFIG.STORAGE_KEYS.OWNER_TOKEN);
        return token ? { 'Authorization': 'Bearer ' + token, 'Accept': 'application/json' } : { 'Accept': 'application/json' };
    }

    $('#dl-template').on('click', function (e) {
        e.preventDefault();
        fetch(VENYO_CONFIG.API_BASE_URL + '/restaurant/crm/import/template', { headers: authHeaders() })
            .then(r => { if (!r.ok) throw new Error('failed'); return r.blob(); })
            .then(blob => {
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url; a.download = 'venyo-customers-template.csv';
                document.body.appendChild(a); a.click(); a.remove();
                setTimeout(() => URL.revokeObjectURL(url), 1000);
            })
            .catch(() => VENYO_UI.showToast('Could not download the template.', 'danger'));
    });

    $('#im-upload').on('click', function () {
        const $err = $('#im-error').hide();
        const $res = $('#im-result').hide().empty();
        const file = $('#im-file')[0].files[0];
        if (!file) { return showError($err, 'Please choose the CSV file.'); }
        if (!$('#im-consent').is(':checked')) { return showError($err, 'Please tick the box confirming that these people have dealt with your restaurant.'); }

        const fd = new FormData();
        fd.append('file', file);
        fd.append('consent_confirmed', '1');

        const $btn = $(this);
        VENYO_UI.setLoading($btn, true);
        fetch(VENYO_CONFIG.API_BASE_URL + '/restaurant/crm/import', { method: 'POST', headers: authHeaders(), body: fd })
            .then(r => r.json().then(j => ({ ok: r.ok, body: j })))
            .then(function (out) {
                if (!out.ok || !out.body.success) {
                    let msg = out.body && out.body.message ? out.body.message : 'The import failed.';
                    if (out.body && out.body.errors) { const f = Object.values(out.body.errors)[0]; msg = Array.isArray(f) ? f[0] : msg; }
                    return showError($err, msg);
                }
                const d = out.body.data;
                let html = `<div class="crm-ok">${esc(d.added)} customers added out of ${esc(d.rows_total)} rows. ${esc(d.duplicates)} already in your list, ${esc(d.rejected)} rejected.</div>`;
                if (d.errors && d.errors.length) {
                    html += '<div class="crm-small"><strong>Rejected rows:</strong><br>' +
                        d.errors.map(e => 'Row ' + esc(e.row) + ': ' + esc(e.reason)).join('<br>') + '</div>';
                }
                $res.html(html).show();
                loadGuests(1); loadCounts();
            })
            .catch(() => showError($err, 'The import failed. Please try again.'))
            .finally(() => VENYO_UI.setLoading($btn, false));
    });

    /* ---------- High Spender amount ---------- */
    $('#btn-settings').on('click', function () {
        $('#hs-error').hide();
        VENYO_API.get('/restaurant/crm/settings', null, true).done(function (res) {
            if (res.success) { $('#hs-amount').val(res.data.high_spender_amount); openModal('settings-modal'); }
        });
    });

    $('#hs-save').on('click', function () {
        const v = $('#hs-amount').val();
        if (v === '' || Number(v) < 0) { return showError($('#hs-error'), 'Enter a valid amount.'); }
        VENYO_API.put('/restaurant/crm/settings', { high_spender_amount: Number(v) }, true)
            .done(function (res) {
                if (res.success) { closeModal('settings-modal'); VENYO_UI.showToast('Saved.', 'success'); loadGuests(1); loadCounts(); }
            })
            .fail(function (xhr) { showError($('#hs-error'), errorText(xhr)); });
    });

    /* ---------- start ---------- */
    loadCounts();
    loadGuests(1);
});
