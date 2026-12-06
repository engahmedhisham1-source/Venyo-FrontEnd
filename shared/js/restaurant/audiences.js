/**
 * Venyo Restaurant - Audiences (CRM, Release A)
 * Saved audiences are rules; the people are worked out again each time (dynamic).
 */
$(document).ready(function () {
    REST_AUTH.checkAccess();

    const esc = (v) => VENYO_UI.escapeHtml(v == null ? '' : String(v));
    let editingId = null;
    let previewTimer = null;

    $('#sidebar-toggle').on('click', () => $('#sidebar').toggleClass('open'));
    $(document).on('click', '[data-close]', function () { $('#' + $(this).data('close')).hide(); });
    $('.modal-overlay').on('mousedown', function (e) { if (e.target === this) $(this).hide(); });

    function dateText(d) {
        if (!d) return '-';
        const x = new Date(d);
        return isNaN(x) ? '-' : x.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
    }
    function errorText(xhr, fallback) {
        const r = xhr && xhr.responseJSON;
        if (r && r.errors) { const f = Object.values(r.errors)[0]; return Array.isArray(f) ? f[0] : String(f); }
        return (r && r.message) || fallback || 'Something went wrong.';
    }

    /* ---------- list (Screen 4) ---------- */
    function load() {
        VENYO_API.get('/restaurant/crm/audiences', null, true)
            .done(function (res) {
                if (!res.success) return;
                const $b = $('#aud-body').empty();
                if (!res.data.length) {
                    $b.html('<tr><td colspan="5" class="empty-state">No audiences yet. Press "Create Audience".</td></tr>');
                    return;
                }
                res.data.forEach(a => {
                    $b.append(`
                        <tr data-id="${esc(a.id)}">
                            <td><strong>${esc(a.name)}</strong></td>
                            <td>${esc(a.description || '-')}</td>
                            <td>${esc(a.people)}</td>
                            <td>${esc(dateText(a.created_at))}</td>
                            <td>
                                <a class="btn-filter secondary" style="padding:6px 10px;" href="customers.html?audience=${encodeURIComponent(a.id)}" title="View customers"><i class="fa fa-eye"></i></a>
                                <button class="btn-filter secondary a-edit" style="padding:6px 10px;" title="Edit"><i class="fa fa-pencil"></i></button>
                                <button class="btn-filter secondary a-dup" style="padding:6px 10px;" title="Duplicate"><i class="fa fa-clone"></i></button>
                                <button class="btn-filter secondary a-del" style="padding:6px 10px;" title="Delete"><i class="fa fa-trash"></i></button>
                            </td>
                        </tr>`).find('tr:last').data('aud', a);
                });
            })
            .fail(function () { $('#aud-body').html('<tr><td colspan="5" class="empty-state">Failed to load audiences</td></tr>'); });
    }

    /* ---------- builder (Screen 3) ---------- */
    function readConditions() {
        const c = {};
        const labels = $('#au-labels input:checked').map(function () { return this.value; }).get();
        if (labels.length) c.labels = labels;
        const map = {
            last_visit_more_than_days: '#au-lv-more', last_visit_less_than_days: '#au-lv-less',
            visits_min: '#au-v-min', visits_max: '#au-v-max',
            spent_min: '#au-s-min', spent_max: '#au-s-max',
            preorders_min: '#au-pre-min', party_size_min: '#au-party-min', rating_min: '#au-rating-min'
        };
        Object.keys(map).forEach(k => { const v = $(map[k]).val(); if (v !== '' && v != null) c[k] = Number(v); });
        const bm = $('#au-bmonth').val();
        if (bm) c.birthday_month = bm === 'current' ? 'current' : Number(bm);
        return c;
    }

    function fillConditions(c) {
        c = c || {};
        $('#au-labels input').each(function () { this.checked = (c.labels || []).indexOf(this.value) !== -1; });
        const map = {
            last_visit_more_than_days: '#au-lv-more', last_visit_less_than_days: '#au-lv-less',
            visits_min: '#au-v-min', visits_max: '#au-v-max',
            spent_min: '#au-s-min', spent_max: '#au-s-max',
            preorders_min: '#au-pre-min', party_size_min: '#au-party-min', rating_min: '#au-rating-min'
        };
        Object.keys(map).forEach(k => $(map[k]).val(c[k] != null ? c[k] : ''));
        $('#au-bmonth').val(c.birthday_month != null ? String(c.birthday_month) : '');
    }

    function preview() {
        clearTimeout(previewTimer);
        previewTimer = setTimeout(function () {
            VENYO_API.post('/restaurant/crm/audiences/preview', { conditions: readConditions() }, true)
                .done(function (res) {
                    if (!res.success) return;
                    $('#pv-people').text(res.data.people);
                    $('#pv-skip').text(res.data.not_reachable);
                    $('#pv-send').text(res.data.will_receive);
                });
        }, 300);
    }

    $('#aud-modal').on('input change', 'input, select', function () { if (!$(this).is('#au-name, #au-desc')) preview(); });

    function openBuilder(a) {
        editingId = a ? a.id : null;
        $('#aud-title').text(a ? 'Edit Audience' : 'Create Audience');
        $('#au-name').val(a ? a.name : '');
        $('#au-desc').val(a ? (a.description || '') : '');
        fillConditions(a ? a.conditions : {});
        $('#au-error').hide();
        $('#pv-people, #pv-skip, #pv-send').text('-');
        $('#aud-modal').css('display', 'flex');
        preview();
    }

    $('#btn-new-audience').on('click', () => openBuilder(null));

    $('#aud-body').on('click', '.a-edit', function () { openBuilder($(this).closest('tr').data('aud')); });

    $('#aud-body').on('click', '.a-dup', function () {
        const id = $(this).closest('tr').data('id');
        VENYO_API.post('/restaurant/crm/audiences/' + encodeURIComponent(id) + '/duplicate', {}, true)
            .done(function () { VENYO_UI.showToast('Audience duplicated.', 'success'); load(); })
            .fail(function (xhr) { VENYO_UI.showToast(errorText(xhr), 'danger'); });
    });

    $('#aud-body').on('click', '.a-del', function () {
        const id = $(this).closest('tr').data('id');
        const name = $(this).closest('tr').data('aud').name;
        Swal.fire({
            title: 'Delete "' + name + '"?',
            text: 'The customers stay in your list. Only the saved audience is removed.',
            icon: 'warning', showCancelButton: true, confirmButtonText: 'Delete', confirmButtonColor: '#b3261e'
        }).then(function (r) {
            if (!r.isConfirmed) return;
            VENYO_API.delete('/restaurant/crm/audiences/' + encodeURIComponent(id), null, true)
                .done(function () { VENYO_UI.showToast('Audience deleted.', 'success'); load(); })
                .fail(function (xhr) { VENYO_UI.showToast(errorText(xhr), 'danger'); });
        });
    });

    $('#au-save').on('click', function () {
        const name = $('#au-name').val().trim();
        const $err = $('#au-error').hide();
        if (!name) { return $err.text('Please give the audience a name.').show(); }
        const payload = { name: name, description: $('#au-desc').val().trim(), conditions: readConditions() };
        const $btn = $(this);
        VENYO_UI.setLoading($btn, true);
        const req = editingId
            ? VENYO_API.put('/restaurant/crm/audiences/' + encodeURIComponent(editingId), payload, true)
            : VENYO_API.post('/restaurant/crm/audiences', payload, true);
        req.done(function () { $('#aud-modal').hide(); VENYO_UI.showToast('Audience saved.', 'success'); load(); })
            .fail(function (xhr) { $err.text(errorText(xhr)).show(); })
            .always(function () { VENYO_UI.setLoading($btn, false); });
    });

    load();
});
