/**
 * Venyo Restaurant - Campaign builder (Release B, Screens 6 to 9)
 * Step 1 Audience, Step 2 Offer, Step 3 Schedule, Step 4 Review.
 * Every "Next" saves the draft, so the manager can leave and finish later.
 */
$(document).ready(function () {
    REST_AUTH.checkAccess();

    const esc = (v) => VENYO_UI.escapeHtml(v == null ? '' : String(v));
    const num = (n) => (n == null ? '-' : Number(n).toLocaleString('en-US', { maximumFractionDigits: 2 }));
    const DAY_NAMES = { 1: 'Mon', 2: 'Tue', 3: 'Wed', 4: 'Thu', 5: 'Fri', 6: 'Sat', 0: 'Sun' };
    const APPLY_TEXT = { whole_bill: 'the whole bill', food_only: 'food', booker_only: 'your own order', selected_dishes: 'selected dishes' };

    let id = new URLSearchParams(window.location.search).get('id');
    let options = null;      // offer types, audiences, menu, window
    let campaign = null;     // the saved draft
    let step = 1;
    let numbers = null;      // review numbers
    let previewTimer = null;

    $('#sidebar-toggle').on('click', () => $('#sidebar').toggleClass('open'));
    $(document).on('click', '[data-close]', function () { $('#' + $(this).data('close')).hide(); });

    function errorText(xhr, fallback) {
        const r = xhr && xhr.responseJSON;
        if (r && r.errors) { const f = Object.values(r.errors)[0]; return Array.isArray(f) ? f[0] : String(f); }
        return (r && r.message) || fallback || 'Something went wrong.';
    }
    function dateText(d) {
        if (!d) return '';
        const x = new Date(d + 'T12:00:00');
        return isNaN(x) ? '' : x.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
    }
    function timeText(t) {
        if (!t) return '';
        const p = t.split(':'); let h = Number(p[0]); const m = p[1];
        const ap = h >= 12 ? 'PM' : 'AM'; h = h % 12 || 12;
        return h + ':' + m + ' ' + ap;
    }

    /* ------------------------------------------------------------------ */
    /*  Steps                                                              */
    /* ------------------------------------------------------------------ */
    function showStep(n) {
        step = n;
        $('.b-step').hide();
        $(`.b-step[data-step="${n}"]`).show();
        $('#b-steps .cmp-step').each(function () {
            const s = Number($(this).data('s'));
            $(this).toggleClass('current', s === n).toggleClass('done', s < n);
            $(this).find('.dot').html(s < n ? '<i class="fa fa-check"></i>' : s);
        });
        $('.page-title').text('Create Campaign - Step ' + n + ' (' + ['Audience', 'Offer', 'Schedule', 'Review'][n - 1] + ')');
        $('#b-back').toggle(n > 1);
        $('#b-next').toggle(n < 4);
        $('#b-launch, #b-buy').hide();
        if (n === 1) refreshAudience();
        if (n === 2) drawOfferPreview();
        if (n === 3) drawSchedule();
        if (n === 4) loadReview();
        window.scrollTo(0, 0);
    }

    /* ------------------------------------------------------------------ */
    /*  Step 1: audience                                                   */
    /* ------------------------------------------------------------------ */
    function audienceChoice() {
        const type = $('input[name=aud]:checked').val();
        return { audience_type: type || null, audience_id: type === 'saved' ? $('#a-saved').val() : null };
    }

    function refreshAudience() {
        const c = audienceChoice();
        $('.cmp-choice[data-aud]').each(function () { $(this).toggleClass('on', $(this).data('aud') === c.audience_type); });
        $('#a-saved-box').toggle(c.audience_type === 'saved');
        if (c.audience_id) $('#a-view').attr('href', 'customers.html?audience=' + encodeURIComponent(c.audience_id));
        if (!c.audience_type || (c.audience_type === 'saved' && !c.audience_id)) {
            $('#a-people, #a-skip, #a-send').text('-'); $('#a-breakdown').empty();
            $('#b-next').prop('disabled', true);
            return;
        }
        VENYO_API.post('/restaurant/campaigns/preview-audience', c, true).done(function (res) {
            if (!res.success) return;
            const d = res.data;
            $('#a-people').text(num(d.people));
            $('#a-skip').text(num(d.not_reachable));
            $('#a-send').text(num(d.will_receive));
            const names = { new: 'First-timer', returning: 'Returning', regular: 'Regular', vip: 'VIP', inactive: 'Inactive' };
            const max = Math.max(1, d.people);
            $('#a-breakdown').html(Object.keys(names).map(k => {
                const v = (d.breakdown && d.breakdown[k]) || 0;
                return `<div class="cmp-bar"><span>${names[k]}</span><div class="track"><div class="fill" style="width:${Math.min(100, v / max * 100)}%"></div></div><b>${num(v)}</b></div>`;
            }).join(''));
            $('#b-next').prop('disabled', d.will_receive < 1);
            if (d.will_receive < 1) VENYO_UI.showToast('Nobody in this audience can be emailed.', 'warning');
        });
    }

    $(document).on('change', 'input[name=aud], #a-saved', refreshAudience);

    /* ------------------------------------------------------------------ */
    /*  Step 2: offer                                                      */
    /* ------------------------------------------------------------------ */
    function readOffer() {
        const type = $('#o-type').val();
        const benefit = type === 'free_item' ? 'free_item' : ($('input[name=benefit]:checked').val() || '');
        const applies = $('input[name=applies]:checked').val() || '';
        const single = benefit === 'free_item' || benefit === 'bogo';
        let items = $('#o-menu input:checked').map(function () { return this.value; }).get();
        if (benefit === 'percent' && applies !== 'selected_dishes') items = [];
        return {
            type: type, benefit: benefit,
            percent: benefit === 'percent' ? Number($('#o-percent').val()) : null,
            applies_to: benefit === 'percent' ? applies : null,
            item_ids: single ? items.slice(0, 1) : items,
            max_guests: $('#o-max').val() ? Number($('#o-max').val()) : null,
            terms: $('#o-terms input:checked').map(function () { return this.value; }).get()
        };
    }

    function itemName(idv) {
        const it = (options.menu_items || []).find(m => m.id === idv);
        return it ? it.name : 'item';
    }

    function offerTextOf(o) {
        if (!o.type || !o.benefit) return '';
        if (o.benefit === 'percent') {
            if (!o.percent || !o.applies_to) return '';
            if (o.applies_to === 'selected_dishes') {
                return o.item_ids.length ? `${o.percent}% off ${o.item_ids.map(itemName).join(', ')}` : '';
            }
            return `${o.percent}% off ${APPLY_TEXT[o.applies_to]}`;
        }
        if (!o.item_ids.length) return '';
        return o.benefit === 'bogo' ? `Buy one ${itemName(o.item_ids[0])}, get one free` : `A free ${itemName(o.item_ids[0])}`;
    }

    function drawMenu() {
        const term = ($('#o-menu-search').val() || '').toLowerCase();
        const o = readOffer();
        const single = o.benefit === 'free_item' || o.benefit === 'bogo';
        const chosen = $('#o-menu input:checked').map(function () { return this.value; }).get();
        let cat = null, html = '';
        (options.menu_items || []).forEach(m => {
            if (term && m.name.toLowerCase().indexOf(term) === -1) return;
            if (m.category !== cat) { cat = m.category; html += `<div class="cat">${esc(cat || 'Menu')}</div>`; }
            html += `<label><input type="${single ? 'radio' : 'checkbox'}" name="o-item" value="${esc(m.id)}" ${chosen.indexOf(m.id) !== -1 ? 'checked' : ''}>
                     ${m.photo ? `<img src="${esc(m.photo)}" alt="">` : ''}<span>${esc(m.name)}</span></label>`;
        });
        $('#o-menu').html(html || '<div class="crm-small">No dishes found. Add dishes on the Menu page first.</div>');
    }

    function drawOfferFields(redrawMenu) {
        const o = readOffer();
        $('#o-benefit-box').toggle(!!o.type && o.type !== 'free_item');
        $('#o-percent-box').toggle(o.benefit === 'percent');
        const needMenu = o.benefit === 'free_item' || o.benefit === 'bogo' || (o.benefit === 'percent' && o.applies_to === 'selected_dishes');
        $('#o-menu-box').toggle(needMenu);
        $('#o-menu-title').text(o.benefit === 'bogo' ? 'Select dish' : (o.benefit === 'percent' ? 'Select dishes' : 'Select item'));
        $('#o-menu-note').text(o.benefit === 'bogo' ? 'The customer buys one of this dish and gets a second one of the same dish free. One per reservation.'
            : (o.benefit === 'free_item' ? 'One free item per reservation, not one per guest.' : ''));
        if (redrawMenu) drawMenu();
        drawOfferPreview();
    }

    function drawOfferPreview() {
        if (!options) return;
        const o = readOffer();
        const text = offerTextOf(o);
        $('#op-type').text(options.offer_types[o.type] || 'Offer');
        $('#op-text').text(text || 'Choose an offer');
        const photos = o.item_ids.map(i => (options.menu_items.find(m => m.id === i) || {}).photo).filter(Boolean).slice(0, 3);
        $('#op-photos').html(photos.map(p => `<img src="${esc(p)}" alt="">`).join(''));
        const terms = [];
        if (o.max_guests) terms.push('Up to ' + o.max_guests + ' guests');
        if (o.benefit === 'free_item' || o.benefit === 'bogo') terms.push('One per reservation');
        o.terms.forEach(t => terms.push(options.terms[t]));
        $('#op-terms').html(terms.map(t => `<li>${esc(t)}</li>`).join(''));
        if (step === 2) $('#b-next').prop('disabled', !text);
    }

    $('#o-type').on('change', function () { drawOfferFields(true); });
    $(document).on('change', 'input[name=benefit], input[name=applies]', function () { drawOfferFields(true); });
    $(document).on('change input', '#o-percent, #o-max, #o-terms input, #o-menu input', function () { drawOfferPreview(); });
    $('#o-percent').on('input', function () { if (Number(this.value) > 100) this.value = 100; });
    $('#o-menu-search').on('input', drawMenu);

    /* ------------------------------------------------------------------ */
    /*  Step 3: schedule                                                   */
    /* ------------------------------------------------------------------ */
    function readSchedule() {
        return {
            name: $('#s-name').val().trim(),
            start_date: $('#s-start').val(), end_date: $('#s-end').val(),
            days: $('#s-days .cmp-day.on').map(function () { return Number($(this).data('d')); }).get(),
            time_from: $('#s-from').val() || null, time_to: $('#s-to').val() || null,
            send_mode: $('input[name=sendmode]:checked').val(),
            send_at: $('#s-at').val() || null
        };
    }

    function scheduleError(s) {
        const today = options.now.substring(0, 10);
        if (!s.name) return 'Give the campaign a name.';
        if (!s.start_date || !s.end_date) return 'Choose the start and end dates of the offer.';
        if (s.start_date < today) return 'The start date is in the past.';
        if (s.end_date < s.start_date) return 'The end date is before the start date.';
        if (!s.days.length) return 'Choose at least one day of the week.';
        let found = false;
        for (let d = new Date(s.start_date + 'T12:00:00'), i = 0; i < 400; i++) {
            if (d.toISOString().substring(0, 10) > s.end_date) break;
            if (s.days.indexOf(d.getDay()) !== -1) { found = true; break; }
            d.setDate(d.getDate() + 1);
        }
        if (!found) return 'None of the chosen days falls inside the offer period.';
        if ((s.time_from && !s.time_to) || (!s.time_from && s.time_to)) return 'Fill both "From" and "To", or leave both empty.';
        if (s.time_from && s.time_to && s.time_to <= s.time_from) return 'The "To" time must be later than the "From" time.';
        if (s.send_mode === 'later') {
            if (!s.send_at) return 'Choose the date and time to send the email.';
            if (s.send_at < options.now) return 'The send time is in the past.';
            const hour = Number(s.send_at.substring(11, 13));
            if (hour < options.window.from || hour >= options.window.to) return 'Emails go out only between 9 AM and 6 PM.';
            if (s.send_at.substring(0, 10) > s.end_date) return 'The send date is after the end of the offer.';
        }
        return null;
    }

    function drawSchedule() {
        if (!options) return;
        const s = readSchedule();
        $('#s-at-box').toggle(s.send_mode === 'later');
        $('#s-window-note').text(s.send_mode === 'now' && !options.in_window
            ? 'It is outside 9 AM to 6 PM now, so the email will go out at the next 9 AM.'
            : 'Emails go out only between 9 AM and 6 PM, Cairo time. A big audience that cannot be finished by 6 PM continues the next day at 9 AM.');
        if (s.start_date && s.end_date && s.end_date >= s.start_date) {
            const days = Math.round((new Date(s.end_date) - new Date(s.start_date)) / 86400000) + 1;
            $('#ss-period').html(`${days} day${days === 1 ? '' : 's'}<br><small>${esc(dateText(s.start_date))} - ${esc(dateText(s.end_date))}</small>`);
        } else { $('#ss-period').text('-'); }
        $('#ss-days').text(s.days.length === 7 ? 'Every day' : ([1, 2, 3, 4, 5, 6, 0].filter(d => s.days.indexOf(d) !== -1).map(d => DAY_NAMES[d]).join(', ') || '-'));
        $('#ss-time').text(s.time_from && s.time_to ? timeText(s.time_from) + ' - ' + timeText(s.time_to) : 'All day');
        $('#ss-send').text(s.send_mode === 'later'
            ? (s.send_at ? new Date(s.send_at).toLocaleString('en-GB', { weekday: 'long', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }) : '-')
            : (options.in_window ? 'Now' : 'Next 9 AM'));
        const err = scheduleError(s);
        if (step === 3) { $('#b-next').prop('disabled', false); $('#s-error').toggle(false); }
        return err;
    }

    $('#s-days').on('click', '.cmp-day', function () { $(this).toggleClass('on'); drawSchedule(); });
    $(document).on('change input', '#s-name, #s-start, #s-end, #s-from, #s-to, #s-at, input[name=sendmode]', drawSchedule);

    /* ------------------------------------------------------------------ */
    /*  Step 4: review                                                     */
    /* ------------------------------------------------------------------ */
    function mailHtml(e) {
        if (!e) return '<div class="body"><p>The email preview appears after the offer is saved.</p></div>';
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

    function loadReview() {
        $('#r-error, #r-missing').hide();
        $('#r-mail').html(mailHtml(campaign.email));
        $('#r-name').text(campaign.name || '-');
        $('#r-aud').text(campaign.audience_name || '-');
        $('#r-offer').text(campaign.offer_text || '-');
        $('#r-period').text(campaign.period || '-');
        $('#r-days').text((campaign.days_text || '-') + ', ' + (campaign.hours_text || 'All day'));
        VENYO_API.get('/restaurant/campaigns/' + encodeURIComponent(id) + '/numbers', null, true).done(function (res) {
            if (!res.success) return;
            numbers = res.data;
            $('#r-send').text(numbers.send_at);
            $('#r-emails').text(num(numbers.will_receive));
            $('#r-credits').text(num(numbers.credits_needed) + ' credits');
            $('#r-egp').text(num(numbers.cost_egp) + ' EGP');
            $('#r-balance').text(num(numbers.credit_balance) + ' credits');
            const missing = numbers.credits_missing > 0;
            if (missing) {
                $('#r-missing').text('You need ' + num(numbers.credits_needed) + ' credits and have ' + num(numbers.credit_balance) + '. Buy ' + num(numbers.credits_missing) + ' more credits to launch.').show();
            }
            if (numbers.will_receive < 1) $('#r-missing').text('Nobody in this audience can be emailed.').show();
            $('#b-buy').toggle(missing);
            $('#b-launch').toggle(!missing && numbers.will_receive > 0);
        }).fail(xhr => $('#r-error').text(errorText(xhr)).show());
    }

    $('#b-buy').on('click', function () { VENYO_CREDITS.open(loadReview, numbers ? numbers.credits_missing : null); });

    $('#b-launch').on('click', function () {
        $('#r-error').hide();
        if (!$('#r-honor').is(':checked')) { $('#r-error').text('Please tick the box confirming that your restaurant will honor this offer.').show(); return; }
        const $btn = $(this).prop('disabled', true);
        VENYO_API.post('/restaurant/campaigns/' + encodeURIComponent(id) + '/launch', { honor: true }, true)
            .done(function () {
                VENYO_UI.showToast('Campaign launched.', 'success');
                setTimeout(() => window.location.href = 'campaign-view.html?id=' + encodeURIComponent(id), 900);
            })
            .fail(function (xhr) { $('#r-error').text(errorText(xhr)).show(); $btn.prop('disabled', false); });
    });

    /* ------------------------------------------------------------------ */
    /*  Next / Back (each Next saves the draft)                            */
    /* ------------------------------------------------------------------ */
    function save(payload, $error, done) {
        const url = '/restaurant/campaigns' + (id ? '/' + encodeURIComponent(id) : '');
        const call = id ? VENYO_API.put(url, payload, true) : VENYO_API.post(url, payload, true);
        $('#b-next').prop('disabled', true);
        call.done(function (res) {
            campaign = res.data;
            if (!id) {
                id = campaign.id;
                window.history.replaceState(null, '', 'campaign-builder.html?id=' + encodeURIComponent(id));
            }
            done();
        }).fail(function (xhr) {
            const msg = errorText(xhr, 'Could not save.');
            if ($error) $error.text(msg).show(); else VENYO_UI.showToast(msg, 'danger');
        }).always(() => $('#b-next').prop('disabled', false));
    }

    $('#b-next').on('click', function () {
        if (step === 1) {
            const c = audienceChoice();
            if (!c.audience_type) return;
            save({ step: 1, audience_type: c.audience_type, audience_id: c.audience_id }, null, () => showStep(2));
        } else if (step === 2) {
            $('#o-error').hide();
            save({ step: 2, offer: readOffer() }, $('#o-error'), () => showStep(3));
        } else if (step === 3) {
            const s = readSchedule();
            const err = scheduleError(s);
            if (err) { $('#s-error').text(err).show(); return; }
            $('#s-error').hide();
            save(Object.assign({ step: 3 }, s), $('#s-error'), () => showStep(4));
        }
    });
    $('#b-back').on('click', function () { if (step > 1) showStep(step - 1); });

    /* ------------------------------------------------------------------ */
    /*  Start                                                              */
    /* ------------------------------------------------------------------ */
    function fill() {
        // audiences
        $('#a-all-n').text(num(options.all_people));
        $('#a-saved').html('<option value="">Choose an audience</option>' + options.audiences.map(a => `<option value="${esc(a.id)}">${esc(a.name)} (${num(a.people)})</option>`).join(''));
        // offer types and terms
        $('#o-type').append(Object.keys(options.offer_types).map(k => `<option value="${k}">${esc(options.offer_types[k])}</option>`).join(''));
        $('#o-terms').html(Object.keys(options.terms).map(k => `<label><input type="checkbox" value="${k}"> ${esc(options.terms[k])}</label>`).join(''));
        $('#s-start, #s-end').attr('min', options.now.substring(0, 10));
        $('#s-at').attr('min', options.now);

        if (campaign) {
            if (campaign.audience_type) {
                $(`input[name=aud][value="${campaign.audience_type}"]`).prop('checked', true);
                if (campaign.audience_id) $('#a-saved').val(campaign.audience_id);
            }
            const o = campaign.offer;
            if (o) {
                $('#o-type').val(o.type);
                $(`input[name=benefit][value="${o.benefit}"]`).prop('checked', true);
                if (o.percent) $('#o-percent').val(o.percent);
                if (o.applies_to) $(`input[name=applies][value="${o.applies_to}"]`).prop('checked', true);
                if (o.max_guests) $('#o-max').val(o.max_guests);
                (o.terms || []).forEach(t => $(`#o-terms input[value="${t}"]`).prop('checked', true));
                drawOfferFields(true);
                (o.item_ids || []).forEach(i => $(`#o-menu input[value="${i}"]`).prop('checked', true));
            }
            if (campaign.name) $('#s-name').val(campaign.name);
            if (campaign.start_date) $('#s-start').val(campaign.start_date);
            if (campaign.end_date) $('#s-end').val(campaign.end_date);
            if (campaign.days && campaign.days.length) {
                $('#s-days .cmp-day').each(function () { $(this).toggleClass('on', campaign.days.indexOf(Number($(this).data('d'))) !== -1); });
            }
            if (campaign.time_from) $('#s-from').val(campaign.time_from);
            if (campaign.time_to) $('#s-to').val(campaign.time_to);
            if (campaign.send_mode) $(`input[name=sendmode][value="${campaign.send_mode}"]`).prop('checked', true);
            if (campaign.send_at) $('#s-at').val(campaign.send_at);
        }
        drawOfferFields(true);
        $('#b-wrap').show();
        showStep(campaign ? Math.min(4, Math.max(1, campaign.step || 1)) : 1);
    }

    VENYO_API.get('/restaurant/campaigns/options', null, true)
        .done(function (res) {
            options = res.data;
            if (options.paused) {
                $('#b-locked').text('Venyo has paused your campaigns for a review. Please contact Venyo.').show();
                return;
            }
            if (!id) { fill(); return; }
            VENYO_API.get('/restaurant/campaigns/' + encodeURIComponent(id), null, true)
                .done(function (r2) {
                    campaign = r2.data;
                    if (campaign.status !== 'draft') { window.location.href = 'campaign-view.html?id=' + encodeURIComponent(id); return; }
                    fill();
                })
                .fail(xhr => $('#b-locked').text(errorText(xhr, 'Campaign not found.')).show());
        })
        .fail(xhr => $('#b-locked').text(errorText(xhr, 'Could not open the builder.')).show());
});
