/**
 * Checkout Page Handler
 * Card-only checkout via Paymob payment gateway.
 * 
 * Handles two scenarios:
 * 1. New plan selection (selected_plan in sessionStorage)
 * 2. Pending invoice payment (pending_invoice in sessionStorage)
 */
$(document).ready(function () {
    let currentInvoice = null;
    let currentPlan = null;
    let subscriptionCreated = false;

    // Get stored data
    const selectedPlan = JSON.parse(sessionStorage.getItem('selected_plan'));
    const pendingInvoice = JSON.parse(sessionStorage.getItem('pending_invoice'));

    console.log('Checkout State:', { selectedPlan, pendingInvoice });

    // Determine checkout mode - pending invoice takes priority
    const isPayingInvoice = !!pendingInvoice;
    const isNewPlan = !!selectedPlan && !isPayingInvoice;

    // Validate we have something to checkout
    if (!selectedPlan && !pendingInvoice) {
        VENYO_UI.showToast('No plan or invoice selected. Redirecting...', 'warning');
        setTimeout(() => window.location.href = 'subscription.html', 2000);
        return;
    }

    // Initialize display based on mode
    if (isPayingInvoice) {
        // Paying existing invoice - validate it's still valid
        validateAndRenderInvoice(pendingInvoice);
    } else if (isNewPlan) {
        currentPlan = selectedPlan;
        renderPlanCheckout(selectedPlan);
    }

    /**
     * Validate invoice is still payable before showing checkout
     */
    function validateAndRenderInvoice(invoice) {
        // Show loading state
        $('#summary-plan-name').text('Loading...');
        
        // Fetch fresh invoice data from server
        VENYO_API.get('/restaurant/subscriptions/invoices', null, true)
            .done(function(response) {
                if (response.success && response.data) {
                    // Find the invoice with matching ID
                    const freshInvoice = response.data.find(inv => inv.id === invoice.id);
                    
                    if (freshInvoice && (freshInvoice.status === 'pending' || freshInvoice.status === 'unpaid')) {
                        // Invoice is still valid and payable
                        currentInvoice = freshInvoice;
                        renderInvoiceCheckout(freshInvoice);
                    } else if (freshInvoice && freshInvoice.status === 'paid') {
                        // Invoice already paid!
                        clearAllPaymentStorage();
                        VENYO_UI.showToast('This invoice has already been paid!', 'success');
                        setTimeout(() => window.location.href = 'subscription.html', 2000);
                    } else if (freshInvoice && freshInvoice.status === 'voided') {
                        // Invoice was voided
                        clearAllPaymentStorage();
                        VENYO_UI.showToast('This invoice was cancelled. Please select a new plan.', 'warning');
                        setTimeout(() => window.location.href = 'plans.html', 2000);
                    } else {
                        // Invoice not found
                        clearAllPaymentStorage();
                        VENYO_UI.showToast('Invoice not found. Please select a plan.', 'warning');
                        setTimeout(() => window.location.href = 'plans.html', 2000);
                    }
                } else {
                    // Fallback to stored invoice
                    currentInvoice = invoice;
                    renderInvoiceCheckout(invoice);
                }
            })
            .fail(function() {
                // Network error - use stored invoice
                currentInvoice = invoice;
                renderInvoiceCheckout(invoice);
            });
    }

    /**
     * Render checkout for a new plan subscription
     */
    function renderPlanCheckout(plan) {
        $('#summary-plan-name').text(plan.name_en || plan.name);
        $('#summary-plan-description').text(plan.description_en || 'New subscription');
        $('#summary-plan-duration').text(plan.duration_days + ' Days');
        $('#summary-total-amount').text(formatCurrency(plan.price) + ' EGP');

        // Features
        let features = plan.features || [];
        if (typeof features === 'string') {
            try { features = JSON.parse(features); } catch (e) { features = []; }
        }
        const featureHtml = features.map(f => `<li><i class="fa fa-check-circle"></i> ${f}</li>`).join('');
        $('#summary-plan-features').html(featureHtml || '<li>Standard subscription features</li>');
    }

    /**
     * Render checkout for existing invoice payment
     */
    function renderInvoiceCheckout(invoice) {
        const invoiceLabel = invoice.invoice_number || '#' + invoice.id;
        $('#summary-plan-name').text('Pay Invoice');
        $('#summary-plan-description').text(`Invoice: ${invoiceLabel}`);
        $('#summary-plan-duration').text('Instant activation upon payment');
        $('#summary-total-amount').text(formatCurrency(invoice.amount) + ' EGP');
        $('#summary-plan-features').html('<li><i class="fa fa-check-circle"></i> Complete payment to activate subscription</li>');
    }

    /**
     * Main checkout button handler
     */
    $('#btn-complete-checkout').off('click').on('click', function () {
        const btn = $(this);
        
        if (btn.hasClass('loading') || btn.prop('disabled')) return;
        
        // Show loading state with spinner
        setButtonLoading(btn, true);
        handleCardPayment(btn);
    });

    /**
     * Custom button loading state with spinner
     */
    function setButtonLoading(btn, isLoading) {
        if (isLoading) {
            btn.addClass('loading');
            btn.data('original-html', btn.html());
            btn.html('<span class="btn-spinner"></span> Processing...');
        } else {
            btn.removeClass('loading');
            const originalHtml = btn.data('original-html');
            if (originalHtml) {
                btn.html(originalHtml);
            }
        }
    }

    /**
     * Handle Card Payment via Paymob
     */
    function handleCardPayment(btn) {
        // Step 1: Create subscription if new plan (and not already created)
        if (isNewPlan && !currentInvoice && !subscriptionCreated) {
            VENYO_API.post('/restaurant/subscriptions', { plan_id: currentPlan.id }, true)
                .done(function (response) {
                    if (response.success && response.data.invoice) {
                        subscriptionCreated = true;
                        currentInvoice = response.data.invoice;
                        
                        // Clear selected_plan, store the created invoice for retry
                        sessionStorage.removeItem('selected_plan');
                        sessionStorage.setItem('pending_invoice', JSON.stringify(currentInvoice));
                        
                        // Now initiate Paymob payment
                        initiatePaymobPayment(currentInvoice.id, btn);
                    } else {
                        setButtonLoading(btn, false);
                        VENYO_UI.showToast('Failed to create subscription.', 'danger');
                    }
                })
                .fail(function (xhr) {
                    setButtonLoading(btn, false);
                    const msg = xhr.responseJSON?.message || 'Failed to process subscription.';
                    VENYO_UI.showToast(msg, 'danger');
                    
                    // If it says pending subscription exists, redirect to subscription page
                    if (msg.includes('pending subscription') || msg.includes('unpaid invoice')) {
                        setTimeout(() => window.location.href = 'subscription.html', 2000);
                    }
                });
        } else if (currentInvoice) {
            // Already have an invoice, initiate payment
            initiatePaymobPayment(currentInvoice.id, btn);
        } else {
            setButtonLoading(btn, false);
            VENYO_UI.showToast('No invoice to pay. Please try again.', 'danger');
        }
    }

    /**
     * Initiate Paymob payment popup
     */
    function initiatePaymobPayment(invoiceId, btn) {
        setButtonLoading(btn, false); // Let Paymob handle loading state
        
        VENYO_PAYMOB.initiatePayment(
            invoiceId,
            // Success callback
            function(data) {
                // Clear ALL payment storage on success
                clearAllPaymentStorage();
                
                VENYO_UI.showToast('🎉 Payment successful! Redirecting...', 'success');
                
                setTimeout(function() {
                    window.location.href = 'subscription.html';
                }, 1500);
            },
            // Failure callback
            function(reason) {
                console.log('Payment failed or cancelled:', reason);
                
                // Keep invoice in storage for retry
                if (currentInvoice) {
                    sessionStorage.setItem('pending_invoice', JSON.stringify(currentInvoice));
                }
                
                // Show appropriate message
                if (reason === 'Payment cancelled by user') {
                    VENYO_UI.showToast('Payment cancelled. You can try again or pay later from your dashboard.', 'info');
                } else {
                    VENYO_UI.showToast('Payment failed: ' + reason + '. Please try again.', 'danger');
                }
                
                // Re-enable button for retry
                setButtonLoading(btn, false);
            }
        );
    }

    /**
     * Clear all payment-related storage
     */
    function clearAllPaymentStorage() {
        sessionStorage.removeItem('selected_plan');
        sessionStorage.removeItem('pending_invoice');
        localStorage.removeItem('pending_invoice');
    }

    /**
     * Format currency for display
     */
    function formatCurrency(amount) {
        return parseFloat(amount || 0).toLocaleString('en-EG', {
            minimumFractionDigits: 0,
            maximumFractionDigits: 2
        });
    }

    // Back button handling - ask before leaving if subscription was created
    $(window).on('beforeunload', function(e) {
        if (subscriptionCreated && currentInvoice) {
            const msg = 'You have a pending invoice. Leaving will not cancel it.';
            e.returnValue = msg;
            return msg;
        }
    });
});
