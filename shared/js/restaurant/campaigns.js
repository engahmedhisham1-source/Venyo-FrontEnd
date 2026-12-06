/**
 * Venyo Restaurant - Campaigns list (Release B, Screen 5)
 */
$(document).ready(function () {
    REST_AUTH.checkAccess();

    const esc = (v) => VENYO_UI.escapeHtml(v == null ? '' : String(v));
    const num = (n) => (n == null ? '-' : Number(n).toLocaleString('en-US', { maximumFractionDigits: 2 }));
    const pct = (n) => (n == null ? '-' : num(n) + '%');
    let rows = [];
    let tab = 'all';

    $('#sidebar-toggle').on('click', () => $('#sidebar').toggleClass('open'));
    $(document).on('click', '[data-close]', function () { $('#' + $(this).data('close')).hide(); });
    $('.modal-overlay').on('mousedown', function (e) { if (e.target === this) $(this).hide(); });

    function errorText(xhr, fallback) {
        const r = xhr && xhr.responseJSON;
        if (r && r.errors) { const f = Object.values(r.errors)[0]; return Array.isArray(f) ? f[0] : String(f); }
        return (r && r.message) || fallback || 'Something went wrong.';
    }

    function statusText(c) {
        if (c.status === 'scheduled' && c.hold_reason) return 'Scheduled (waiting)';
        return c.status.charAt(0).toUpperCase() + c.status.slice(1);
    }

    function draw() {
        const $b = $('#cmp-body').empty();
        const list = rows.filter(c => tab === 'all' || c.status === tab);
        if (!list.length) {
            $b.html(`<tr><td colspan="9" class="empty-state">${rows.length ? 'No campaigns in this tab.' : 'No campaigns yet. Press "Create Campaign".'}</td></tr>`);
            return;
        }
        list.forEach(c => {
            const started = c.status === 'active' || c.status === 'completed';
            const open = c.status === 'draft'
                ? 'campaign-builder.html?id=' + encodeURIComponent(c.id)
                : 'campaign-view.html?id=' + encodeURIComponent(c.id);
            $b.append(`
                <tr class="cmp-row" data-href="${esc(open)}">
                    <td><strong>${esc(c.name || '(no name yet)')}</strong>${c.hold_reason ? `<span class="cmp-sub" style="color:#9a6b00;">${esc(c.hold_reason)}</span>` : ''}</td>
                    <td>${esc(c.audience || '(no audience chosen yet)')}${c.people != null ? `<span class="cmp-sub">${num(c.people)} people</span>` : ''}</td>
                    <td><span class="cmp-status ${esc(c.status)}">${esc(statusText(c))}</span></td>
                    <td>${esc(c.period || '-')}</td>
                    <td>${started ? num(c.sent) : '-'}</td>
                    <td>${started ? num(c.clicked) : '-'}</td>
                    <td>${started ? num(c.booked) : '-'}</td>
                    <td>${started ? pct(c.roi_percent) : '-'}</td>
                    <td>${c.status === 'draft' ? `<button class="btn-filter secondary c-del" data-id="${esc(c.id)}" style="padding:6px 10px;" title="Delete draft"><i class="fa fa-trash"></i></button>` : ''}</td>
                </tr>`);
        });
    }

    function load() {
        VENYO_API.get('/restaurant/campaigns', null, true)
            .done(function (res) {
                if (!res.success) return;
                const d = res.data;
                rows = d.campaigns;
                $('#bx-total').text(num(d.boxes.total_campaigns));
                $('#bx-active').text(num(d.boxes.active_campaigns));
                $('#bx-sent').text(num(d.boxes.emails_sent));
                $('#bx-booked').text(num(d.boxes.bookings));
                $('#tt-sent').text(num(d.totals.sent));
                $('#tt-clicked').text(num(d.totals.clicked));
                $('#tt-booked').text(num(d.totals.booked));
                $('#tt-rate').text(pct(d.totals.booking_rate));
                $('#tt-guests').text(num(d.totals.guests));
                $('#tt-cost').text(num(d.totals.cost_egp));
                $('#tt-roi').text(d.average_spend ? pct(d.totals.roi_percent) : 'Set average spend');
                $('#cr-balance').text(num(d.balance) + ' credits');
                $('#cr-price').text('1 credit sends 1 email. 1 credit = ' + num(d.credit_price) + ' EGP');
                $('#cr-avg').text(d.average_spend ? num(d.average_spend) + ' EGP' : 'Not set');
                $('#avg-amount').val(d.average_spend || '');
                Object.keys(d.counts).forEach(k => $(`#cmp-tabs [data-n="${k}"]`).text('(' + d.counts[k] + ')'));
                if (d.paused) {
                    $('#cmp-paused').text('Venyo has paused your campaigns for a review' + (d.paused_reason ? ': ' + d.paused_reason : '.') + ' Please contact Venyo.').show();
                    $('#btn-create').css({ 'pointer-events': 'none', opacity: .5 });
                }
                draw();
            })
            .fail(function (xhr) {
                $('#cmp-locked').text(errorText(xhr, 'Failed to load campaigns.')).show();
                $('#cmp-body').html('<tr><td colspan="9" class="empty-state">-</td></tr>');
                if (xhr.status === 403) $('#btn-create, #btn-buy').css({ 'pointer-events': 'none', opacity: .5 });
            });
    }

    $('#cmp-tabs').on('click', '.crm-tab', function () {
        tab = $(this).data('tab');
        $('#cmp-tabs .crm-tab').removeClass('active');
        $(this).addClass('active');
        draw();
    });

    $('#cmp-body').on('click', '.cmp-row', function (e) {
        if ($(e.target).closest('.c-del').length) return;
        window.location.href = $(this).data('href');
    });

    $('#cmp-body').on('click', '.c-del', function () {
        const id = $(this).data('id');
        Swal.fire({ title: 'Delete this draft?', icon: 'warning', showCancelButton: true, confirmButtonText: 'Delete', confirmButtonColor: '#b3261e' })
            .then(r => {
                if (!r.isConfirmed) return;
                VENYO_API.delete('/restaurant/campaigns/' + encodeURIComponent(id), null, true)
                    .done(load)
                    .fail(xhr => VENYO_UI.showToast(errorText(xhr), 'danger'));
            });
    });

    /* ---------- credits ---------- */
    $('#btn-buy').on('click', function () { VENYO_CREDITS.open(load); });

    $('#btn-history').on('click', function () {
        const names = { free_grant: 'Free credits from Venyo', topup: 'Credits bought', campaign: 'Campaign sent', refund_failed: 'Email could not be sent (credit returned)', admin: 'Changed by Venyo' };
        VENYO_CREDITS.load(function (d) {
            const $b = $('#hist-body').empty();
            if (!d.history.length) $b.html('<tr><td colspan="4" class="empty-state">Nothing yet.</td></tr>');
            d.history.forEach(h => {
                const when = new Date(h.date).toLocaleString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
                $b.append(`<tr><td>${esc(when)}</td><td>${esc(names[h.reason] || h.reason)}${h.note ? `<span class="cmp-sub">${esc(h.note)}</span>` : ''}</td>
                    <td style="font-weight:700;color:${h.change > 0 ? '#1c7c3a' : '#b3261e'};">${h.change > 0 ? '+' : ''}${num(h.change)}</td><td>${num(h.balance_after)}</td></tr>`);
            });
            $('#hist-modal').css('display', 'flex');
        });
    });

    /* ---------- average spend ---------- */
    $('#btn-avg').on('click', function () { $('#avg-error').hide(); $('#avg-modal').css('display', 'flex'); });
    $('#avg-save').on('click', function () {
        const v = Number($('#avg-amount').val());
        if (!v || v < 1) { $('#avg-error').text('Enter an amount in EGP.').show(); return; }
        VENYO_API.put('/restaurant/campaigns/settings', { average_spend: v }, true)
            .done(function () { $('#avg-modal').hide(); VENYO_UI.showToast('Average spend saved.', 'success'); load(); })
            .fail(xhr => $('#avg-error').text(errorText(xhr)).show());
    });

    load();
});
