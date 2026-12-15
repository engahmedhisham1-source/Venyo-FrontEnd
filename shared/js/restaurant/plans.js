/**
 * Plans Page Handler
 * Displays available subscription plans and handles plan selection.
 * 
 * Flow:
 * 1. Check if user has active/pending subscription
 * 2. If active → redirect to dashboard
 * 3. If pending with invoice → redirect to checkout with invoice
 * 4. Otherwise → show available plans
 */
$(document).ready(function () {
    const $plansContainer = $('#plans-grid');
    const money = (v) => Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    // Clear any stale storage on page load
    clearPaymentStorage();

    // Check subscription status first
    checkSubscriptionStatus();

    /**
     * Clear stale payment storage
     */
    function clearPaymentStorage() {
        sessionStorage.removeItem('selected_plan');
        sessionStorage.removeItem('pending_invoice');
    }

    /**
     * Check current subscription status before showing plans
     */
    function checkSubscriptionStatus() {
        VENYO_API.get('/restaurant/profile', null, true)
            .done(function (response) {
                if (response.success && response.data.subscription) {
                    const sub = response.data.subscription;
                    
                    if (sub.status === 'active') {
                        // Already active, go to dashboard
                        window.location.href = 'dashboard.html';
                        return;
                    } else if (sub.status === 'pending') {
                        // Pending subscription - check for payable invoice
                        handlePendingSubscription(sub);
                        return;
                    }
                }
                
                // No active/pending subscription - show plans
                loadPlans();
            })
            .fail(function () {
                // Fallback: just load plans if profile check fails
                loadPlans();
            });
    }

    /**
     * Handle pending subscription - find and redirect to pay invoice
     */
    function handlePendingSubscription(subscription) {
        // First check if invoices are included in subscription
        if (subscription.invoices && subscription.invoices.length > 0) {
            const pendingInvoice = subscription.invoices.find(
                inv => inv.status === 'pending' || inv.status === 'unpaid'
            );
            
            if (pendingInvoice) {
                redirectToCheckout(pendingInvoice);
                return;
            }
        }
        
        // Fallback: fetch invoices separately
        VENYO_API.get('/restaurant/subscriptions/invoices', null, true)
            .done(function(response) {
                if (response.success && response.data) {
                    const pendingInvoice = response.data.find(
                        inv => inv.status === 'pending' || inv.status === 'unpaid'
                    );
                    
                    if (pendingInvoice) {
                        redirectToCheckout(pendingInvoice);
                    } else {
                        // No payable invoice found - allow new plan selection
                        VENYO_UI.showToast('Your previous subscription is pending but has no payable invoice. You can select a new plan.', 'info');
                        loadPlans();
                    }
                } else {
                    loadPlans();
                }
            })
            .fail(function() {
                // Network error - let them try to select a plan
                loadPlans();
            });
    }

    /**
     * Redirect to checkout with pending invoice
     */
    function redirectToCheckout(invoice) {
        sessionStorage.setItem('pending_invoice', JSON.stringify(invoice));
        sessionStorage.removeItem('selected_plan');
        
        VENYO_UI.showToast('You have a pending invoice. Redirecting to payment...', 'info');
        setTimeout(() => {
            window.location.href = 'checkout.html';
        }, 1000);
    }

    /**
     * Load available plans from API
     */
    function loadPlans() {
        VENYO_API.get('/restaurant/plans', null, true)
            .done(function (response) {
                if (response.success) {
                    renderPlans(response.data);
                }
            })
            .fail(function (xhr) {
                VENYO_UI.showToast('Failed to load plans.', 'danger');
            });
    }

    /**
     * Render plan cards
     */
    function renderPlans(plans) {
        $plansContainer.empty();
        
        // Dynamic column width based on count for better "fit"
        let colClass = 'col-lg-4';
        if (plans.length === 1) colClass = 'col-lg-7';
        else if (plans.length === 2) colClass = 'col-lg-6';

        plans.forEach(plan => {
            let features = plan.features || [];
            if (typeof features === 'string') {
                try { features = JSON.parse(features); } catch (e) { features = []; }
            }
            
            const featuresList = (Array.isArray(features) ? features : []).map(f => `<li><i class="fa fa-check-circle"></i> ${f}</li>`).join('');
            const isPromoted = plan.slug === 'premium';
            
            const card = `
                <div class="${colClass} col-md-6 mb-4 d-flex">
                    <div class="plan-card-premium ${isPromoted ? 'promoted' : ''} wow fadeInUp w-100">
                        ${isPromoted ? '<div class="plan-badge">Popular</div>' : ''}
                        <div class="card-top">
                            <h4>${plan.name_en}</h4>
                            <div class="price-tag">
                                <span class="amount">${money(plan.price)}</span>
                                <span class="period">/ ${plan.duration_days} Days</span>
                            </div>
                            ${(plan.list_price && plan.list_price > plan.price) ? `<div class="plan-discount-note" style="font-size:13px;color:#5f2265;margin-top:4px;"><s style="opacity:.6;">${money(plan.list_price)} EGP</s> ${[plan.plan_discount_percent > 0 ? plan.plan_discount_percent + '% off this plan' : '', plan.branch_discount_percent > 0 ? plan.branch_discount_percent + '% branch discount' : ''].filter(Boolean).join(' + ')}</div>` : ''}
                        </div>
                        <ul class="features-list">
                            ${featuresList}
                        </ul>
                        <div class="card-bottom">
                            <button class="btn-plan-select" data-plan='${JSON.stringify(plan)}'>
                                Select Plan <i class="fa fa-bolt ml-2"></i>
                            </button>
                        </div>
                    </div>
                </div>
            `;
            $plansContainer.append(card);
        });
    }

    /**
     * Handle plan selection
     */
    $(document).on('click', '.btn-plan-select', function () {
        const plan = $(this).data('plan');
        
        // Clear any existing payment data and set new plan
        clearPaymentStorage();
        sessionStorage.setItem('selected_plan', JSON.stringify(plan));
        
        window.location.href = 'checkout.html';
    });
});
