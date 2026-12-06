/**
 * Promotions Management
 */

$(document).ready(function () {
    // 1. Check Access
    if (!REST_AUTH.isLoggedIn()) {
        window.location.href = 'login.html';
        return;
    }

    // 2. Load Data
    loadPromotionData();
    loadPromotionHistory();

    // 3. UI Helpers
    initSidebarToggle();
});

function loadPromotionData() {
    VENYO_API.get('/restaurant/promotions', null, true)
        .done(response => {
            const data = response.data;
            renderTemplates(data.templates, data.subscription_remaining_days, data.is_restaurant_active);
            
            const activePromo = data.active_promotion;
            const pendingPromos = data.pending_promotions || []; // Now an array
            
            renderActivePromotion(activePromo, pendingPromos);
        })
        .fail(err => {
            console.error('Error loading promotions:', err);
            VENYO_UI.showToast('Failed to load promotion data', 'error');
        });
}

function renderTemplates(templates, remainingSubDays, isRestaurantActive) {
    const grid = $('#promo-templates-grid');
    grid.empty();

    if (!templates || templates.length === 0) {
        grid.append('<div class="col-12 text-center p-5"><p>No promotion packages available at the moment.</p></div>');
        return;
    }

    // A promotion can only run while the restaurant has an ACTIVE general subscription,
    // and it cannot run past the subscription's expiry date. If there is no active
    // subscription (remainingSubDays <= 0) show a clear message instead of the old,
    // confusing "Maximum allowed is 0 days" error that appeared only after submitting.
    const canPromote = isRestaurantActive && remainingSubDays > 0;
    if (!canPromote) {
        const reason = !isRestaurantActive
            ? 'Your restaurant is not active yet, so promotions are unavailable. Please contact support once your restaurant is approved.'
            : 'You need an active subscription to run a promotion campaign. Please subscribe or renew your plan first — a campaign cannot run past your subscription expiry date.';
        const cta = isRestaurantActive
            ? '<a href="subscription.html" class="btn btn-venyo-primary mt-2" style="border-radius:12px;font-weight:600;padding:10px 22px;"><i class="fa fa-refresh me-2"></i>Manage Subscription</a>'
            : '';
        grid.append(`
            <div class="col-12">
                <div class="status-banner status-warning" style="margin-bottom: 24px; align-items:flex-start;">
                    <div class="status-icon"><i class="fa fa-exclamation-triangle"></i></div>
                    <div class="status-content" style="flex:1;">
                        <h5 style="margin-bottom:6px;">Promotions unavailable right now</h5>
                        <p style="margin:0;font-size:0.9rem;color:#666;">${reason}</p>
                        ${cta}
                    </div>
                </div>
            </div>
        `);
    }

    templates.forEach((template, index) => {
        const delay = (index * 0.1) + 's';
        const cardHtml = `
            <div class="col-md-4 wow fadeInUp" data-wow-delay="${delay}">
                <div class="promo-card-premium">
                    <h4 style="font-weight: 700; margin-bottom: 10px;">${template.name_en}</h4>
                    <p style="font-size: 0.9rem; opacity: 0.7; min-height: 60px;">${template.description_en}</p>
                    <div class="price-tag">
                        ${parseFloat(template.price_per_day).toLocaleString()}<span> EGP / day</span>
                    </div>
                    <button class="btn btn-primary btn-block btn-subscribe-promo" 
                        data-id="${template.id}" 
                        data-name="${template.name_en}"
                        data-price="${template.price_per_day}"
                        style="margin-top: auto; border-radius: 12px; font-weight: 600; padding: 12px; background: linear-gradient(135deg, #764ba2, #667eea); border: none;">
                        Select Package
                    </button>
                </div>
            </div>
        `;
        grid.append(cardHtml);
    });

    // Event handler for subscribe button
    $('.btn-subscribe-promo').off('click').on('click', function() {
        const id = $(this).data('id');
        const name = $(this).data('name');
        const price = $(this).data('price');

        if (!canPromote) {
            Swal.fire({
                icon: 'info',
                title: 'Active subscription required',
                text: isRestaurantActive
                    ? 'You can launch a promotion only while you have an active subscription. Please subscribe or renew your plan first.'
                    : 'Promotions become available once your restaurant is active.',
                confirmButtonText: isRestaurantActive ? 'Go to Subscription' : 'OK',
                showCancelButton: isRestaurantActive,
                cancelButtonText: 'Later',
                customClass: { popup: 'venyo-error-popup', confirmButton: 'swal2-confirm', cancelButton: 'swal2-cancel' },
                buttonsStyling: false
            }).then((r) => {
                if (r.isConfirmed && isRestaurantActive) window.location.href = 'subscription.html';
            });
            return;
        }

        handleSubscriptionFlow(id, name, price, remainingSubDays);
    });
}

function renderActivePromotion(promo, pendingPromos) {
    const activeContainer = $('#active-promo-container');
    const alertPlaceholder = $('#pending-promo-alert-placeholder');
    alertPlaceholder.empty();
    
    // 1. Handle Active Promo
    if (promo) {
        $('#active-promo-name').text(promo.template?.name_en || 'Custom Promotion');
        $('#active-promo-end').text(VENYO_UI.formatDate(promo.end_date));
        
        const daysLeft = Math.ceil((new Date(promo.end_date) - new Date()) / (1000 * 60 * 60 * 24));
        $('#active-promo-days').text(Math.max(0, daysLeft));
        activeContainer.fadeIn();
    } else {
        activeContainer.hide();
    }

    // 2. Show ALL pending promotions
    if (pendingPromos && pendingPromos.length > 0) {
        pendingPromos.forEach(pendingPromo => {
            let alertHtml = '';
            const templateName = pendingPromo.template?.name_en || 'Promotion';
            const startDate = VENYO_UI.formatDate(pendingPromo.start_date);
            const endDate = VENYO_UI.formatDate(pendingPromo.end_date);
            const amount = parseFloat(pendingPromo.total_price).toLocaleString();
            
            if (pendingPromo.status === 'pending_payment') {
                const invoiceId = pendingPromo.invoice?.id;
                alertHtml = `
                    <div class="status-banner status-warning" style="margin-bottom: 12px;">
                        <div class="status-icon">
                            <i class="fa fa-credit-card"></i>
                        </div>
                        <div class="status-content" style="flex: 1;">
                            <h5 style="margin-bottom: 4px;">${templateName}</h5>
                            <p style="margin: 0; font-size: 0.85rem; color: #666;">
                                <i class="fa fa-calendar me-1"></i>${startDate} - ${endDate}
                                <span style="margin-left: 10px;"><i class="fa fa-money me-1"></i><strong>${amount} EGP</strong></span>
                            </p>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            ${invoiceId ? `<button class="btn btn-sm btn-venyo-primary btn-pay-promo" data-invoice-id="${invoiceId}" style="padding: 8px 16px;">
                                <i class="fa fa-credit-card me-1"></i> Pay ${amount} EGP
                            </button>` : ''}
                            <button class="btn btn-sm btn-outline-danger btn-cancel-promo" data-id="${pendingPromo.id}">
                                <i class="fa fa-times"></i>
                            </button>
                        </div>
                    </div>
                `;
            } else if (pendingPromo.status === 'pending') {
                alertHtml = `
                    <div class="status-banner status-info" style="margin-bottom: 12px;">
                        <div class="status-icon">
                            <i class="fa fa-check-circle"></i>
                        </div>
                        <div class="status-content" style="flex: 1;">
                            <h5 style="margin-bottom: 4px;">${templateName}</h5>
                            <p style="margin: 0; font-size: 0.85rem; color: #666;">
                                <i class="fa fa-calendar me-1"></i>Starts ${startDate} - Ends ${endDate}
                                <span style="margin-left: 10px;"><i class="fa fa-money me-1"></i>${amount} EGP</span>
                            </p>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <div class="status-badge badge-info">PAID</div>
                            <button class="btn btn-sm btn-outline-danger btn-cancel-promo" data-id="${pendingPromo.id}">
                                <i class="fa fa-times"></i>
                            </button>
                        </div>
                    </div>
                `;
            }
            alertPlaceholder.append(alertHtml);
        });
        
        // Bind Pay Now buttons
        alertPlaceholder.find('.btn-pay-promo').off('click').on('click', function() {
            const invoiceId = $(this).data('invoice-id');
            payPromotionInvoice(invoiceId);
        });
        
        // Bind cancel buttons
        alertPlaceholder.find('.btn-cancel-promo').off('click').on('click', function() {
            const promoId = $(this).data('id');
            cancelPromotion(promoId);
        });
    }
}

function handleSubscriptionFlow(templateId, name, price, maxDays) {
    const today = new Date().toISOString().split('T')[0];
    
    Swal.fire({
        title: '',
        html: `
            <div class="premium-promo-modal">
                <div class="modal-header-custom">
                    <div class="modal-icon">
                        <i class="fa fa-bullhorn"></i>
                    </div>
                    <h2>Boost Your Visibility</h2>
                    <p class="subtitle">Subscribe to <strong>${name}</strong></p>
                </div>
                
                <div class="modal-body-custom">
                    <div class="form-group-custom">
                        <label><i class="fa fa-calendar me-2"></i>Campaign Duration</label>
                        <div class="input-with-suffix">
                            <input type="number" id="promo-days" class="form-input-custom" value="7" min="1" max="${maxDays}">
                            <span class="suffix">days</span>
                        </div>
                        <small class="helper-text">Maximum ${maxDays} days based on your subscription.</small>
                    </div>
                    
                    <div class="form-group-custom">
                        <label><i class="fa fa-play-circle me-2"></i>Start Date</label>
                        <input type="date" id="promo-start" class="form-input-custom" value="${today}" min="${today}">
                    </div>
                    
                    <div class="pricing-card">
                        <div class="pricing-row">
                            <span>Daily Rate</span>
                            <span class="value">${parseFloat(price).toLocaleString()} EGP</span>
                        </div>
                        <div class="pricing-row total">
                            <span>Total Investment</span>
                            <span class="value" id="promo-total">${(price * 7).toLocaleString()} EGP</span>
                        </div>
                    </div>
                </div>
            </div>
        `,
        showCancelButton: true,
        confirmButtonText: '<i class="fa fa-rocket me-2"></i>Launch Campaign',
        cancelButtonText: 'Cancel',
        width: '480px',
        padding: '0',
        background: '#fff',
        customClass: {
            popup: 'venyo-promo-popup',
            confirmButton: 'swal2-confirm',
            cancelButton: 'swal2-cancel'
        },
        buttonsStyling: false,
        didOpen: () => {
            const popup = Swal.getPopup();
            const daysInput = popup.querySelector('#promo-days');
            const totalSpan = popup.querySelector('#promo-total');
            
            daysInput.addEventListener('input', () => {
                const days = parseInt(daysInput.value) || 0;
                const total = price * days;
                totalSpan.innerText = total.toLocaleString() + ' EGP';
            });
        },
        preConfirm: () => {
            const popup = Swal.getPopup();
            const days = popup.querySelector('#promo-days').value;
            const startDate = popup.querySelector('#promo-start').value;
            
            if (!days || days < 1) {
                Swal.showValidationMessage('Please enter a valid number of days');
                return false;
            }
            if (days > maxDays) {
                Swal.showValidationMessage(`Maximum allowed is ${maxDays} days`);
                return false;
            }
            if (!startDate) {
                Swal.showValidationMessage('Please choose a start date');
                return false;
            }
            
            return { days, startDate };
        }
    }).then((result) => {
        if (result.isConfirmed) {
            Swal.fire({
                title: 'Creating Campaign...',
                html: `
                    <div class="px-4 pb-4 text-center">
                        <div class="spinner-border text-venyo-purple mb-3" style="width: 3rem; height: 3rem;" role="status"></div>
                        <p class="text-muted mb-0">Setting up your promotion. Just a moment...</p>
                    </div>
                `,
                allowOutsideClick: false,
                showConfirmButton: false,
                customClass: {
                    popup: 'venyo-loading-popup',
                    title: 'premium-title'
                }
            });
            
            VENYO_API.post('/restaurant/promotions/subscribe', {
                promotion_template_id: templateId,
                days: result.value.days,
                start_date: result.value.startDate
            }, true)
            .done(res => {
                Swal.close();
                
                // Get the invoice from the response
                const promotion = res.data;
                const invoice = promotion.invoice;
                
                if (!invoice || !invoice.id) {
                    VENYO_UI.showToast('Promotion created but no invoice found. Please check your dashboard.', 'warning');
                    loadPromotionData();
                    loadPromotionHistory();
                    return;
                }
                
                // Immediately initiate Paymob payment
                VENYO_PAYMOB.initiatePayment(
                    invoice.id,
                    // Success callback
                    function(data) {
                        Swal.fire({
                            title: '',
                            html: `
                                <div class="success-modal">
                                    <div class="success-icon">
                                        <i class="fa fa-check-circle" style="color: #10b981;"></i>
                                    </div>
                                    <h2>Payment Successful!</h2>
                                    <p>Your promotion has been activated and will go live on the scheduled date.</p>
                                </div>
                            `,
                            showConfirmButton: true,
                            confirmButtonText: 'View My Promotions',
                            customClass: {
                                popup: 'venyo-success-popup',
                                confirmButton: 'swal2-confirm'
                            },
                            buttonsStyling: false,
                            width: '420px',
                            padding: '0'
                        });
                        loadPromotionData();
                        loadPromotionHistory();
                    },
                    // Failure callback
                    function(reason) {
                        console.log('Promotion payment failed or cancelled:', reason);
                        
                        if (reason === 'Payment cancelled by user') {
                            // Just show a toast, no blocking popup
                            VENYO_UI.showToast('Payment cancelled. Click "Pay Now" when ready.', 'info');
                        } else {
                            Swal.fire({
                                icon: 'error',
                                title: 'Payment Failed',
                                text: reason || 'Please try again or contact support.',
                                confirmButtonText: 'Try Again Later',
                                customClass: {
                                    popup: 'venyo-error-popup',
                                    confirmButton: 'swal2-confirm'
                                },
                                buttonsStyling: false
                            });
                        }
                        loadPromotionData();
                        loadPromotionHistory();
                    }
                );
            })
            .fail(err => {
                let errorMessage = 'Something went wrong. Please try again.';
                let errorHtml = '';

                if (err.status === 422 && err.responseJSON?.errors) {
                    errorMessage = 'Please fix the following issues:';
                    errorHtml = '<ul style="text-align: left; font-size: 0.9rem; margin-top: 10px; color: #dc3545;">';
                    Object.values(err.responseJSON.errors).forEach(messages => {
                        messages.forEach(msg => {
                            errorHtml += `<li><i class="fa fa-exclamation-circle me-2"></i>${msg}</li>`;
                        });
                    });
                    errorHtml += '</ul>';
                } else if (err.responseJSON?.message) {
                    errorMessage = err.responseJSON.message;
                }

                Swal.fire({
                    icon: 'error',
                    title: 'Submission Failed',
                    text: errorHtml ? '' : errorMessage,
                    html: errorHtml || '',
                    confirmButtonColor: '#e74c3c',
                    customClass: {
                        popup: 'venyo-error-popup',
                        confirmButton: 'swal2-confirm'
                    },
                    buttonsStyling: false
                });
            });
        }
    });
}

function loadPromotionHistory(page = 1) {
    const tbody = $('#promo-history-body');
    
    VENYO_API.get('/restaurant/promotions/history', { page: page, limit: 15 }, true)
        .done(response => {
            const promotions = response.data; // response.data is the array from ResponseTrait::paginate
            tbody.empty();
            
            if (!promotions || promotions.length === 0) {
                tbody.append('<tr><td colspan="6" class="text-center opacity-5">No subscription history found.</td></tr>');
                return;
            }
            
            promotions.forEach(promo => {
                let statusBadge = '';
                const s = promo.status;
                if (s === 'active') statusBadge = '<span class="badge bg-success-subtle text-success px-3 py-2 rounded-pill fw-bold">ACTIVE</span>';
                else if (s === 'pending') statusBadge = '<span class="badge bg-info-subtle text-info px-3 py-2 rounded-pill fw-bold">PAID (SCHEDULED)</span>';
                else if (s === 'pending_payment') statusBadge = '<span class="badge bg-warning-subtle text-warning px-3 py-2 rounded-pill fw-bold">UNPAID</span>';
                else if (s === 'expired') statusBadge = '<span class="badge bg-secondary-subtle text-secondary px-3 py-2 rounded-pill fw-bold">EXPIRED</span>';
                else if (s === 'suspended') statusBadge = '<span class="badge bg-dark-subtle text-dark px-3 py-2 rounded-pill fw-bold">SUSPENDED</span>';
                else if (s === 'canceled' || s === 'rejected') statusBadge = '<span class="badge bg-danger-subtle text-danger px-3 py-2 rounded-pill fw-bold">' + s.toUpperCase() + '</span>';
                else statusBadge = `<span class="badge bg-info-subtle text-info px-3 py-2 rounded-pill fw-bold">${s.toUpperCase()}</span>`;

                const row = `
                    <tr class="wow fadeIn">
                        <td>
                            <div class="d-flex align-items-center">
                                <div class="icon-box me-3 bg-light rounded-3 p-2 text-venyo-purple">
                                    <i class="fa fa-bullhorn"></i>
                                </div>
                                <div>
                                    <div class="fw-bold text-dark">${promo.template ? promo.template.name_en : 'Custom Promotion'}</div>
                                    <small class="text-muted">Invoice: ${promo.invoice ? promo.invoice.invoice_number : 'N/A'}</small>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div class="small fw-bold">${VENYO_UI.formatDate(promo.start_date)}</div>
                            <small class="text-muted">to ${VENYO_UI.formatDate(promo.end_date)}</small>
                        </td>
                        <td>
                             <span class="badge bg-light text-dark fw-normal">${promo.days} Days</span>
                        </td>
                        <td class="fw-bold text-venyo-purple">
                            ${parseFloat(promo.total_price).toLocaleString()} <small>EGP</small>
                        </td>
                        <td>${statusBadge}</td>
                    </tr>
                `;
                tbody.append(row);
            });

            // Render Premium Pagination
            VENYO_UI.renderPagination(response, '#promo-pagination', (p) => loadPromotionHistory(p));
        })
        .fail(err => {
            console.error('Error loading history:', err);
        });
}

function initSidebarToggle() {
    $('#sidebar-toggle').on('click', function () {
        $('#sidebar').toggleClass('open');
    });

    // Close sidebar when clicking outside on mobile
    $(document).on('click', function (e) {
        if ($(window).width() <= 992) {
            if (!$(e.target).closest('#sidebar, #sidebar-toggle').length) {
                $('#sidebar').removeClass('open');
            }
        }
    });
}

/**
 * Cancel a pending promotion
 */
function cancelPromotion(promotionId) {
    Swal.fire({
        title: 'Cancel Promotion?',
        text: 'This will cancel your pending promotion request. This action cannot be undone.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: '<i class="fa fa-times me-2"></i>Yes, Cancel It',
        cancelButtonText: 'Keep It',
        customClass: {
            popup: 'venyo-cancel-popup',
            confirmButton: 'swal2-confirm',
            cancelButton: 'swal2-cancel'
        },
        buttonsStyling: false
    }).then((result) => {
        if (result.isConfirmed) {
            Swal.fire({
                title: 'Canceling Request...',
                html: `
                    <div class="px-4 pb-4 text-center">
                        <div class="spinner-border text-danger mb-3" style="width: 3rem; height: 3rem;" role="status"></div>
                        <p class="text-muted mb-0">Reverting your promotion request. Please wait...</p>
                    </div>
                `,
                allowOutsideClick: false,
                showConfirmButton: false,
                customClass: {
                    popup: 'venyo-loading-popup'
                }
            });
            
            VENYO_API.delete(`/restaurant/promotions/${promotionId}`, null, true)
                .done(res => {
                    Swal.fire({
                        icon: 'success',
                        title: 'Promotion Canceled',
                        text: 'Your promotion request has been canceled successfully.',
                        customClass: {
                            popup: 'venyo-success-popup',
                            confirmButton: 'swal2-confirm'
                        },
                        buttonsStyling: false
                    });
                    loadPromotionData();
                    loadPromotionHistory();
                })
                .fail(err => {
                    Swal.fire({
                        icon: 'error',
                        title: 'Cancellation Failed',
                        text: err.responseJSON?.message || 'Something went wrong. Please try again.',
                        customClass: {
                            popup: 'venyo-error-popup',
                            confirmButton: 'swal2-confirm'
                        },
                        buttonsStyling: false
                    });
                });
        }
    });
}

/**
 * Pay for a pending promotion invoice
 */
function payPromotionInvoice(invoiceId) {
    if (!invoiceId) {
        VENYO_UI.showToast('Invoice not found. Please refresh and try again.', 'error');
        return;
    }
    
    VENYO_PAYMOB.initiatePayment(
        invoiceId,
        // Success callback
        function(data) {
            Swal.fire({
                title: '',
                html: `
                    <div class="success-modal">
                        <div class="success-icon">
                            <i class="fa fa-check-circle" style="color: #10b981;"></i>
                        </div>
                        <h2>Payment Successful!</h2>
                        <p>Your promotion has been activated and will go live on the scheduled date.</p>
                    </div>
                `,
                showConfirmButton: true,
                confirmButtonText: 'View My Promotions',
                customClass: {
                    popup: 'venyo-success-popup',
                    confirmButton: 'swal2-confirm'
                },
                buttonsStyling: false,
                width: '420px',
                padding: '0'
            });
            loadPromotionData();
            loadPromotionHistory();
        },
        // Failure callback
        function(reason) {
            console.log('Promotion payment failed or cancelled:', reason);
            
            if (reason === 'Payment cancelled by user') {
                VENYO_UI.showToast('Payment cancelled. You can try again anytime.', 'info');
            } else {
                VENYO_UI.showToast('Payment failed: ' + (reason || 'Please try again.'), 'error');
            }
            loadPromotionData();
            loadPromotionHistory();
        }
    );
}
