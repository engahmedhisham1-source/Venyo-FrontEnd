/**
 * Venyo Restaurant - One campaign: numbers (Screen 10) and details (Screen 11), Release B
 */
$(document).ready(function () {
    REST_AUTH.checkAccess();

    const esc = (v) => VENYO_UI.escapeHtml(v == null ? '' : String(v));
    const num = (n) => (n == null ? '-' : Number(n).toLocaleString('en-US', { maximumFractionDigits: 2 }));
    const pct = (n) => (n == null ? '-' : num(n) + '%');
    const id = new URLSearchParams(window.location.search).get('id');

    $('#sidebar-toggle').on('click', () => $('#sidebar').toggleClass('open'));

    function errorText(xhr, fallback) {
        const r = xhr && xhr.responseJSON;
        return (r && r.message) || fallback || 'Something went wrong.';
    }
    function whenText(iso) {
        if (!iso) return '-';
        const d = new Date(iso);
        return isNaN(d) ? '-' : d.toLocaleString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' });
    }
    function mailHtml(e) {
        if (!e) return '<div class="body"><p>-</p></div>';
        return `<div class="head"><b>From:</b> ${esc(e.sender)}<br><b>Subject:</b> ${esc(e.subject)}</div>
                <div class="body">
                    <h2>${esc(e.heading)}</h2>
                    <p>${esc(e.intro)}</p>
                    ${(e.photos || []).map(p => `<img src="${esc(p)}" alt="">`).join('')}
                    <ul>${(e.terms || []).map(t => `<li>${esc(t)}</li>`).join('')}</ul>
                    <span class="btn">${esc(e.button)}</span>
                    <div class="foot">${esc(e.footer)}<br><u>Unsubscribe</u></div>
                </div>`;
    }

    function load() {
        VENYO_API.get('/restaurant/campaigns/' + encodeURIComponent(id) + '/analytics', null, true)
            .done(function (res) {
                if (!res.success) return;
                const c = res.data.campaign, s = res.data.stats, cmp = res.data.comparison;
                if (c.status === 'draft') { window.location.href = 'campaign-builder.html?id=' + encodeURIComponent(id); return; }
                const started = c.status === 'active' || c.status === 'completed';

                $('.page-title').text(c.name || 'Campaign');
                $('#v-name').text(c.name || '-');
                $('#v-sub').text((c.offer_text || '') + ' - ' + (c.period || ''));
                $('#v-status').attr('class', 'cmp-status ' + c.status).text(c.status.charAt(0).toUpperCase() + c.status.slice(1));
                if (c.hold_reason) $('#v-hold').text(c.hold_reason).show();

                // A scheduled campaign can still be edited or cancelled. After sending nothing can change.
                $('#v-actions').html(c.status === 'scheduled'
                    ? `<button class="btn-filter secondary" id="v-edit"><i class="fa fa-pencil"></i> Edit</button>
                       <button class="btn-filter secondary" id="v-cancel"><i class="fa fa-times"></i> Cancel campaign</button>` : '');

                $('#v-sent').text(started ? num(s.sent) : '-');
                $('#v-clicked').text(started ? num(s.clicked) : '-');
                $('#v-click-rate').text(started && s.click_rate != null ? '(' + pct(s.click_rate) + ')' : '');
                $('#v-booked').text(started ? num(s.booked) : '-');
                $('#v-book-rate').text(started && s.booking_rate != null ? '(' + pct(s.booking_rate) + ' of sent)' : '');
                $('#v-roi').text(!started ? '-' : (s.average_spend ? pct(s.roi_percent) : 'Set average spend'));

                $('#v-guests').text(num(s.guests_booked));
                $('#v-party').text(s.avg_party == null ? '-' : num(s.avg_party));
                $('#v-pre').text(num(s.preorder_count));
                $('#v-pre-total').text(num(s.preorder_total));
                $('#v-avg').text(s.average_spend ? num(s.average_spend) : 'Not set (Campaigns page)');
                $('#v-revenue').text(s.average_spend ? num(s.revenue) : '-');
                $('#v-cost').text(num(s.credits_charged) + ' credits = ' + num(s.cost_egp) + ' EGP');
                $('#v-bounced').text(num(s.not_delivered));
                $('#v-failed').text(num(s.failed));
                $('#v-waiting').text(num(s.waiting));
                $('#v-unsub').text(num(s.unsubscribed));
                $('#v-other').text(cmp.other_campaigns ? pct(cmp.other_booking_rate) : 'No other campaigns yet');
                $('#v-base').text(pct(cmp.baseline_rate));

                // bookings per day
                const days = Object.keys(res.data.by_day || {});
                if (days.length) {
                    const max = Math.max.apply(null, days.map(d => res.data.by_day[d]));
                    $('#v-chart').html(days.map(d => {
                        const v = res.data.by_day[d];
                        const label = new Date(d + 'T12:00:00').toLocaleDateString('en-GB', { day: 'numeric', month: 'short' });
                        return `<div class="col"><span class="c">${v}</span><div class="b" style="height:${Math.max(4, Math.round(v / max * 90))}px"></div><span class="d">${esc(label)}</span></div>`;
                    }).join(''));
                }
                const names = { new: 'First-timer', returning: 'Returning', regular: 'Regular', vip: 'VIP' };
                const lab = res.data.by_label || {};
                const total = Object.keys(lab).reduce((a, k) => a + lab[k], 0);
                if (total) {
                    $('#v-labels').html(Object.keys(names).map(k => {
                        const v = lab[k] || 0;
                        return `<div class="cmp-bar"><span>${names[k]}</span><div class="track"><div class="fill" style="width:${v / total * 100}%"></div></div><b>${v}</b></div>`;
                    }).join(''));
                }

                // details (Screen 11)
                $('#d-offer').text(c.offer_text || '-');
                $('#d-type').text(c.offer_type || '-');
                $('#d-aud').text(c.audience_name || '-');
                $('#d-people').text(started ? num(c.people) : 'Worked out on the send day');
                $('#d-period').text(c.period || '-');
                $('#d-days').text(c.days_text || '-');
                $('#d-hours').text(c.hours_text || '-');
                $('#d-sent-at').text(started ? whenText(c.sending_started_at) : (c.send_at ? 'Planned: ' + whenText(c.send_at) : '-'));
                $('#d-mail').html(mailHtml(c.email));

                // the customers who booked
                const $b = $('#v-bookers').empty();
                if (!res.data.bookers.length) $b.html('<tr><td colspan="8" class="empty-state">Nobody has booked with this offer yet.</td></tr>');
                res.data.bookers.forEach(b => {
                    $b.append(`<tr>
                        <td><strong>${esc(b.name)}</strong></td>
                        <td>${esc(b.phone || '-')}</td>
                        <td>${esc(b.date || '-')}</td>
                        <td>${esc(b.time || '-')}</td>
                        <td>${num(b.guests)}</td>
                        <td><span class="status-badge ${esc(b.status)}">${esc(String(b.status).replace('_', ' '))}</span></td>
                        <td>${b.preorder ? 'Yes' : 'No'}</td>
                        <td>${b.counted ? 'Yes' : 'No'}</td>
                    </tr>`);
                });
            })
            .fail(function (xhr) {
                $('#v-hold').text(errorText(xhr, 'Campaign not found.')).show();
                $('#v-bookers').html('<tr><td colspan="8" class="empty-state">-</td></tr>');
            });
    }

    $(document).on('click', '#v-edit', function () {
        VENYO_API.post('/restaurant/campaigns/' + encodeURIComponent(id) + '/edit', {}, true)
            .done(() => window.location.href = 'campaign-builder.html?id=' + encodeURIComponent(id))
            .fail(xhr => VENYO_UI.showToast(errorText(xhr), 'danger'));
    });
    $(document).on('click', '#v-cancel', function () {
        Swal.fire({ title: 'Cancel this campaign?', text: 'No email was sent and no credits were taken.', icon: 'warning', showCancelButton: true, confirmButtonText: 'Cancel campaign', cancelButtonText: 'Keep it', confirmButtonColor: '#b3261e' })
            .then(r => {
                if (!r.isConfirmed) return;
                VENYO_API.delete('/restaurant/campaigns/' + encodeURIComponent(id), null, true)
                    .done(() => window.location.href = 'campaigns.html')
                    .fail(xhr => VENYO_UI.showToast(errorText(xhr), 'danger'));
            });
    });

    if (!id) { window.location.href = 'campaigns.html'; return; }
    load();
});
