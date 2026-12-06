/**
 * Venyo Admin - Leads and the deal closing rate (Release B)
 */
$(document).ready(function () {
    if (!ADMIN_AUTH.requireAuth()) return;
    ADMIN_UI.setActiveNav('leads.html');
    const admin = ADMIN_AUTH.getUser();
    if (admin) { $('#admin-name').text(admin.name || 'Admin'); $('#admin-avatar').text((admin.name || 'A').charAt(0).toUpperCase()); }
    $('#btn-logout').on('click', () => ADMIN_AUTH.logout());

    const esc = (v) => $('<div>').text(v == null ? '' : String(v)).html();
    const STAGE = { new: 'New', contacted: 'Contacted', demo_done: 'Demo done', negotiating: 'Negotiating', signed: 'Signed', lost: 'Lost' };
    const FIELDS = ['restaurant_name', 'contact_name', 'phone', 'area', 'rep_name', 'stage', 'pitched_at', 'signed_at', 'notes'];
    let leads = [];
    let editing = null;

    function errorText(xhr) {
        const r = xhr && xhr.responseJSON;
        if (r && r.errors) { const f = Object.values(r.errors)[0]; return Array.isArray(f) ? f[0] : String(f); }
        return (r && r.message) || 'Something went wrong.';
    }
    const fail = (xhr) => ADMIN_UI.showToast(errorText(xhr), 'danger');
    const day = (d) => (d ? String(d).substring(0, 10) : '');

    function draw(d) {
        leads = d.leads;
        const s = d.summary;
        $('#l-total').text(s.total); $('#l-signed').text(s.signed); $('#l-open').text(s.open); $('#l-lost').text(s.lost);
        $('#l-rate').text(s.closing_rate == null ? '-' : s.closing_rate + '%');
        const filter = $('#l-filter').val();
        const $b = $('#lead-body').empty();
        const list = leads.filter(l => !filter || l.stage === filter);
        if (!list.length) $b.html('<tr><td colspan="10">No leads here yet.</td></tr>');
        list.forEach(l => $b.append(`<tr data-id="${l.id}">
            <td><b>${esc(l.restaurant_name)}</b></td><td>${esc(l.contact_name || '-')}</td><td>${esc(l.phone || '-')}</td><td>${esc(l.area || '-')}</td>
            <td>${esc(l.rep_name || '-')}</td><td>${esc(STAGE[l.stage] || l.stage)}</td><td>${esc(day(l.pitched_at) || '-')}</td><td>${esc(day(l.signed_at) || '-')}</td>
            <td style="max-width:260px;">${esc(l.notes || '')}</td>
            <td style="white-space:nowrap;"><button class="btn btn-secondary btn-sm l-edit"><i class="fa fa-pen"></i></button> <button class="btn btn-danger btn-sm l-del"><i class="fa fa-trash"></i></button></td></tr>`));
    }

    function load() { ADMIN_API.get('/leads').done(res => draw(res.data)).fail(fail); }

    function clearForm() {
        editing = null;
        FIELDS.forEach(f => $('#f-' + f).val(''));
        $('#f-stage').val('new');
        $('#f-title').text('Add a lead');
        $('#f-clear').hide();
    }

    const stageOptions = Object.keys(STAGE).map(k => `<option value="${k}">${STAGE[k]}</option>`).join('');
    $('#f-stage').html(stageOptions);
    $('#l-filter').append(stageOptions).on('change', function () { ADMIN_API.get('/leads').done(res => draw(res.data)); });

    $('#f-save').on('click', function () {
        const data = {};
        FIELDS.forEach(f => { const v = $('#f-' + f).val(); data[f] = v === '' ? null : v; });
        const call = editing ? ADMIN_API.put('/leads/' + editing, data) : ADMIN_API.post('/leads', data);
        call.done(function (res) { draw(res.data); clearForm(); ADMIN_UI.showToast('Lead saved.', 'success'); }).fail(fail);
    });
    $('#f-clear').on('click', clearForm);

    $(document).on('click', '.l-edit', function () {
        const id = $(this).closest('tr').data('id');
        const l = leads.find(x => x.id === id);
        if (!l) return;
        editing = id;
        FIELDS.forEach(f => $('#f-' + f).val(f.endsWith('_at') ? day(l[f]) : (l[f] || '')));
        $('#f-title').text('Edit lead: ' + l.restaurant_name);
        $('#f-clear').show();
        window.scrollTo(0, 0);
    });
    $(document).on('click', '.l-del', function () {
        const id = $(this).closest('tr').data('id');
        ADMIN_UI.confirm('Delete lead', 'This lead will be removed from the list.', 'Delete').then(function (r) {
            if (r.isConfirmed) ADMIN_API.delete('/leads/' + id).done(res => draw(res.data)).fail(fail);
        });
    });

    $('#btn-refresh').on('click', load);
    clearForm();
    load();
});
