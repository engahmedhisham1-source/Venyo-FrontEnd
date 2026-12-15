$(document).ready(function () {
    REST_AUTH.checkAccess();

    // Global state
    let hasPendingOrUnpaid = false;
    let unpaidInvoice = null;
    let currentActivePlan = null; // Store current plan for renewal matching
    const money = (v) => Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    // Initialize - check pending state first, then load data
    initSidebarToggle();
    
    // Chain: check invoices → then load current sub → then load plans
    VENYO_API.get('/restaurant/subscriptions/invoices', null, true)
        .done(function(response) {
            if (response.success && response.data) {
                // Backend uses both 'pending' and 'unpaid' for invoices awaiting payment
                unpaidInvoice = response.data.find(inv => inv.status === 'pending' || inv.status === 'unpaid');
                hasPendingOrUnpaid = !!unpaidInvoice;
            }
        })
        .always(function() {
            // 1. Load sub info first to set 'currentActivePlan'
            loadCurrentSubscription();
            
            // 2. Load other independent data
            loadInvoices();
            loadSubscriptionHistory();
        });

    /**
     * Load current subscription status
     */
    function loadCurrentSubscription() {
        VENYO_API.get('/restaurant/profile', null, true)
            .done(function (response) {
                if (response.success) {
                    const sub = response.data.subscription;
                    const pendingSub = response.data.pending_subscription;
                    
                    // Store status data globally for other functions to use (like plan card buttons)
                    window.subscription_status_data = response.data.subscription_status;
                    
                    renderCurrentPlan(sub, response.data);
                    
                    // Priority: if we have a pending subscription, show the pay/cancel actions
                    // regardless of whether the current 'sub' is active or pending itself
                    if (pendingSub || hasPendingOrUnpaid || (sub && sub.status === 'pending')) {
                        addPendingActions(unpaidInvoice);
                    }

                    // Render global subscription alert bar if needed
                    if (window.VENYO_UI && response.data.subscription_status) {
                        VENYO_UI.renderSubscriptionAlert(response.data.subscription_status);
                    }
                }
            })
            .always(function() {
                // Load plans last so we have 'currentActivePlan' and 'hasPendingOrUnpaid' ready
                loadAvailablePlans();
            });
    }

    function addPendingActions(pendingInvoice) {
        if ($('#pending-actions').length) return;
        
        // Disable all plan selection buttons immediately
        setTimeout(() => {
            $('.btn-select-plan').prop('disabled', true).addClass('disabled').text('Pending Payment');
        }, 100);
        
        // Build invoice info string if available
        const invoiceInfo = pendingInvoice 
            ? `<strong>${pendingInvoice.invoice_number}</strong> (${money(pendingInvoice.amount)} EGP)` 
            : '';
        
        $('#current-plan').append(`
            <div id="pending-actions" class="pending-actions-container">
                <div class="pending-alert">
                    <i class="fa fa-exclamation-triangle"></i>
                    <span>You have a pending invoice awaiting payment${invoiceInfo ? ': ' + invoiceInfo : '.'}</span>
                </div>
                <div class="pending-buttons">
                    <button class="btn-pay-invoice" id="btn-pay-invoice">
                        <i class="fa fa-credit-card"></i> Pay Invoice${pendingInvoice ? ' ' + pendingInvoice.invoice_number : ''}
                    </button>
                    <button class="btn-cancel-pending" id="btn-cancel-pending">
                        <i class="fa fa-times"></i> Cancel & Choose New Plan
                    </button>
                </div>
            </div>
        `);

        // Pay Invoice - go to checkout with existing invoice
        $('#btn-pay-invoice').on('click', function() {
            if (pendingInvoice) {
                sessionStorage.setItem('pending_invoice', JSON.stringify(pendingInvoice));
                sessionStorage.removeItem('selected_plan');
                window.location.href = 'checkout.html';
            } else {
                // Fetch the latest unpaid invoice
                VENYO_API.get('/restaurant/subscriptions/invoices', null, true)
                    .done(function(response) {
                        // Check for both pending and unpaid status
                        const unpaidInvoice = response.data.find(inv => inv.status === 'pending' || inv.status === 'unpaid');
                        if (unpaidInvoice) {
                            sessionStorage.setItem('pending_invoice', JSON.stringify(unpaidInvoice));
                            sessionStorage.removeItem('selected_plan');
                            window.location.href = 'checkout.html';
                        } else {
                            VENYO_UI.showToast('No unpaid invoice found', 'warning');
                        }
                    });
            }
        });

        // Cancel Pending
        $('#btn-cancel-pending').on('click', function() {
            // Check if this is a promotion invoice (starts with PROM-)
            const isPromotion = pendingInvoice && (pendingInvoice.invoice_number?.startsWith('PROM-') || pendingInvoice.restaurant_promotion_id);

            if (isPromotion) {
                Swal.fire({
                    title: 'Cancel Promotion?',
                    text: 'This pending invoice is for a promotion. You will be redirected to the promotions page to cancel it.',
                    icon: 'info',
                    showCancelButton: true,
                    confirmButtonText: 'Go to Promotions',
                    customClass: { popup: 'venyo-premium-modal' }
                }).then((result) => {
                    if (result.isConfirmed) {
                        window.location.href = 'promotions.html';
                    }
                });
                return;
            }

            Swal.fire({
                title: 'Cancel Pending Subscription?',
                text: 'This will void the pending invoice and allow you to choose a new plan.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#ff4757',
                confirmButtonText: 'Yes, Cancel',
                customClass: { popup: 'venyo-premium-modal' }
            }).then((result) => {
                if (result.isConfirmed) {
                    VENYO_API.post('/restaurant/subscriptions/cancel', {}, true)
                        .done(() => {
                            VENYO_UI.showToast('Pending subscription canceled. Choose a new plan!', 'success');
                            // Clear all payment storage
                            sessionStorage.removeItem('pending_invoice');
                            sessionStorage.removeItem('selected_plan');
                            localStorage.removeItem('pending_invoice');
                            location.reload();
                        })
                        .fail(xhr => VENYO_UI.showToast(xhr.responseJSON?.message || 'Failed to cancel', 'danger'));
                }
            });
        });
    }

    /**
     * Render current plan card with timeline and renewal alerts
     */
    function renderCurrentPlan(subscription, restaurant) {
        const $container = $('#current-plan');
        const statusData = restaurant.subscription_status;
        const state = statusData ? statusData.state : 'expired';

        if (state === 'expired' || !subscription || !subscription.plan) {
            $container.html(`
                <div class="empty-plan-fancy">
                    <div class="empty-icon"><i class="fa fa-diamond"></i></div>
                    <h4>No Active Subscription</h4>
                    <p>Upgrade to a premium plan to unlock all features and reach more customers.</p>
                </div>
            `);
            $('#subscription-timeline').hide();
            
            if (statusData && statusData.warning) {
                $('#renewal-alert-banner').fadeIn();
                $('#renewal-alert-message').text(statusData.message);
            }
            return;
        }

        if (state === 'gap') {
            $container.html(`
                <div class="empty-plan-fancy gap-suspended">
                    <div class="empty-icon"><i class="fa fa-pause-circle"></i></div>
                    <h4>Coverage Gap</h4>
                    <p>Your previous period ended. Your next subscription starts on <strong>${statusData.next_start}</strong>.</p>
                    <p class="small">Renew now to fill this gap and go back online immediately.</p>
                </div>
            `);
            $('#subscription-timeline').hide();
            $('#renewal-alert-banner').fadeIn();
            $('#renewal-alert-message').text(statusData.message);
            return;
        }

        const plan = subscription.plan;
        currentActivePlan = plan; // Store for renewal matching
        
        // Calculate dates and days remaining
        const now = new Date();
        let expiresAt = 'Ongoing';
        let daysRemaining = null;
        let progressPercent = 0;
        
        if (subscription.expires_at) {
            const expiryDate = new Date(subscription.expires_at);
            if (!isNaN(expiryDate.getTime()) && expiryDate.getFullYear() > 1970) {
                expiresAt = expiryDate.toLocaleDateString('en-GB', {
                    day: 'numeric', month: 'short', year: 'numeric'
                });
                daysRemaining = Math.ceil((expiryDate - now) / (1000 * 60 * 60 * 24));
                
                // Calculate progress percentage
                if (subscription.starts_at) {
                    const startDate = new Date(subscription.starts_at);
                    const totalDays = Math.ceil((expiryDate - startDate) / (1000 * 60 * 60 * 24));
                    const daysUsed = Math.ceil((now - startDate) / (1000 * 60 * 60 * 24));
                    progressPercent = Math.min(100, Math.max(0, (daysUsed / totalDays) * 100));
                }
            }
        }

        const startsAt = subscription.starts_at ? new Date(subscription.starts_at).toLocaleDateString('en-GB', {
            day: 'numeric', month: 'short', year: 'numeric'
        }) : 'Awaiting Payment';

        // Render current plan card
        $container.html(`
            <div class="current-plan-header">
                <div class="plan-info">
                    <div class="meta-label" style="color: rgba(255,255,255,0.7); margin-bottom: 5px;">Current Plan</div>
                    <h2>${plan.name_en || plan.name}</h2>
                </div>
                <div class="plan-status-badge ${subscription.status}">${subscription.status}</div>
            </div>
            
            <div class="plan-meta">
                <div class="meta-item">
                    <span class="meta-label">Total Investment</span>
                    <span class="meta-value">${money((subscription.amount_paid !== undefined && subscription.amount_paid !== null) ? subscription.amount_paid : ((subscription.invoices && subscription.invoices.length) ? subscription.invoices[subscription.invoices.length - 1].amount : plan.price))} EGP / ${plan.duration_days || '-'} Days</span>
                </div>
                <div class="meta-item">
                    <span class="meta-label">Activated On</span>
                    <span class="meta-value">${startsAt}</span>
                </div>
                <div class="meta-item">
                    <span class="meta-label">Valid Until</span>
                    <span class="meta-value">${expiresAt}</span>
                </div>
            </div>
        `).data('plan-id', plan.id);

        // Update Timeline
        $('#subscription-timeline').show();
        $('#timeline-fill').css('width', progressPercent + '%');
        
        // Show the current block's dates in the timeline
        const blockStarts = subscription.starts_at ? new Date(subscription.starts_at).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' }) : '-';
        const blockExpires = subscription.expires_at ? new Date(subscription.expires_at).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' }) : '-';
        
        $('#timeline-start-date').text(blockStarts);
        $('#timeline-end-date').text(blockExpires);
        
        let badgeText = daysRemaining !== null ? `${daysRemaining} days left` : 'Ongoing';
        if (statusData && statusData.has_renewal && daysRemaining !== null) {
            badgeText += ' (Renewal Queued)';
        }
        $('#days-remaining-badge').text(badgeText);

        // RENEWAL ALERT BANNER: Only show if backend says there's a warning (True Expiry)
        if (statusData && statusData.warning) {
            $('#renewal-alert-banner').fadeIn();
            $('#renewal-alert-message').text(statusData.message || `Your coverage ends in ${statusData.days_left} days.`);
        } else {
            $('#renewal-alert-banner').hide();
        }
    }

    /**
     * Render subscription timeline
     */
    function renderTimeline(startsAt, expiresAt, progressPercent, daysRemaining) {
        const $timeline = $('#subscription-timeline');
        const startDate = new Date(startsAt).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' });
        const endDate = new Date(expiresAt).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' });
        
        $('#timeline-start-date').text(startDate);
        $('#timeline-end-date').text(endDate);
        $('#timeline-fill').css('width', progressPercent + '%');
        
        // Color code the days remaining badge
        const $badge = $('#days-remaining-badge');
        $badge.text(daysRemaining + ' days left');
        $badge.removeClass('urgent warning safe');
        
        if (daysRemaining <= 3) {
            $badge.addClass('urgent');
        } else if (daysRemaining <= 7) {
            $badge.addClass('warning');
        } else {
            $badge.addClass('safe');
        }
        
        $timeline.show();
    }

    /**
     * Show renewal alert banner
     */
    function showRenewalAlert(daysRemaining, plan) {
        const $banner = $('#renewal-alert-banner');
        $('#renewal-alert-message').text(`Your subscription expires in ${daysRemaining} day${daysRemaining === 1 ? '' : 's'}. Renew now to avoid service interruption.`);
        $banner.show();
        
        // Bind renew button
        $('#btn-renew-banner').off('click').on('click', function() {
            // Trigger click on the matching plan's select button
            $(`.btn-select-plan`).each(function() {
                const btnPlan = $(this).data('plan');
                if (btnPlan && btnPlan.id === plan.id) {
                    $(this).trigger('click');
                    return false;
                }
            });
        });
    }

    /**
     * Show expired alert
     */
    function showExpiredAlert() {
        const $banner = $('#renewal-alert-banner');
        $banner.addClass('expired');
        $('#renewal-alert-message').html('<strong>Your subscription has expired!</strong> Your restaurant is now offline. Renew to go back online.');
        $banner.show();
    }

    /**
     * Load available plans
     */
    function loadAvailablePlans() {
        VENYO_API.get('/restaurant/plans', null, true)
            .done(function (response) {
                if (response.success) {
                    renderPlansGrid(response.data);
                }
            });
    }

    /**
     * Render available plans grid
     */
    function renderPlansGrid(plans) {
        const $grid = $('#plans-grid');
        $grid.empty();

        if (!plans || !plans.length) {
            $grid.html('<div class="empty-state">No premium plans available right now</div>');
            return;
        }

        plans.forEach(plan => {
            let features = plan.features || [];
            if (typeof features === 'string') {
                try { features = features.split(',').map(f => f.trim()); } catch (e) { features = []; }
            }
            if (!Array.isArray(features)) features = [];

            const featuresList = features.map(f => `<li><i class="fa fa-check-circle"></i> ${f}</li>`).join('');
            const isPromoted = plan.slug === 'premium' || plan.name_en === 'Professional';
            const durationText = `${plan.duration_days} Days`;

            $grid.append(`
                <div class="plan-card-premium ${isPromoted ? 'promoted' : ''} wow fadeInUp">
                    ${isPromoted ? '<div class="plan-badge">Most Popular</div>' : ''}
                    <div class="card-top">
                        <h4>${plan.name_en || plan.name}</h4>
                        <div class="price-tag">
                            <span class="amount">${money(plan.price)} EGP</span>
                            <span class="period">/ ${durationText}</span>
                        </div>
                        ${(plan.list_price && plan.list_price > plan.price) ? `<div class="plan-discount-note" style="font-size:13px;color:#5f2265;margin-top:4px;"><s style="opacity:.6;">${money(plan.list_price)} EGP</s> ${[plan.plan_discount_percent > 0 ? plan.plan_discount_percent + '% off this plan' : '', plan.branch_discount_percent > 0 ? plan.branch_discount_percent + '% branch discount' : ''].filter(Boolean).join(' + ')}</div>` : ''}
                    </div>
                    <ul class="features-list">
                        ${featuresList || '<li><i class="fa fa-check-circle"></i> Standard business features</li>'}
                    </ul>
                    <div class="card-bottom">
                        <button class="btn-select-plan" data-plan='${JSON.stringify(plan)}'>
                            Select This Plan <i class="fa fa-bolt"></i>
                        </button>
                    </div>
                </div>
            `);
        });
        
        if (hasPendingOrUnpaid) {
            
            // Has pending payment - disable all
            $('.btn-select-plan').each(function() {
                $(this).prop('disabled', true).addClass('disabled').text('Pending Payment');
            });
        } else if (currentActivePlan) {
            
            // Has active subscription - allow renewal for same plan only
            const currentPlanId = currentActivePlan.id;
            const $currentPlanBadge = $('#current-plan .plan-status-badge');
            const isActive = $currentPlanBadge.hasClass('active') || $currentPlanBadge.text() === 'active';
            
            // Get status data for renewal awareness
            const statusData = window.subscription_status_data;

            // Get expiry date for messaging
            let expiryText = '';
            const expiresAt = $('#current-plan').data('expires-at');
            if (expiresAt) {
                expiryText = new Date(expiresAt).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' });
            }
            
            $('.btn-select-plan').each(function() {
                const plan = $(this).data('plan');
                if (plan.id === currentPlanId) {
                    // Same plan - allow renewal up to a reasonable stack limit (e.g. 3-4)
                    const renewalCount = statusData ? (statusData.renewal_count || 0) : 0;
                    if (renewalCount >= 3) {
                        $(this).prop('disabled', true).addClass('disabled').html('<i class="fa fa-check"></i> Max Renewals Reached');
                    } else if (renewalCount > 0) {
                        $(this).prop('disabled', false).removeClass('disabled').html(`Renew Again <span class="badge badge-light" style="margin-left:5px;">${renewalCount} Scheduled</span>`);
                    } else {
                        $(this).prop('disabled', false).removeClass('disabled').html('Renew Plan <i class="fa fa-refresh"></i>');
                    }
                } else if (isActive) {
                    // Different plan - blocked until expiry
                    $(this).prop('disabled', true).addClass('disabled').text(expiryText ? `Available after ${expiryText}` : 'Available after expiry');
                }

            });
        }
        
    }

    /**
     * Load invoice history
     */
    function loadInvoices(page = 1) {
        VENYO_API.get('/restaurant/subscriptions/invoices', { page: page, limit: 15 }, true)
            .done(function (response) {
                if (response.success) {
                    renderInvoices(response.data);
                    VENYO_UI.renderPagination(response, '#invoices-pagination', (p) => loadInvoices(p));
                }
            })
            .fail(function () {
                // Silently fail - invoices may not exist yet
                $('#invoices-table-body').html('<tr><td colspan="4" class="empty-state">No invoices yet</td></tr>');
            });
    }

    /**
     * Render invoices table
     */
    function renderInvoices(invoices) {
        const $tbody = $('#invoices-table-body');
        $tbody.empty();

        if (!invoices || !invoices.length) {
            $tbody.html('<tr><td colspan="4" class="empty-state">No invoices yet</td></tr>');
            return;
        }

        invoices.forEach(inv => {
            let date = 'N/A';
            if (inv.created_at) {
                const d = new Date(inv.created_at);
                if (!isNaN(d.getTime())) {
                    date = d.toLocaleDateString('en-US', {
                        month: 'short', day: 'numeric', year: 'numeric'
                    });
                }
            }

            $tbody.append(`
                <tr>
                    <td><strong>${inv.invoice_number || '#' + inv.id}</strong></td>
                    <td>${money(inv.amount)} EGP</td>
                    <td>${date}</td>
                    <td><span class="status-badge ${inv.status}">${inv.status}</span></td>
                </tr>
            `);
        });
    }

    /**
     * Load subscription history
     */
    function loadSubscriptionHistory(page = 1) {
        VENYO_API.get('/restaurant/subscriptions', { page: page, limit: 10 }, true)
            .done(function (response) {
                if (response.success) {
                    renderSubscriptionHistory(response.data);
                    VENYO_UI.renderPagination(response, '#subscriptions-pagination', (p) => loadSubscriptionHistory(p));
                }
            })
            .fail(function () {
                $('#subscriptions-table-body').html('<tr><td colspan="3" class="empty-state">No subscription history</td></tr>');
            });
    }

    /**
     * Render subscription history table
     */
    function renderSubscriptionHistory(subscriptions) {
        const $tbody = $('#subscriptions-table-body');
        $tbody.empty();

        if (!subscriptions || !subscriptions.length) {
            $tbody.html('<tr><td colspan="3" class="empty-state">No subscription history</td></tr>');
            return;
        }

        subscriptions.forEach(sub => {
            const planName = sub.plan ? (sub.plan.name_en || sub.plan.name) : 'Unknown Plan';
            
            let period = '-';
            if (sub.starts_at && sub.expires_at) {
                const start = new Date(sub.starts_at).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: '2-digit' });
                const end = new Date(sub.expires_at).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: '2-digit' });
                period = `${start} → ${end}`;
            } else if (sub.created_at) {
                period = 'Created ' + new Date(sub.created_at).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' });
            }

            $tbody.append(`
                <tr>
                    <td><strong>${planName}</strong></td>
                    <td>${period}</td>
                    <td><span class="status-badge ${sub.status}">${sub.status}</span></td>
                </tr>
            `);
        });
    }

    /**
     * Handle plan selection - Store plan and go to checkout
     */
    $(document).on('click', '.btn-select-plan', function () {
        const plan = $(this).data('plan');
        const durationText = plan.duration_months === 1 ? '1 month' : `${plan.duration_months} months`;

        Swal.fire({
            title: `Subscribe to ${plan.name_en || plan.name}?`,
            text: `You will be charged ${money(plan.price)} EGP for ${durationText}.`,
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#5f2265',
            confirmButtonText: 'Continue to Checkout',
            customClass: { popup: 'venyo-premium-modal' }
        }).then((result) => {
            if (result.isConfirmed) {
                // Store plan in sessionStorage and redirect to checkout
                sessionStorage.setItem('selected_plan', JSON.stringify(plan));
                window.location.href = 'checkout.html';
            }
        });
    });

    /**
     * Sidebar toggle for mobile
     */
    function initSidebarToggle() {
        $('#sidebar-toggle').on('click', function () {
            $('#sidebar').toggleClass('open');
        });
    }
});
