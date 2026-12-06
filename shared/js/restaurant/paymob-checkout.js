/**
 * Paymob Checkout Handler
 * Handles iFrame popup for card payments via Paymob gateway.
 * 
 * @requires VENYO_API
 * @requires VENYO_UI
 */
const VENYO_PAYMOB = {
    modal: null,
    loadingOverlay: null,
    checkInterval: null,
    currentTransactionRef: null,
    pollAttempts: 0,
    maxPollAttempts: 30, // 5 minutes at 10s intervals
    pollIntervalMs: 10000, // Poll every 10 seconds

    /**
     * Initialize payment for an invoice
     * @param {number} invoiceId - The invoice ID to pay
     * @param {function} onSuccess - Callback on successful payment
     * @param {function} onFailure - Callback on failed payment
     */
    initiatePayment: function(invoiceId, onSuccess, onFailure) {
        const self = this;
        
        // Show fullscreen loader immediately
        self.showLoadingOverlay();
        
        VENYO_API.post('/restaurant/payment/initiate', { invoice_id: invoiceId }, true)
            .done(function(response) {
                if (response.success && response.data) {
                    self.currentTransactionRef = response.data.transaction_ref;
                    self.hideLoadingOverlay();
                    self.openPaymentPopup(response.data.iframe_url, onSuccess, onFailure);
                } else {
                    self.hideLoadingOverlay();
                    const msg = response.message || 'Failed to initiate payment';
                    if (typeof VENYO_UI !== 'undefined') {
                        VENYO_UI.showToast(msg, 'danger');
                    }
                    if (onFailure) onFailure(msg);
                }
            })
            .fail(function(xhr) {
                self.hideLoadingOverlay();
                let msg = 'Failed to initiate payment. Please try again.';
                if (xhr.responseJSON && xhr.responseJSON.message) {
                    msg = xhr.responseJSON.message;
                }
                if (typeof VENYO_UI !== 'undefined') {
                    VENYO_UI.showToast(msg, 'danger');
                }
                if (onFailure) onFailure(msg);
            });
    },

    /**
     * Show fullscreen loading overlay
     */
    showLoadingOverlay: function() {
        const self = this;
        
        // Inject styles first
        self.injectStyles();
        
        const overlayHtml = `
            <div id="paymob-loading-overlay" class="paymob-fullscreen-loader">
                <div class="paymob-loader-content">
                    <div class="paymob-spinner"></div>
                    <h4>Preparing Secure Payment</h4>
                    <p>Please wait while we connect to the payment gateway...</p>
                </div>
            </div>
        `;
        
        $('body').append(overlayHtml);
        self.loadingOverlay = $('#paymob-loading-overlay');
        $('body').css('overflow', 'hidden');
        
        // Fade in
        setTimeout(function() {
            self.loadingOverlay.addClass('show');
        }, 10);
    },

    /**
     * Hide fullscreen loading overlay
     */
    hideLoadingOverlay: function() {
        const self = this;
        if (self.loadingOverlay) {
            self.loadingOverlay.removeClass('show');
            setTimeout(function() {
                self.loadingOverlay.remove();
                self.loadingOverlay = null;
            }, 300);
        }
    },

    /**
     * Open payment popup with iFrame
     * @param {string} iframeUrl - Paymob iFrame URL with payment token
     * @param {function} onSuccess - Success callback
     * @param {function} onFailure - Failure callback
     */
    openPaymentPopup: function(iframeUrl, onSuccess, onFailure) {
        const self = this;
        self.pollAttempts = 0;
        
        // Inject styles if not already present
        self.injectStyles();
        
        // Create modal HTML - centered properly
        const modalHtml = `
            <div id="paymob-modal" class="paymob-modal-overlay">
                <div class="paymob-modal-container">
                    <div class="paymob-modal-header">
                        <h4><i class="fa fa-lock"></i> Secure Payment</h4>
                        <button class="paymob-close-btn" id="paymob-close" title="Cancel Payment">
                            <i class="fa fa-times"></i>
                        </button>
                    </div>
                    <div class="paymob-modal-body">
                        <div class="paymob-loading" id="paymob-loading">
                            <div class="paymob-spinner-small"></div>
                            <span>Loading payment form...</span>
                        </div>
                        <iframe 
                            id="paymob-iframe" 
                            src="${iframeUrl}" 
                            frameborder="0"
                            onload="document.getElementById('paymob-loading').style.display='none';"
                            allow="payment">
                        </iframe>
                    </div>
                    <div class="paymob-modal-footer">
                        <div class="trust-badges">
                            <span><i class="fa fa-shield"></i> PCI DSS Compliant</span>
                            <span><i class="fa fa-lock"></i> 256-bit SSL</span>
                            <span><i class="fa fa-credit-card"></i> Powered by Paymob</span>
                        </div>
                    </div>
                </div>
            </div>
        `;
        
        // Add modal to DOM
        $('body').append(modalHtml);
        self.modal = $('#paymob-modal');
        
        // Prevent body scroll
        $('body').css('overflow', 'hidden');
        
        // Show modal with animation
        setTimeout(function() {
            self.modal.addClass('show');
        }, 10);
        
        // Close button handler
        $('#paymob-close').on('click', function() {
            Swal.fire({
                title: 'Cancel Payment?',
                text: 'Are you sure you want to cancel this payment session?',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#ff4757',
                confirmButtonText: 'Yes, cancel it',
                cancelButtonText: 'No, stay',
                customClass: {
                    popup: 'venyo-premium-modal'
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    self.closeModal();
                    if (onFailure) onFailure('Payment cancelled by user');
                }
            });
        });
        
        // ESC key to close
        $(document).on('keydown.paymob', function(e) {
            if (e.key === 'Escape' && self.modal && self.modal.hasClass('show')) {
                // If there's already a Swal open, don't trigger another one
                if (Swal.isVisible()) return;

                Swal.fire({
                    title: 'Cancel Payment?',
                    text: 'Are you sure you want to cancel this payment session?',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#ff4757',
                    confirmButtonText: 'Yes, cancel it',
                    cancelButtonText: 'No, stay',
                    customClass: {
                        popup: 'venyo-premium-modal'
                    }
                }).then((result) => {
                    if (result.isConfirmed) {
                        self.closeModal();
                        if (onFailure) onFailure('Payment cancelled by user');
                    }
                });
            }
        });
        
        // Start polling for payment status (with delay to give user time to pay)
        setTimeout(function() {
            self.startStatusPolling(onSuccess, onFailure);
        }, 5000); // Wait 5 seconds before starting to poll
    },

    /**
     * Poll for payment status
     * @param {function} onSuccess - Success callback
     * @param {function} onFailure - Failure callback
     */
    startStatusPolling: function(onSuccess, onFailure) {
        const self = this;
        
        // Don't start polling if we don't have a transaction ref
        if (!self.currentTransactionRef) {
            console.warn('No transaction ref available for polling');
            return;
        }
        
        self.checkInterval = setInterval(function() {
            // Stop polling if transaction ref is cleared
            if (!self.currentTransactionRef) {
                clearInterval(self.checkInterval);
                return;
            }
            
            self.pollAttempts++;
            
            // Timeout after max attempts
            if (self.pollAttempts > self.maxPollAttempts) {
                clearInterval(self.checkInterval);
                self.closeModal();
                if (typeof VENYO_UI !== 'undefined') {
                    VENYO_UI.showToast('Payment session timed out. Please check your email for confirmation.', 'warning');
                }
                if (onFailure) onFailure('Payment session timed out');
                return;
            }
            
            // Check transaction status
            VENYO_API.get('/restaurant/payment/status/' + encodeURIComponent(self.currentTransactionRef), null, true)
                .done(function(response) {
                    if (response.success && response.data) {
                        const status = response.data.status;
                        
                        if (status === 'success') {
                            clearInterval(self.checkInterval);
                            self.closeModal();
                            if (typeof VENYO_UI !== 'undefined') {
                                VENYO_UI.showToast('🎉 Payment successful! Your subscription is now active.', 'success');
                            }
                            if (onSuccess) onSuccess(response.data);
                        } else if (status === 'failed') {
                            clearInterval(self.checkInterval);
                            self.closeModal();
                            const reason = response.data.failure_reason || 'Payment was declined';
                            if (typeof VENYO_UI !== 'undefined') {
                                VENYO_UI.showToast('Payment failed: ' + reason, 'danger');
                            }
                            if (onFailure) onFailure(reason);
                        }
                        // If still 'pending' or 'processing', continue polling
                    }
                })
                .fail(function() {
                    // Silently continue polling on network errors
                    console.warn('Failed to check payment status, will retry...');
                });
        }, self.pollIntervalMs);
    },

    /**
     * Close the payment modal and cleanup
     */
    closeModal: function() {
        const self = this;
        
        // Stop polling
        if (self.checkInterval) {
            clearInterval(self.checkInterval);
            self.checkInterval = null;
        }
        
        // Remove ESC key handler
        $(document).off('keydown.paymob');
        
        // Restore body scroll
        $('body').css('overflow', '');
        
        // Animate out and remove
        if (self.modal) {
            self.modal.removeClass('show');
            setTimeout(function() {
                self.modal.remove();
                self.modal = null;
            }, 300);
        }
        
        self.currentTransactionRef = null;
        self.pollAttempts = 0;
    },

    /**
     * Inject CSS styles for the payment modal
     */
    injectStyles: function() {
        if ($('#paymob-styles').length) return;
        
        const styles = `
            <style id="paymob-styles">
                /* Fullscreen Loading Overlay */
                .paymob-fullscreen-loader {
                    position: fixed;
                    top: 0;
                    left: 0;
                    right: 0;
                    bottom: 0;
                    width: 100%;
                    height: 100%;
                    background: linear-gradient(135deg, rgba(95, 34, 101, 0.97), rgba(139, 58, 146, 0.97));
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    z-index: 9998;
                    opacity: 0;
                    transition: opacity 0.3s ease;
                }
                
                .paymob-fullscreen-loader.show {
                    opacity: 1;
                }
                
                .paymob-loader-content {
                    text-align: center;
                    color: white;
                    padding: 40px;
                }
                
                .paymob-loader-content h4 {
                    margin: 25px 0 12px;
                    font-size: 1.4rem;
                    font-weight: 600;
                }
                
                .paymob-loader-content p {
                    opacity: 0.75;
                    font-size: 0.9rem;
                    max-width: 280px;
                    margin: 0 auto;
                }
                
                .paymob-spinner {
                    width: 56px;
                    height: 56px;
                    border: 3px solid rgba(255, 255, 255, 0.15);
                    border-top-color: #d4af37;
                    border-radius: 50%;
                    animation: paymob-spin 0.8s linear infinite;
                    margin: 0 auto;
                }
                
                .paymob-spinner-small {
                    width: 28px;
                    height: 28px;
                    border: 3px solid rgba(95, 34, 101, 0.15);
                    border-top-color: #5f2265;
                    border-radius: 50%;
                    animation: paymob-spin 0.8s linear infinite;
                    margin: 0 auto 10px;
                }
                
                @keyframes paymob-spin {
                    to { transform: rotate(360deg); }
                }
                
                /* Modal Overlay */
                .paymob-modal-overlay {
                    position: fixed;
                    top: 0;
                    left: 0;
                    right: 0;
                    bottom: 0;
                    width: 100%;
                    height: 100%;
                    background: rgba(15, 23, 42, 0.85);
                    backdrop-filter: blur(4px);
                    -webkit-backdrop-filter: blur(4px);
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    z-index: 9999;
                    opacity: 0;
                    visibility: hidden;
                    transition: opacity 0.3s ease, visibility 0.3s ease;
                    padding: 20px;
                    box-sizing: border-box;
                }
                
                /* Ensure Swal is ALWAYS on top */
                .swal2-container {
                    z-index: 10000 !important;
                }
                
                .paymob-modal-overlay.show {
                    opacity: 1;
                    visibility: visible;
                }
                
                /* Modal Container */
                .paymob-modal-container {
                    background: #fff;
                    border-radius: 20px;
                    width: 100%;
                    max-width: 460px;
                    max-height: 90vh;
                    overflow: hidden;
                    box-shadow: 0 25px 60px -15px rgba(0, 0, 0, 0.4);
                    transform: scale(0.95) translateY(15px);
                    transition: transform 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
                    margin: auto;
                }
                
                .paymob-modal-overlay.show .paymob-modal-container {
                    transform: scale(1) translateY(0);
                }
                
                .paymob-modal-header {
                    background: linear-gradient(135deg, #5f2265, #7c3085);
                    color: white;
                    padding: 18px 24px;
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                }
                
                .paymob-modal-header h4 {
                    margin: 0;
                    font-size: 1.05rem;
                    font-weight: 600;
                    display: flex;
                    align-items: center;
                    gap: 10px;
                }
                
                .paymob-modal-header h4 i {
                    font-size: 1rem;
                    opacity: 0.9;
                }
                
                .paymob-close-btn {
                    background: rgba(255, 255, 255, 0.12);
                    border: none;
                    color: white;
                    width: 34px;
                    height: 34px;
                    border-radius: 10px;
                    cursor: pointer;
                    transition: all 0.2s ease;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    font-size: 14px;
                }
                
                .paymob-close-btn:hover {
                    background: rgba(255, 255, 255, 0.22);
                }
                
                .paymob-modal-body {
                    position: relative;
                    min-height: 420px;
                    background: #fff;
                }
                
                #paymob-iframe {
                    width: 100%;
                    height: 480px;
                    border: none;
                    display: block;
                }
                
                .paymob-loading {
                    position: absolute;
                    top: 50%;
                    left: 50%;
                    transform: translate(-50%, -50%);
                    text-align: center;
                    color: #64748b;
                    font-size: 0.9rem;
                }
                
                .paymob-modal-footer {
                    padding: 14px 24px;
                    background: #f8fafc;
                    border-top: 1px solid #e2e8f0;
                }
                
                .trust-badges {
                    display: flex;
                    flex-wrap: wrap;
                    justify-content: center;
                    gap: 20px;
                    font-size: 0.75rem;
                    color: #64748b;
                }
                
                .trust-badges span {
                    display: flex;
                    align-items: center;
                    gap: 5px;
                }
                
                .trust-badges i {
                    color: #10b981;
                    font-size: 12px;
                }
                
                /* Button Loading State */
                .btn-register-fancy.loading {
                    pointer-events: none;
                    opacity: 0.85;
                }
                
                .btn-register-fancy.loading .btn-spinner {
                    display: inline-block;
                    width: 18px;
                    height: 18px;
                    border: 2px solid rgba(255,255,255,0.3);
                    border-top-color: #fff;
                    border-radius: 50%;
                    animation: paymob-spin 0.7s linear infinite;
                    margin-right: 10px;
                    vertical-align: middle;
                }

                .iframeOut {
                    margin: 0 !important;
                }
                
                @media (max-width: 520px) {
                    .paymob-modal-overlay {
                        padding: 12px;
                    }
                    
                    .paymob-modal-container {
                        max-width: 100%;
                        border-radius: 16px;
                        max-height: 92vh;
                    }
                    
                    .paymob-modal-header {
                        padding: 14px 18px;
                    }
                    
                    #paymob-iframe {
                        height: 420px;
                    }
                    
                    .trust-badges {
                        gap: 12px;
                        font-size: 0.7rem;
                    }
                }
            </style>
        `;
        
        $('head').append(styles);
    }
};

// Make available globally
window.VENYO_PAYMOB = VENYO_PAYMOB;
