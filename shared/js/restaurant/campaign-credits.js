/**
 * Venyo Restaurant - Campaign credits (Release B)
 * The "Buy credits" window, shared by the Campaigns page and the campaign builder.
 * A package is paid through Paymob, the same way as a subscription.
 */
const VENYO_CREDITS = {
    data: null,

    esc: function (v) { return VENYO_UI.escapeHtml(v == null ? '' : String(v)); },
    money: function (n) { return Number(n || 0).toLocaleString('en-US', { maximumFractionDigits: 2 }); },

    load: function (done) {
        const self = this;
        return VENYO_API.get('/restaurant/credits', null, true).done(function (res) {
            if (res.success) { self.data = res.data; if (done) done(res.data); }
        });
    },

    /** Open the window. onPaid runs after a successful payment. */
    open: function (onPaid, needed) {
        const self = this;
        $('#buy-error').hide();
        $('#buy-packages').html('<div class="crm-small">Loading packages...</div>');
        $('#buy-modal').css('display', 'flex');
        self.load(function (d) {
            if (!d.packages.length) {
                $('#buy-packages').html('<div class="crm-small">No credit packages are available right now. Please contact Venyo.</div>');
                return;
            }
            let picked = false;
            $('#buy-packages').html(d.packages.map(function (p) {
                // Pre-select the smallest package that covers what is missing.
                const pick = !picked && (!needed || p.credits >= needed);
                if (pick) picked = true;
                return `<label class="cmp-choice ${pick ? 'on' : ''}">
                            <input type="radio" name="pkg" value="${self.esc(p.id)}" ${pick ? 'checked' : ''}>
                            <div><b>${self.esc(p.name)}</b><span>${self.money(p.credits)} credits for ${self.money(p.price)} EGP</span></div>
                        </label>`;
            }).join('') + (needed ? `<div class="cmp-note">You need ${self.money(needed)} more credits for this campaign.</div>` : ''));
        });

        $('#buy-pay').off('click').on('click', function () {
            const id = $('input[name=pkg]:checked').val();
            if (!id) { $('#buy-error').text('Please choose a package.').show(); return; }
            const $btn = $(this).prop('disabled', true);
            VENYO_API.post('/restaurant/credits/topup', { package_id: Number(id) }, true)
                .done(function (res) {
                    $('#buy-modal').hide();
                    VENYO_PAYMOB.initiatePayment(res.data.invoice_id, function () {
                        VENYO_UI.showToast(self.money(res.data.credits) + ' credits were added to your balance.', 'success');
                        if (onPaid) onPaid();
                    }, function () { /* the payment window shows its own message */ });
                })
                .fail(function (xhr) {
                    $('#buy-error').text((xhr.responseJSON && xhr.responseJSON.message) || 'Could not start the payment.').show();
                })
                .always(function () { $btn.prop('disabled', false); });
        });
    }
};

$(document).on('change', 'input[name=pkg]', function () {
    $('#buy-packages .cmp-choice').removeClass('on');
    $(this).closest('.cmp-choice').addClass('on');
});
