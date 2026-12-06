/**
 * Venyo Admin - Campaigns and credits (Release B)
 */
$(document).ready(function () {
    if (!ADMIN_AUTH.requireAuth()) return;
    ADMIN_UI.setActiveNav('campaigns.html');
    const admin = ADMIN_AUTH.getUser();
    if (admin) { $('#admin-name').text(admin.name || 'Admin'); $('#admin-avatar').text((admin.name || 'A').charAt(0).toUpperCase()); }
    $('#btn-logout').on('click', () => ADMIN_AUTH.logout());

    const esc = (v) => $('<div>').text(v == null ? '' : String(v)).html();
    const num = (n) => (n == null ? '-' : Number(n).toLocaleString('en-US', { maximumFractionDigits: 2 }));
    const pct = (n) => (n == null ? '-' : num(n) + '%');
    const KEYS = ['credit_price', 'free_credits', 'alert_email', 'campaign_weekly_limit', 'campaign_autopause', 'campaign_pause_bounces', 'campaign_pause_complaints', 'crm_confirmation_emails'];

    function errorText(xhr) {
        const r = xhr && xhr.responseJSON;
        if (r && r.errors) { const f = Object.values(r.errors)[0]; return Array.isArray(f) ? f[0] : String(f); }
        return (r && r.message) || 'Something went wrong.';
    }
    const fail = (xhr) => ADMIN_UI.showToast(errorText(xhr), 'danger');

    function loadOverview() {
        ADMIN_API.get('/campaigns/overview').done(function (res) {
            const d = res.data;
            $('#t-campaigns').text(num(d.totals.campaigns));
            $('#t-sent').text(num(d.totals.sent));
            $('#t-clicked').text(num(d.totals.clicked));
            $('#t-booked').text(num(d.totals.booked));
            $('#t-rate').text(pct(d.totals.booking_rate));
            $('#t-avg-rate').text(pct(d.totals.avg_booking_rate));
            $('#t-base').text(num(d.totals.baseline_rate));
            $('#a-party').text(num(d.averages.party_size));
            $('#a-spend').text(num(d.averages.declared_spend));
            $('#a-preorder').text(num(d.averages.preorder_amount));
            [['u', d.unsubscribes, 'unsubscribes'], ['c', d.complaints, 'complaints'], ['b', d.bounces, 'failed addresses']].forEach(function (x) {
                $('#' + x[0] + '-total').text(num(x[1].total));
                $('#' + x[0] + '-week').text(num(x[1].week));
                $('#' + x[0] + '-month').text(num(x[1].month));
                $('#' + x[0] + '-top').text(x[1].top ? 'Most ' + x[2] + ': ' + x[1].top.restaurant + ' (' + num(x[1].top.count) + ')' : '');
            });

            $('#paused-box').html((d.paused || []).map(p => `
                <div class="vx-warn"><b>${esc(p.name)}</b>: campaigns paused automatically. ${esc(p.reason || '')}
                    <button class="btn btn-primary btn-sm p-resume" data-id="${p.id}" style="margin-left:10px;">Resume</button></div>`).join(''));

            const $b = $('#camp-body').empty();
            if (!d.campaigns.length) $b.html('<tr><td colspan="13">No campaigns yet.</td></tr>');
            d.campaigns.forEach(c => $b.append(`<tr>
                <td>${esc(c.restaurant)}</td><td><b>${esc(c.name)}</b>${c.hold_reason ? `<div class="vx-note">${esc(c.hold_reason)}</div>` : ''}</td><td>${esc(c.offer)}</td>
                <td>${esc(c.status)}</td><td>${esc(c.period)}</td><td>${num(c.sent)}</td><td>${num(c.clicked)}</td><td>${num(c.booked)}</td>
                <td>${pct(c.booking_rate)}</td><td>${num(c.not_delivered)}</td><td>${num(c.complaints)}</td><td>${num(c.unsubscribed)}</td><td>${num(c.credits)}</td></tr>`));

            const $bal = $('#bal-body').empty();
            if (!d.balances.length) $bal.html('<tr><td colspan="3">No restaurant has credits yet.</td></tr>');
            d.balances.forEach(r => $bal.append(`<tr><td>${esc(r.name)}</td><td>${num(r.balance)}</td><td>${r.free_given ? 'Yes' : 'No'}</td></tr>`));
        }).fail(fail);
    }

    $(document).on('click', '.p-resume', function () {
        ADMIN_API.post('/campaigns/resume/' + $(this).data('id'), {}).done(function () { ADMIN_UI.showToast('Campaigns resumed.', 'success'); loadOverview(); }).fail(fail);
    });

    /* ---------- settings ---------- */
    function fillSettings(d) {
        KEYS.forEach(k => $('#s-' + k).val(d[k]));
        $('#s-ses').val(d.ses_webhook_url);
        $('#s-mailhost').text(d.mail_host || '-');
        $('#s-mailfrom').text(d.mail_from || '-');
    }
    function loadSettings() { ADMIN_API.get('/campaign-settings').done(res => fillSettings(res.data)).fail(fail); }
    $('#s-save').on('click', function () {
        const data = {};
        KEYS.forEach(k => { data[k] = $('#s-' + k).val(); });
        ADMIN_API.put('/campaign-settings', data).done(function (res) { fillSettings(res.data); ADMIN_UI.showToast('Settings saved.', 'success'); }).fail(fail);
    });

    /* ---------- packages ---------- */
    function drawPackages(list) {
        const $b = $('#pkg-body').empty();
        list.forEach(p => $b.append(`<tr data-id="${p.id}">
            <td><input class="admin-form-control k-name" value="${esc(p.name)}"></td>
            <td><input type="number" class="admin-form-control k-credits" value="${p.credits}" style="max-width:110px;"></td>
            <td><input type="number" class="admin-form-control k-price" value="${p.price}" style="max-width:130px;"></td>
            <td>${num(p.price / p.credits)}</td>
            <td><input type="number" class="admin-form-control k-sort" value="${p.sort_order}" style="max-width:80px;"></td>
            <td><input type="checkbox" class="k-active" ${p.is_active ? 'checked' : ''}></td>
            <td><button class="btn btn-secondary btn-sm k-save">Save</button> <button class="btn btn-danger btn-sm k-del"><i class="fa fa-trash"></i></button></td></tr>`));
    }
    function loadPackages() { ADMIN_API.get('/credit-packages').done(res => drawPackages(res.data)).fail(fail); }
    $('#p-add').on('click', function () {
        ADMIN_API.post('/credit-packages', { name: $('#p-name').val(), credits: $('#p-credits').val(), price: $('#p-price').val(), sort_order: $('#p-sort').val() || 0, is_active: true })
            .done(function (res) { drawPackages(res.data); $('#p-name, #p-credits, #p-price').val(''); ADMIN_UI.showToast('Package added.', 'success'); }).fail(fail);
    });
    $(document).on('click', '.k-save', function () {
        const $r = $(this).closest('tr');
        ADMIN_API.put('/credit-packages/' + $r.data('id'), { name: $r.find('.k-name').val(), credits: $r.find('.k-credits').val(), price: $r.find('.k-price').val(), sort_order: $r.find('.k-sort').val() || 0, is_active: $r.find('.k-active').is(':checked') })
            .done(function (res) { drawPackages(res.data); ADMIN_UI.showToast('Package saved.', 'success'); }).fail(fail);
    });
    $(document).on('click', '.k-del', function () {
        const id = $(this).closest('tr').data('id');
        ADMIN_UI.confirm('Delete package', 'Restaurants will no longer be able to buy this package.', 'Delete').then(function (r) {
            if (r.isConfirmed) ADMIN_API.delete('/credit-packages/' + id).done(res => drawPackages(res.data)).fail(fail);
        });
    });

    /* ---------- credits by hand ---------- */
    let searchTimer = null;
    $('#g-search').on('input', function () {
        clearTimeout(searchTimer);
        const q = this.value;
        searchTimer = setTimeout(function () {
            ADMIN_API.get('/credits/restaurants', { q: q }).done(function (res) {
                $('#g-restaurant').html(res.data.map(r => `<option value="${r.id}">${esc(r.name)} (balance ${num(r.balance)})</option>`).join('') || '<option value="">No restaurant found</option>');
            });
        }, 300);
    });
    $('#g-save').on('click', function () {
        const id = $('#g-restaurant').val();
        if (!id) { ADMIN_UI.showToast('Choose a restaurant first.', 'danger'); return; }
        ADMIN_API.post('/credits/grant/' + id, { credits: $('#g-credits').val(), note: $('#g-note').val() })
            .done(function (res) { ADMIN_UI.showToast('New balance: ' + num(res.data.balance) + ' credits.', 'success'); $('#g-credits, #g-note').val(''); $('#g-search').trigger('input'); loadOverview(); }).fail(fail);
    });

    $('#btn-refresh').on('click', function () { loadOverview(); loadSettings(); loadPackages(); });
    loadOverview(); loadSettings(); loadPackages();
});
