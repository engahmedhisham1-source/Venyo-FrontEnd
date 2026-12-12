$(document).ready(function() {
    // VENYO_UI.loadComponent('#header-placeholder', '../shared/components/header.html');
    VENYO_UI.loadComponent('#footer-placeholder', '../shared/components/footer.html');

    const urlParams = new URLSearchParams(window.location.search);
    const reservationId = urlParams.get('reservation_id');

    if (!reservationId) {
        window.location.href = 'index.html';
        return;
    }

    const VENYO_PREORDER = {
        reservationId: reservationId,
        menu: [],
        cart: [],
        previousOrders: [],
        reservation: null,
        activeCategoryId: null,
        isRendering: false,
        isPrevOrdersPanelOpen: false,
        isSidebarVisible: window.innerWidth >= 768, // Visible by default on desktop
        isFreePeriod: false, // Free pre-order promotional period
        depositPercent: 40, // Paid online at checkout; overwritten by /preorder/config
        depositStatusName: '', // Release C2: the diner's status at this restaurant (First-timer, Returning, Regular, VIP)

        init: function() {
            if (typeof VENYO_UI !== 'undefined' && VENYO_UI.ensureAlertStyles) {
                VENYO_UI.ensureAlertStyles();
            }
            this.loadPreorderConfig(); // Check if free period is active
            this.loadRewards(); // Release D1: Venyo Rewards (points and Explorer voucher)
            this.handlePaymentStatus();
            this.setupEventListeners();
            this.showPreviousOrdersSkeletons();
            this.loadReservation();
            this.syncSidebarUI(); // Sync initial state with DOM
        },

        // Release D1: the diner's points and Explorer voucher, offered in the payment box.
        commissionPercent: 10,
        rewards: null,
        loadRewards: function() {
            if (typeof VENYO_AUTH === 'undefined' || !VENYO_AUTH.isLoggedIn()) return;
            VENYO_API.get('/customer/rewards', null, true).done((res) => { this.rewards = (res && res.data) || null; });
        },

        // What the diner can take off this deposit: never more than Venyo's commission on the order
        // (the server works it out again and has the final word).
        rewardsQuote: function(total, online, useVoucher, usePoints) {
            const r = this.rewards;
            const out = { voucherOk: false, voucherAmount: 0, points: 0, pointsValue: 0, discount: 0 };
            if (!r) return out;
            const cap = Math.min(total * this.commissionPercent / 100, online);
            let left = cap;
            const v = r.voucher && r.voucher.status === 'available' ? parseFloat(r.voucher.amount) : 0;
            out.voucherOk = v > 0 && v <= cap;
            if (useVoucher && out.voucherOk) { out.voucherAmount = v; left -= v; }
            const perPoint = ((r.rules && r.rules.egp_per_1000_points) || 100) / 1000;
            if (usePoints && left > 0 && perPoint > 0) {
                out.points = Math.min(r.points || 0, Math.floor(left / perPoint + 1e-9));
                out.pointsValue = Math.round(out.points * perPoint * 100) / 100;
            }
            out.discount = Math.round((out.voucherAmount + out.pointsValue) * 100) / 100;
            return out;
        },

        rewardsBlockHtml: function(total, online) {
            const r = this.rewards;
            if (!r) return '';
            const q = this.rewardsQuote(total, online, true, true);
            const hasVoucher = r.voucher && r.voucher.status === 'available';
            const rows = [];
            if (hasVoucher && q.voucherOk) {
                rows.push(`<label style="display:flex;gap:8px;align-items:center;cursor:pointer;"><input type="checkbox" id="useVoucher" class="vr-use" checked style="accent-color:#5f2265;"> Use my Explorer voucher (EGP ${parseFloat(r.voucher.amount).toFixed(0)})</label>`);
            } else if (hasVoucher) {
                rows.push(`<div style="font-size:12px;color:#666;">Your EGP ${parseFloat(r.voucher.amount).toFixed(0)} Explorer voucher works on a bigger pre-order (Venyo's share of this order is too small).</div>`);
            }
            if ((r.points || 0) > 0) {
                rows.push(`<label style="display:flex;gap:8px;align-items:center;cursor:pointer;"><input type="checkbox" id="usePoints" class="vr-use" style="accent-color:#5f2265;"> Use my points (you have ${Number(r.points).toLocaleString('en-US')})</label>`);
            }
            if (!rows.length) return '';
            return `<div class="payment-breakdown" style="margin-top:10px;">
                <div class="breakdown-header"><i class="fas fa-medal me-2"></i>Venyo Rewards</div>
                ${rows.join('')}
                <div class="breakdown-row" id="rewardsLine" style="display:none;"><span>Rewards</span><span class="amount" id="rewardsAmount"></span></div>
                <div style="font-size:12px;color:#666;">Rewards can cover up to ${this.commissionPercent}% of the pre-order value.</div>
            </div>`;
        },

        escapeHtml: function(str) {
            return $('<div>').text(str == null ? '' : String(str)).html();
        },

        cartInstructionsSummaryHtml: function() {
            const lines = this.cart
                .filter(i => (i.special_instructions || '').trim())
                .map(i => `<li><strong>${this.escapeHtml(i.name)}:</strong> ${this.escapeHtml(i.special_instructions.trim())}</li>`);
            if (!lines.length) return '';
            return `
                <div class="cart-notes-summary" style="margin-top: 14px; padding: 12px 14px; background: #f8f5ff; border-radius: 8px; text-align: left; border: 1px solid rgba(95,34,101,0.1);">
                    <div style="font-size: 13px; font-weight: 700; color: #5f2265; margin-bottom: 6px;">
                        <i class="fas fa-sticky-note me-1"></i> Special instructions
                    </div>
                    <ul style="margin: 0; padding-left: 18px; font-size: 13px; color: #555; line-height: 1.45;">
                        ${lines.join('')}
                    </ul>
                </div>
            `;
        },

        loadPreorderConfig: function() {
            // Release C2 (B162): the deposit depends on the diner's status at this restaurant,
            // so the reservation is sent and the call is signed in when possible.
            const signedIn = typeof VENYO_AUTH !== 'undefined' && VENYO_AUTH.isLoggedIn();
            VENYO_API.get('/customer/preorder/config', { reservation_id: this.reservationId }, signedIn)
                .done((response) => {
                    if (!response.success) return;

                    const percent = parseFloat(response.data.deposit_percent);
                    if (!isNaN(percent)) {
                        this.depositPercent = percent;
                    }
                    this.depositStatusName = response.data.deposit_status_name || '';
                    const commission = parseFloat(response.data.commission_percent);
                    if (!isNaN(commission)) this.commissionPercent = commission;

                    if (response.data.free_period_enabled) {
                        this.isFreePeriod = true;
                        this.showFreePeriodBanner();
                    }
                })
                .fail(() => {
                    // Silently fail, use defaults (not free period, default deposit)
                });
        },

        /**
         * Percentages shown next to an existing order come from the amounts it
         * was actually created with — the deposit setting may have changed since.
         */
        orderSplitLabels: function(order) {
            const total = parseFloat(order.total) || 0;
            const online = parseFloat(order.online_amount) || 0;
            const percent = total > 0 ? Math.round((online / total) * 100) : this.depositPercent;
            return { online: percent + '%', remaining: (100 - percent) + '%' };
        },

        showFreePeriodBanner: function() {
            const bannerHtml = `
                <div class="free-period-banner" style="
                    background: linear-gradient(135deg, #5f2265 0%, #9b4dca 100%);
                    color: white;
                    padding: 15px 20px;
                    text-align: center;
                    font-weight: 600;
                    margin-bottom: 20px;
                    border-radius: 12px;
                    box-shadow: 0 4px 15px rgba(95, 34, 101, 0.3);
                    animation: pulse-banner 2s infinite;
                ">
                    <i class="fas fa-gift me-2"></i>
                    🎉 Limited Time Offer: No upfront payment required! Pay 100% at the restaurant.
                </div>
                <style>
                    @keyframes pulse-banner {
                        0%, 100% { transform: scale(1); }
                        50% { transform: scale(1.01); }
                    }
                </style>
            `;
            // Insert banner at top of main content
            $('.advanced-layout .main-content').prepend(bannerHtml);
        },


        setupEventListeners: function() {
            // Toggle previous orders panel
            $('#prevOrdersToggleBtn').click(() => this.togglePreviousOrdersPanel());
            $('#closePrevOrdersBtn').click(() => this.togglePreviousOrdersPanel(false));
            
            // Toggle sidebar - ONE button for cart (header button)
            $('#cartToggleBtn').click(() => this.toggleSidebarVisibility());
            $('#mobileCartBtn').click(() => this.toggleSidebarVisibility());
            $('#closeCartBtnMobile').click(() => this.toggleSidebarVisibility(false));
            
            // Remove minimize button event listener since we removed the button
            
            // Close panels on outside click
            $(document).on('click', (e) => {
                // Close previous orders panel if clicking outside
                if ($(e.target).closest('.previous-orders-panel').length === 0 && 
                    $(e.target).closest('#prevOrdersToggleBtn').length === 0 &&
                    this.isPrevOrdersPanelOpen) {
                    this.togglePreviousOrdersPanel(false);
                }
            });
            
            // Submit order
            $(document).on('click', '#submitPreOrderBtn', (e) => {
                e.preventDefault();
                this.submitOrder();
            });
        },

        togglePreviousOrdersPanel: function(show) {
            this.isPrevOrdersPanelOpen = show !== undefined ? show : !this.isPrevOrdersPanelOpen;
            $('#previousOrdersPanel').toggleClass('active', this.isPrevOrdersPanelOpen);
            
            // Handle sidebar adjustment for previous orders
            if (this.previousOrders.length > 3) {
                this.handlePreviousOrdersLayout();
            }
        },

        toggleSidebarVisibility: function(show) {
            this.isSidebarVisible = show !== undefined ? show : !this.isSidebarVisible;
            this.syncSidebarUI();
        },

        syncSidebarUI: function() {
            $('.enhanced-order-sidebar').toggleClass('active', this.isSidebarVisible);
        },

        handlePreviousOrdersLayout: function() {
            // When previous orders > 3, adjust sidebar position on desktop
            if (window.innerWidth >= 1400 && this.previousOrders.length > 3) {
                $('.enhanced-order-sidebar').addClass('with-previous-orders');
                $('.advanced-layout').addClass('with-previous-orders');
            }
        },

        showPreviousOrdersSkeletons: function() {
            const container = $('#previousOrdersContainer');
            let skeletons = '<div class="prev-orders-grid-advanced">';
            for (let i = 0; i < 3; i++) {
                skeletons += `
                    <div class="prev-order-skeleton-advanced">
                        <div class="skeleton-header-advanced">
                            <div class="skeleton-line" style="width: 120px; height: 24px;"></div>
                            <div class="skeleton-line" style="width: 80px; height: 30px;"></div>
                        </div>
                        <div class="skeleton-line" style="width: 180px; height: 16px; margin-top: 20px;"></div>
                        <div class="skeleton-line" style="width: 90%; height: 14px; margin-top: 12px;"></div>
                        <div class="skeleton-line" style="width: 100%; height: 14px; margin-top: 8px;"></div>
                        <div class="skeleton-line" style="width: 140px; height: 42px; margin-top: 20px; border-radius: 21px;"></div>
                    </div>
                `;
            }
            skeletons += '</div>';
            container.html(skeletons);
        },

        loadReservation: function() {
            $('#resName').html('<div class="skeleton-line" style="width: 200px; height: 30px; margin-bottom: 8px;"></div>');
            $('#resStatus').text('Loading...');
            
            VENYO_API.get(`/customer/reservations/${this.reservationId}`, null, true)
                .done((response) => {
                    if (response.success) {
                        this.reservation = response.data;
                        this.renderReservationInfo();
                        this.loadMenu();
                    }
                })
                .fail(() => {
                    VENYO_UI.showToast('Unable to load reservation details.', 'danger');
                    window.location.href = 'index.html';
                });
        },

        renderReservationInfo: function() {
            const res = this.reservation;
            
            // Set restaurant name
            $('#resName').text(res.restaurant.name_en);
            
            // Set date and time - FIXED: Use the correct property names
            const dateStr = res.date || res.formatted_date || 'Not set';
            const timeStr = res.time || res.formatted_time || 'Not set';
            
            // Update the HTML directly
            $('#resDate').text(dateStr);
            $('#resTime').text(timeStr);
            
            // Debug: Check what data we have
            // console.log('Reservation data:', res);
            // console.log('Date:', dateStr, 'Time:', timeStr);
            
            // Set status badge
            let statusText = 'Confirmed';
            let statusClass = '';
            
            switch(res.status) {
                case 'pending':
                    statusText = 'Pending';
                    statusClass = 'pending';
                    break;
                case 'hold':
                    statusText = 'On Hold';
                    statusClass = 'hold';
                    break;
                case 'cancelled':
                    statusText = 'Cancelled';
                    statusClass = 'cancelled';
                    break;
                case 'accepted':
                    statusText = 'Confirmed';
                    statusClass = 'confirmed';
                    break;
                default:
                    statusText = res.status || 'Unknown';
                    statusClass = res.status || '';
            }
            
            $('#resStatus').text(statusText).removeClass().addClass('status-badge ' + statusClass);

            // Set restaurant image if available
            if (res.restaurant.cover_photo_url) {
                $('#resImage').attr('src', res.restaurant.cover_photo_url);
            }

            const isAccepted = res.status === 'accepted';
            const $statusArea = $('#statusMessageArea');
            const $summaryActions = $('#summaryActions');

            if (!isAccepted) {
                $summaryActions.hide().empty();
                $statusArea.show();
                let statusMsg = '';
                switch(res.status) {
                    case 'pending': 
                        statusMsg = '<i class="fas fa-clock me-2"></i> Your reservation is pending confirmation';
                        break;
                    case 'hold': 
                        statusMsg = '<i class="fas fa-lock me-2"></i> Complete booking to enable pre-order';
                        break;
                    default: 
                        statusMsg = '<i class="fas fa-info-circle me-2"></i> Pre-ordering available for confirmed reservations';
                }
                $statusArea.html(`<div class="status-message">${statusMsg}</div>`);
            } else {
                $summaryActions.show().html(`
                    <button class="btn-submit-advanced" id="submitPreOrderBtn">
                        <i class="fas fa-paper-plane me-2"></i> Place New Order
                    </button>
                `);
                $statusArea.hide().empty();
            }
        },

        loadMenu: function() {
            this.showMenuSkeletons();
            
            VENYO_API.get(`/customer/reservations/${this.reservationId}/menu`, null, true)
                .done((response) => {
                    if (response.success) {
                        this.menu = response.data.data || response.data;
                        this.extractPreviousOrders();
                        
                        if (this.menu.length > 0) {
                            this.activeCategoryId = this.menu[0].id;
                        }
                        
                        this.renderMenuStructure();
                        this.renderActiveCategory();
                    }
                })
                .fail((xhr) => {
                    const msg = xhr.responseJSON?.message || 'Unable to load menu.';
                    VENYO_UI.showToast(msg, 'danger');
                    $('#menuCategoriesContainer').html(`
                        <div class="empty-menu-state">
                            <i class="fas fa-utensils"></i>
                            <h4>Menu Unavailable</h4>
                            <p>${msg}</p>
                        </div>
                    `);
                });
        },

        showMenuSkeletons: function() {
            const container = $('#menuCategoriesContainer');
            let skeletons = '';
            for(let i = 0; i < 6; i++) {
                skeletons += `
                    <div class="menu-item-skeleton">
                        <div class="skeleton-image"></div>
                        <div class="skeleton-content">
                            <div class="skeleton-line title"></div>
                            <div class="skeleton-line desc"></div>
                            <div class="skeleton-line desc-short"></div>
                            <div class="skeleton-footer">
                                <div class="skeleton-line price"></div>
                            </div>
                        </div>
                    </div>`;
            }
            container.html(`
                <section class="category-section-ready">
                    <div class="skeleton-category-header">
                        <div class="skeleton-line category-title"></div>
                        <div class="skeleton-line category-desc"></div>
                    </div>
                    <div class="enhanced-menu-grid">
                        ${skeletons}
                    </div>
                </section>
            `);
        },

        extractPreviousOrders: function() {
            if (this.reservation.orders && this.reservation.orders.length > 0) {
                this.previousOrders = this.reservation.orders;
                this.renderPreviousOrders();
            } else {
                $('#previousOrdersContainer').html(`
                    <div class="no-previous-orders">
                        <i class="fas fa-inbox"></i>
                        <h4>No Previous Orders</h4>
                        <p>Your previous orders will appear here</p>
                    </div>
                `);
            }
            this.updateCartUI();
        },

        renderPreviousOrders: function() {
            const container = $('#previousOrdersContainer');
            if (this.previousOrders.length === 0) {
                container.html('<div class="no-previous-orders"><i class="fas fa-inbox"></i><h4>No Previous Orders</h4><p>Your previous orders will appear here</p></div>');
                return;
            }

            let ordersHtml = '<div class="prev-orders-grid-advanced">';
            
            this.previousOrders.forEach((order, index) => {
                let itemsPreview = order.items && order.items.length > 0 
                    ? order.items.slice(0, 3).map(i => i.name || 'Item').join(', ') + (order.items.length > 3 ? ` +${order.items.length - 3} more` : '')
                    : 'No items';

                // Payment status badge
                const isPaid = order.payment_status === 'paid';
                const statusBadge = isPaid 
                    ? '<span class="payment-status-badge paid"><i class="fas fa-check-circle me-1"></i>Paid</span>'
                    : '<span class="payment-status-badge pending"><i class="fas fa-clock me-1"></i>Payment Pending</span>';

                // Action button - Pay Now for pending, View Details for paid
                const actionBtn = isPaid 
                    ? `<button class="btn-view-order-advanced" onclick="VENYO_PREORDER.viewOrderDetails('${order.id}')">
                            <i class="fas fa-eye me-2"></i> View Details
                       </button>`
                    : `<button class="btn-pay-now-order" onclick="VENYO_PREORDER.payPendingOrder('${order.id}')" style="background: linear-gradient(135deg, #5f2265, #7a2d82); color: #fff; border: none; font-weight: 700; font-size: 1rem; padding: 12px 24px; border-radius: 12px; cursor: pointer; width: 100%; display: flex; align-items: center; justify-content: center; transition: all 0.2s;">
                           Pay Now (EGP ${parseFloat(order.online_amount || order.total * this.depositPercent / 100).toFixed(2)})
                       </button>`;

                // Detailed items list for the card
                const itemsListHtml = order.items && order.items.length > 0
                    ? `<div class="order-items-list-mini" style="margin-bottom: 15px; background: rgba(95, 34, 101, 0.03); padding: 10px; border-radius: 8px;">
                        ${order.items.map(i => `
                            <div style="display: flex; justify-content: space-between; font-size: 0.9rem; color: #555; margin-bottom: 4px;">
                                <span>${i.quantity}x ${i.name || 'Item'}</span>
                                <span style="font-weight: 600;">EGP ${(i.price * i.quantity).toFixed(2)}</span>
                            </div>
                        `).join('')}
                       </div>`
                    : '<p class="order-items-advanced">No items</p>';

                ordersHtml += `
                    <div class="prev-order-card-advanced" style="animation-delay: ${index * 0.1}s">
                        <div class="prev-order-header">
                            <div>
                                <span class="order-badge-advanced">${order.order_number || 'Order'}</span>
                                <p class="order-date-advanced">${order.formatted_date}</p>
                            </div>
                            <div style="text-align: right;">
                                <span class="order-total-advanced">EGP ${parseFloat(order.total).toFixed(2)}</span>
                                ${statusBadge}
                            </div>
                        </div>
                        ${itemsListHtml}
                        ${actionBtn}
                    </div>
                `;
            });
            
            ordersHtml += '</div>';
            container.html(ordersHtml);
            
            // Handle layout for multiple previous orders
            if (this.previousOrders.length > 3) {
                this.handlePreviousOrdersLayout();
            }
        },

        viewOrderDetails: function(orderId) {
            // Use loose equality to handle string/number comparison
            const order = this.previousOrders.find(o => o.id == orderId);
            if (!order) {
                console.error('Order not found:', orderId, this.previousOrders);
                return;
            }

            let itemsHtml = '<div class="order-details-advanced">';
            if (order.items && order.items.length > 0) {
                order.items.forEach(item => {
                    itemsHtml += `
                        <div class="order-item-detail">
                            <span class="item-name">${item.quantity}x ${item.name || 'Item'}</span>
                            <span class="item-price">EGP ${(item.total || item.price * item.quantity || 0).toFixed(2)}</span>
                        </div>
                    `;
                });
            } else {
                itemsHtml += '<p class="text-center text-muted">No items in this order</p>';
            }
            itemsHtml += '</div>';

            // Payment breakdown section
            const onlineAmount = parseFloat(order.online_amount || 0);
            const remainingAmount = parseFloat(order.remaining_amount || 0);
            const isPaid = order.payment_status === 'paid';
            const split = this.orderSplitLabels(order);

            const paymentHtml = `
                <div class="payment-breakdown" style="margin-top: 15px;">
                    <div class="breakdown-header">
                        <i class="fas fa-credit-card me-2"></i>Payment Details
                        ${isPaid ? '<span style="color: #28a745; font-size: 0.9em;"><i class="fas fa-check-circle me-1"></i>Paid</span>' : '<span style="color: #ffc107; font-size: 0.9em;"><i class="fas fa-clock me-1"></i>Pending</span>'}
                    </div>
                    ${onlineAmount > 0 ? `
                        <div class="breakdown-row online-row">
                            <span>Online Payment (${split.online})</span>
                            <span class="amount highlight">EGP ${onlineAmount.toFixed(2)}</span>
                        </div>
                        <div class="breakdown-row remaining-row">
                            <span>Pay at Restaurant (${split.remaining})</span>
                            <span class="amount">EGP ${remainingAmount.toFixed(2)}</span>
                        </div>
                    ` : `
                        <div class="breakdown-row online-row" style="opacity: 0.7;">
                            <span>Promotional Offer</span>
                            <span class="amount">0.00 EGP Online</span>
                        </div>
                        <div class="breakdown-row remaining-row" style="background: rgba(40, 167, 69, 0.1); border-color: #28a745; padding: 10px; border-radius: 8px;">
                            <span style="color: #1e7e34; font-weight: 700;">Pay at Restaurant (100%)</span>
                            <span class="amount" style="color: #1e7e34; font-weight: 800;">EGP ${remainingAmount.toFixed(2)}</span>
                        </div>
                    `}
                </div>
            `;

            Swal.fire({
                title: `<div class="swal-title-advanced">${order.order_number || 'Order Details'}</div>`,
                html: `
                    <div class="swal-content-advanced">
                        <p class="order-date-swal">${order.formatted_date}</p>
                        ${itemsHtml}
                        <div class="order-total-swal">
                            <span>Total</span>
                            <span>EGP ${parseFloat(order.total || 0).toFixed(2)}</span>
                        </div>
                        ${paymentHtml}
                    </div>
                `,
                width: '500px',
                padding: '2rem',
                showCloseButton: true,
                showConfirmButton: true,
                confirmButtonText: 'Close',
                confirmButtonColor: '#5f2265',
                customClass: { 
                    popup: 'venyo-customer-modal swal-popup-advanced',
                    confirmButton: 'swal-btn-advanced',
                    title: 'swal-title-container',
                    closeButton: 'swal-close-btn'
                }
            });
        },

        handlePaymentStatus: function() {
            const urlParams = new URLSearchParams(window.location.search);
            const payment = urlParams.get('payment');
            
            if (payment === 'success') {
                Swal.fire({
                    title: '<div class="swal-title-advanced">Payment Successful</div>',
                    html: `
                        <div class="swal-content-advanced text-center">
                            <div class="va-status-orb is-success"><i class="fas fa-check"></i></div>
                            <h4>Pre-order confirmed</h4>
                            <p>Your payment was processed successfully. The restaurant has been notified and your items are queued for preparation.</p>
                        </div>
                    `,
                    width: '480px',
                    confirmButtonText: 'Great, thanks',
                    confirmButtonColor: '#5f2265',
                    customClass: { 
                        popup: 'venyo-customer-modal swal-popup-advanced success-glow',
                        confirmButton: 'swal-btn-advanced'
                    }
                }).then(() => {
                    // Remove payment param from URL
                    window.history.replaceState({}, document.title, window.location.pathname + window.location.search.replace(/[?&]payment=success/, '').replace(/^&/, '?'));
                });
            } else if (payment === 'failed') {
                Swal.fire({
                    title: '<div class="swal-title-advanced">Payment Failed</div>',
                    html: `
                        <div class="swal-content-advanced text-center">
                            <div class="va-status-orb is-danger"><i class="fas fa-times"></i></div>
                            <h4>Transaction declined</h4>
                            <p>We could not process your payment. Your pre-order is saved as pending — you can try again from your reservation history anytime.</p>
                        </div>
                    `,
                    width: '480px',
                    confirmButtonText: 'Try again later',
                    confirmButtonColor: '#5f2265',
                    customClass: { 
                        popup: 'venyo-customer-modal swal-popup-advanced',
                        confirmButton: 'swal-btn-advanced'
                    }
                }).then(() => {
                    // Remove payment param from URL
                    window.history.replaceState({}, document.title, window.location.pathname + window.location.search.replace(/[?&]payment=failed/, '').replace(/^&/, '?'));
                });
            }
        },

        payPendingOrder: function(orderId) {
            const order = this.previousOrders.find(o => o.id == orderId);
            if (!order) {
                VENYO_UI.showToast('Order not found', 'danger');
                return;
            }

            this.showPaymentHandshakeLoader('Preparing Secure Payment...');

            VENYO_API.post(`/customer/reservations/order/${order.id}/retry-payment`, {}, true)
                .done((response) => {
                    Swal.close();
                    if (response.success && response.data.iframe_url) {
                        this.openPaymentModal(
                            response.data.iframe_url, 
                            order.id, 
                            response.data.online_amount || order.online_amount,
                            response.data.remaining_amount || order.remaining_amount
                        );
                    } else {
                        VENYO_UI.showToast('Unable to load payment. Please try again.', 'danger');
                    }
                })
                .fail((xhr) => {
                    Swal.close();
                    const errorMsg = xhr.responseJSON?.message || 'Failed to initiate payment.';
                    VENYO_UI.showToast(errorMsg, 'danger');
                });
        },

        showPaymentHandshakeLoader: function(message = 'Connecting to Secure Gateway...') {
            if (typeof VENYO_UI !== 'undefined' && VENYO_UI.ensureAlertStyles) {
                VENYO_UI.ensureAlertStyles();
            }
            Swal.fire({
                title: `<div class="swal-title-advanced">${message}</div>`,
                html: `
                    <div class="swal-content-advanced text-center">
                        <div class="handshake-loader-container" style="padding: 18px 0 6px;">
                            <div class="venyo-payment-loader"></div>
                            <p style="margin-top: 18px;">Please do not refresh or close this window.</p>
                            <div style="display: flex; align-items: center; justify-content: center; gap: 12px; margin-top: 12px; opacity: 0.65;">
                                <span style="font-size: 0.72rem; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase;">Secure SSL</span>
                            </div>
                        </div>
                    </div>
                `,
                allowOutsideClick: false,
                showConfirmButton: false,
                didOpen: () => {
                    Swal.showLoading();
                },
                customClass: {
                    popup: 'venyo-customer-modal venyo-loader-modal swal-popup-advanced'
                }
            });

            if (!$('#paymentLoaderStyles').length) {
                $('head').append(`
                    <style id="paymentLoaderStyles">
                        .venyo-payment-loader {
                            width: 60px;
                            height: 60px;
                            border: 4px solid rgba(95, 34, 101, 0.1);
                            border-top: 4px solid #5f2265;
                            border-radius: 50%;
                            margin: 0 auto;
                            animation: spin-premium 1s cubic-bezier(0.68, -0.55, 0.265, 1.55) infinite;
                        }
                        @keyframes spin-premium {
                            0% { transform: rotate(0deg); }
                            100% { transform: rotate(360deg); }
                        }
                    </style>
                `);
            }
        },

        renderMenuStructure: function() {
            const nav = $('#categoryNav');
            nav.empty();

            if (this.menu.length === 0) {
                $('#menuCategoriesContainer').html('<div class="empty-menu-state"><i class="fas fa-utensils"></i><h4>Menu Coming Soon</h4><p>This restaurant is preparing their menu</p></div>');
                return;
            }

            this.menu.forEach((cat) => {
                const active = cat.id === this.activeCategoryId ? 'active' : '';
                nav.append(`
                    <a href="javascript:void(0)" class="nav-item-advanced ${active}" onclick="VENYO_PREORDER.switchCategory('${cat.id}')">
                        <i class="fas fa-${cat.icon || 'utensils'}"></i>
                        ${cat.name_en}
                    </a>
                `);
            });
        },

        renderActiveCategory: function() {
            if (this.isRendering) return;
            this.isRendering = true;

            const container = $('#menuCategoriesContainer');
            const cat = this.menu.find(c => c.id == this.activeCategoryId);
            
            if (!cat) {
                this.isRendering = false;
                return;
            }

            const renderItems = () => {
                let itemsHtml = '';
                cat.items.forEach((item, index) => {
                    const cartItem = this.cart.find(c => c.id == item.id);
                    const qty = cartItem ? cartItem.quantity : 0;
                    const isReadOnly = this.reservation.status !== 'accepted';
                    
                    itemsHtml += `
                        <div class="menu-item-advanced ${qty > 0 ? 'selected' : ''}" data-id="${item.id}" style="animation-delay: ${index * 0.05}s">
                            <div class="item-image-container">
                                <img src="${item.image_url || '../assets/images/background/bg1.jpg'}" alt="${item.name_en}" onerror="this.src='../assets/images/background/bg1.jpg'">
                            </div>
                            <div class="item-content">
                                <h4 class="item-title">${item.name_en}</h4>
                                <p class="item-description-advanced">${item.description_en || 'Delicious item prepared with care'}</p>
                                <div class="item-footer-advanced">
                                    <span class="item-price-advanced">EGP ${parseFloat(item.price).toFixed(2)}</span>
                                    ${!isReadOnly ? `
                                        <div class="quantity-selector-advanced">
                                            <button class="qty-btn-advanced minus" onclick="VENYO_PREORDER.adjustQty('${item.id}', -1)">
                                                <i class="fas fa-minus"></i>
                                            </button>
                                            <span class="qty-display-advanced" id="qty-${item.id}">${qty}</span>
                                            <button class="qty-btn-advanced plus" onclick="VENYO_PREORDER.adjustQty('${item.id}', 1)">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        </div>
                                    ` : `
                                        <div class="read-only-state">
                                            <i class="fas fa-lock me-1"></i>
                                            <small>Locked</small>
                                        </div>
                                    `}
                                </div>
                            </div>
                        </div>
                    `;
                });

                container.html(`
                    <section class="category-section-active">
                        <div class="category-header-advanced">
                            <h2>${cat.name_en}</h2>
                            <p>${cat.items.length} delicious options available</p>
                        </div>
                        <div class="enhanced-menu-grid">
                            ${itemsHtml}
                        </div>
                    </section>
                `);

                // Add show class to trigger animations
                setTimeout(() => {
                    container.find('.menu-item-advanced').addClass('show');
                }, 50);
                
                this.isRendering = false;
            };

            this.showMenuSkeletons();
            setTimeout(() => { renderItems(); }, 400);
        },

        switchCategory: function(catId) {
            if (this.activeCategoryId == catId || this.isRendering) return;
            this.activeCategoryId = catId;
            
            $('.nav-item-advanced').removeClass('active');
            $(`.nav-item-advanced[onclick*="'${catId}'"]`).addClass('active');
            
            this.renderActiveCategory();
            
            // Scroll to top of category
            $('html, body').animate({
                scrollTop: $('#menuCategoriesContainer').offset().top - 100
            }, 300);
        },

        adjustQty: function(itemId, delta) {
            if (this.reservation.status !== 'accepted') return;

            let itemData = null;
            for (const cat of this.menu) {
                itemData = cat.items.find(i => i.id == itemId);
                if (itemData) break;
            }
            if (!itemData) return;

            const existingIndex = this.cart.findIndex(i => i.id == itemId);
            if (existingIndex > -1) {
                this.cart[existingIndex].quantity += delta;
                if (this.cart[existingIndex].quantity <= 0) this.cart.splice(existingIndex, 1);
            } else if (delta > 0) {
                this.cart.push({ 
                    id: itemData.id, 
                    name: itemData.name_en, 
                    price: parseFloat(itemData.price), 
                    quantity: 1,
                    special_instructions: ''
                });
            }

            this.updateItemUI(itemId);
            this.updateCartUI();
        },

        updateItemUI: function(itemId) {
            const cartItem = this.cart.find(c => c.id == itemId);
            const qty = cartItem ? cartItem.quantity : 0;
            const card = $(`.menu-item-advanced[data-id="${itemId}"]`);
            const qtyDisplay = $(`#qty-${itemId}`);
            
            if (qtyDisplay.length) {
                qtyDisplay.text(qty);
            }
            
            if (card.length) {
                if (qty > 0) {
                    card.addClass('selected');
                } else {
                    card.removeClass('selected');
                }
                
                // Add pulse animation
                card.addClass('pulse-glow');
                setTimeout(() => card.removeClass('pulse-glow'), 2000);
            }
        },

        updateCartUI: function() {
            const container = $('#cartItems');
            const cartBadge = $('#headerCartCount');
            const mobileBadge = $('#mobileCartCount');
            const subtotalEl = $('#subtotal');
            const grandTotalEl = $('#grandTotal');
            const submitBtn = $('#submitPreOrderBtn');

            if (this.cart.length === 0) {
                container.html(`
                    <div class="empty-cart-state">
                        <div class="empty-cart-icon">
                            <i class="fas fa-utensils"></i>
                        </div>
                        <h4>Your cart is empty</h4>
                        <p>Browse our menu and add delicious items to get started!</p>
                    </div>
                `);
                cartBadge.text('0');
                mobileBadge.text('0');
                subtotalEl.text('EGP 0.00');
                grandTotalEl.text('EGP 0.00');
                if (submitBtn.length) {
                    submitBtn.prop('disabled', true);
                }
                return;
            }

            container.empty();
            let total = 0;
            let count = 0;

            this.cart.forEach((item, index) => {
                const itemTotal = item.price * item.quantity;
                total += itemTotal; 
                count += item.quantity;
                const note = item.special_instructions || '';
                container.append(`
                    <div class="cart-item-advanced" style="animation-delay: ${index * 0.05}s" data-cart-index="${index}">
                        <div class="cart-item-info-advanced">
                            <h5>${item.name}</h5>
                            <p>EGP ${item.price.toFixed(2)} × ${item.quantity}</p>
                        </div>
                        <div class="cart-item-total-advanced">
                            EGP ${itemTotal.toFixed(2)}
                        </div>
                        <textarea class="cart-item-note" maxlength="255" rows="2"
                            placeholder="Special instructions (optional)"
                            data-cart-index="${index}">${this.escapeHtml(note)}</textarea>
                    </div>
                `);
            });

            container.find('.cart-item-note').off('input.specialInstr').on('input.specialInstr', (e) => {
                const idx = parseInt($(e.currentTarget).attr('data-cart-index'), 10);
                if (!isNaN(idx) && this.cart[idx]) {
                    this.cart[idx].special_instructions = String($(e.currentTarget).val() || '').slice(0, 255);
                }
            });

            cartBadge.text(count);
            mobileBadge.text(count);
            subtotalEl.text(`EGP ${total.toFixed(2)}`);
            grandTotalEl.text(`EGP ${total.toFixed(2)}`);
            if (submitBtn.length) {
                submitBtn.prop('disabled', false);
            }
            
            // Add animation to cart badge
            cartBadge.parent().addClass('pulse-glow');
            setTimeout(() => cartBadge.parent().removeClass('pulse-glow'), 1000);
        },

        submitOrder: function() {
            if (this.cart.length === 0) {
                VENYO_UI.showToast('Please add items to create a new order.', 'warning');
                return;
            }

            const total = this.cart.reduce((sum, item) => sum + (item.price * item.quantity), 0);
            const depositPercent = this.depositPercent;
            const online = total * depositPercent / 100;
            const onlineAmount = online.toFixed(2);
            const remainingAmount = (total - online).toFixed(2);
            
            // Close cart sidebar before showing modal (fixes z-index issue on mobile)
            if (window.innerWidth < 768) {
                this.toggleSidebarVisibility(false);
            }

            // FREE PERIOD: Different confirmation modal
            if (this.isFreePeriod) {
                Swal.fire({
                    title: '<div class="swal-title-advanced">Confirm Your Pre-Order</div>',
                    html: `
                        <div class="swal-content-advanced">
                            <div class="va-modal-hero">
                                <i class="fas fa-gift"></i>
                                <h4>Promotional period</h4>
                                <p>No upfront payment required</p>
                            </div>
                            <div class="payment-breakdown">
                                <div class="breakdown-row total-row">
                                    <span>Order total</span>
                                    <span class="amount">EGP ${total.toFixed(2)}</span>
                                </div>
                                <hr style="margin: 10px 0; border-color: rgba(95,34,101,0.15);">
                                <div class="breakdown-row remaining-row" style="background: #eaf7ef; padding: 10px 12px; border-radius: 10px;">
                                    <span><i class="fas fa-store me-2"></i>Pay at restaurant</span>
                                    <span class="amount" style="color: #1f8a4c;">EGP ${total.toFixed(2)}</span>
                                </div>
                            </div>
                            ${this.cartInstructionsSummaryHtml()}
                            
                            <div class="terms-policy-container">
                                <label style="display: flex !important; align-items: flex-start !important; gap: 10px; cursor: pointer;">
                                    <input type="checkbox" id="termsCheckbox" style="margin-top: 3px; width: 18px; height: 18px; accent-color: #5f2265; cursor: pointer;">
                                    <span>
                                        I agree to the <a href="terms.html" target="_blank">Terms &amp; Conditions</a>, including the <strong>Pre-order Deposit Policy</strong>, and the <a href="privacy.html" target="_blank">Privacy Policy</a>
                                    </span>
                                </label>
                            </div>
                        </div>
                    `,
                    width: '500px',
                    showCancelButton: true,
                    confirmButtonColor: '#1f8a4c',
                    cancelButtonColor: '#aaa',
                    confirmButtonText: '<i class="fas fa-check me-2"></i>Confirm pre-order',
                    cancelButtonText: 'Cancel',
                    customClass: { 
                        popup: 'venyo-customer-modal swal-popup-advanced',
                        confirmButton: 'swal-btn-advanced',
                        cancelButton: 'swal-btn-advanced swal-btn-cancel'
                    },
                    preConfirm: () => {
                        const checkbox = document.getElementById('termsCheckbox');
                        if (!checkbox.checked) {
                            Swal.showValidationMessage('Please agree to the Terms & Conditions to continue.');
                            return false;
                        }
                        return true;
                    }
                }).then((result) => {
                    if (result.isConfirmed) {
                        this.initiatePayment();
                    }
                });
                return;
            }
            
            // NORMAL FLOW: Payment required
            Swal.fire({
                title: '<div class="swal-title-advanced">Complete Your Pre-Order</div>',
                html: `
                    <div class="swal-content-advanced">
                        <div class="payment-breakdown">
                            <div class="breakdown-header">
                                <i class="fas fa-receipt me-2"></i>Payment breakdown
                            </div>
                            <div class="breakdown-row total-row">
                                <span>Order total</span>
                                <span class="amount">EGP ${total.toFixed(2)}</span>
                            </div>
                            <hr style="margin: 10px 0; border-color: rgba(95,34,101,0.15);">
                            <div class="breakdown-row online-row">
                                <span>Pay now (${depositPercent}%${this.depositStatusName ? ', your ' + this.escapeHtml(this.depositStatusName) + ' deposit' : ''})</span>
                                <span class="amount highlight">EGP ${onlineAmount}</span>
                            </div>
                            <div class="breakdown-row remaining-row">
                                <span>Pay at restaurant (${100 - depositPercent}%)</span>
                                <span class="amount">EGP ${remainingAmount}</span>
                            </div>
                        </div>
                        ${this.rewardsBlockHtml(total, online)}
                        ${this.cartInstructionsSummaryHtml()}
                        
                        <div class="terms-policy-container">
                            <label style="display: flex !important; align-items: flex-start !important; gap: 10px; cursor: pointer;">
                                <input type="checkbox" id="termsCheckbox" style="margin-top: 3px; width: 18px; height: 18px; accent-color: #5f2265; cursor: pointer;">
                                <span>
                                    I agree to the <a href="terms.html" target="_blank">Terms &amp; Conditions</a>, including the <strong>Pre-order Deposit Policy</strong>, and the <a href="privacy.html" target="_blank">Privacy Policy</a>
                                </span>
                            </label>
                        </div>
                    </div>
                `,
                width: '500px',
                showCancelButton: true,
                confirmButtonColor: '#5f2265',
                cancelButtonColor: '#aaa',
                confirmButtonText: 'Proceed to payment',
                cancelButtonText: 'Cancel',
                customClass: { 
                    popup: 'venyo-customer-modal swal-popup-advanced',
                    confirmButton: 'swal-btn-advanced',
                    cancelButton: 'swal-btn-advanced swal-btn-cancel'
                },
                didOpen: () => {
                    // Release D1: the "Pay now" amount follows the rewards the diner ticks.
                    const refresh = () => {
                        const q = this.rewardsQuote(total, online, $('#useVoucher').is(':checked'), $('#usePoints').is(':checked'));
                        const pay = Math.max(0, online - q.discount);
                        $('.swal2-popup .online-row .amount').text('EGP ' + pay.toFixed(2));
                        if (q.discount > 0) {
                            $('#rewardsLine').show();
                            $('#rewardsAmount').text('- EGP ' + q.discount.toFixed(2) + (q.points ? ' (' + q.points.toLocaleString('en-US') + ' points)' : ''));
                        } else {
                            $('#rewardsLine').hide();
                        }
                    };
                    $(document).off('change.vr').on('change.vr', '.vr-use', refresh);
                    refresh();
                },
                preConfirm: () => {
                    const checkbox = document.getElementById('termsCheckbox');
                    if (!checkbox.checked) {
                        Swal.showValidationMessage('Please agree to the Terms & Conditions to continue.');
                        return false;
                    }
                    return { useVoucher: $('#useVoucher').is(':checked'), usePoints: $('#usePoints').is(':checked') };
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    this.initiatePayment(result.value || {});
                }
            });
        },

        initiatePayment: function(rewardsChoice) {
            rewardsChoice = rewardsChoice || {};
            const data = { 
                items: this.cart.map(i => {
                    const note = (i.special_instructions || '').trim().slice(0, 255);
                    const row = {
                        menu_item_id: i.id,
                        quantity: i.quantity
                    };
                    if (note) row.special_instructions = note;
                    return row;
                }),
                refund_policy_accepted: true
            };
            // Release D1: Venyo Rewards chosen in the payment box
            if (rewardsChoice.usePoints) data.use_points = true;
            if (rewardsChoice.useVoucher) data.use_voucher = true;
            
            this.showPaymentHandshakeLoader('Securely Placing Your Order...');
            
            VENYO_API.post(`/customer/reservations/${this.reservationId}/pre-order`, data, true)
                .done((response) => {
                    Swal.close();
                    if (response.success) {
                        // FREE PERIOD: No iframe, order is already confirmed
                        if (response.data.free_period) {
                            this.cart = [];
                            this.updateCartUI();
                            
                            Swal.fire({
                                title: '<div class="swal-title-advanced">Pre-Order Confirmed</div>',
                                html: `
                                    <div class="swal-content-advanced text-center">
                                        <div class="va-status-orb is-success"><i class="fas fa-check"></i></div>
                                        <h4>Your order has been placed</h4>
                                        <p>${response.data.message || 'The restaurant has been notified. Pay the full amount when you arrive.'}</p>
                                        <div class="payment-breakdown" style="margin-top: 14px; text-align: left;">
                                            <div class="breakdown-row">
                                                <span><i class="fas fa-store me-2"></i>Pay at restaurant</span>
                                                <span class="amount highlight">EGP ${response.data.total.toFixed(2)}</span>
                                            </div>
                                        </div>
                                    </div>
                                `,
                                width: '480px',
                                confirmButtonText: 'Great, thanks',
                                confirmButtonColor: '#5f2265',
                                customClass: { 
                                    popup: 'venyo-customer-modal swal-popup-advanced success-glow',
                                    confirmButton: 'swal-btn-advanced'
                                }
                            }).then(() => {
                                // Reload to show updated orders
                                window.location.reload();
                            });
                            return;
                        }
                        
                        // Release D1: the rewards covered the whole deposit, nothing to pay online
                        if (response.data.covered_by_rewards) {
                            this.cart = [];
                            this.updateCartUI();
                            Swal.fire({
                                title: '<div class="swal-title-advanced">Pre-Order Confirmed</div>',
                                html: `<div class="swal-content-advanced text-center">
                                        <div class="va-status-orb is-success"><i class="fas fa-check"></i></div>
                                        <h4>Your Venyo Rewards covered the deposit</h4>
                                        <p>EGP ${parseFloat(response.data.rewards_discount || 0).toFixed(2)} from your rewards. Pay EGP ${parseFloat(response.data.remaining_amount || 0).toFixed(2)} at the restaurant.</p>
                                    </div>`,
                                width: '480px',
                                confirmButtonText: 'Great, thanks',
                                confirmButtonColor: '#5f2265',
                                customClass: { popup: 'venyo-customer-modal swal-popup-advanced success-glow', confirmButton: 'swal-btn-advanced' }
                            }).then(() => window.location.reload());
                            return;
                        }

                        // NORMAL FLOW: Open payment iframe
                        const iframeUrl = response.data.iframe_url;
                        const orderId = response.data.order_id;
                        const onlineAmount = response.data.online_amount;
                        const remainingAmount = response.data.remaining_amount;
                        
                        this.openPaymentModal(iframeUrl, orderId, onlineAmount, remainingAmount);
                    }
                })
                .fail((xhr) => {
                    Swal.close();
                    const errorMsg = xhr.responseJSON?.message || 'Error creating order.';
                    VENYO_UI.showToast(errorMsg, 'danger');
                });
        },

        openPaymentModal: function(iframeUrl, orderId, onlineAmount, remainingAmount) {
            // Create payment modal overlay
            const modalHtml = `
                <div class="preorder-payment-modal" id="preorderPaymentModal">
                    <div class="preorder-payment-backdrop"></div>
                    <div class="preorder-payment-container">
                        <div class="preorder-payment-header">
                            <div class="header-content">
                                <h3>Secure Payment</h3>
                            </div>
                            <button class="close-payment-btn" onclick="VENYO_PREORDER.closePaymentModal()">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                        <div class="preorder-payment-summary">
                            <div class="summary-item">
                                <span>Paying Now</span>
                                <span class="amount">EGP ${parseFloat(onlineAmount).toFixed(2)}</span>
                            </div>
                            <div class="summary-item remaining">
                                <span>Due at Restaurant</span>
                                <span class="amount">EGP ${parseFloat(remainingAmount).toFixed(2)}</span>
                            </div>
                        </div>
                        <div class="preorder-payment-iframe-container">
                            <div class="iframe-loader">
                                <div class="loader-spinner"></div>
                                <p>Loading secure payment...</p>
                            </div>
                            <iframe 
                                src="${iframeUrl}" 
                                id="preorderPaymentIframe"
                                frameborder="0"
                                onload="VENYO_PREORDER.onPaymentIframeLoad()"
                            ></iframe>
                        </div>
                    </div>
                </div>
            `;
            
            // Add styles if not already added
            if (!$('#preorderPaymentStyles').length) {
                const styles = `
                    <style id="preorderPaymentStyles">
                        .preorder-payment-modal {
                            position: fixed;
                            top: 0;
                            left: 0;
                            width: 100%;
                            height: 100%;
                            z-index: 9000;
                            display: flex;
                            align-items: center;
                            justify-content: center;
                        }
                        .preorder-payment-backdrop {
                            position: absolute;
                            top: 0;
                            left: 0;
                            width: 100%;
                            height: 100%;
                            background: rgba(0,0,0,0.8);
                            backdrop-filter: blur(5px);
                        }
                        .preorder-payment-container {
                            position: relative;
                            width: 95%;
                            max-width: 500px;
                            max-height: 90vh;
                            background: #fff;
                            border-radius: 16px;
                            overflow: hidden;
                            box-shadow: 0 25px 50px rgba(0,0,0,0.3);
                            animation: slideUp 0.3s ease;
                        }
                        @keyframes slideUp {
                            from { opacity: 0; transform: translateY(30px); }
                            to { opacity: 1; transform: translateY(0); }
                        }
                        .preorder-payment-header {
                            display: flex;
                            justify-content: space-between;
                            align-items: center;
                            padding: 16px 20px;
                            background: linear-gradient(135deg, #5f2265, #8b4190);
                            color: #fff;
                            position: relative;
                            z-index: 10;
                        }
                        .preorder-payment-header .header-content {
                            display: flex;
                            align-items: center;
                            gap: 12px;
                        }
                        .preorder-payment-header .payment-logo {
                            height: 28px;
                            filter: brightness(0) invert(1);
                        }
                        .preorder-payment-header h3 {
                            margin: 0;
                            font-size: 18px;
                            font-weight: 600;
                        }
                        .close-payment-btn {
                            background: rgba(255,255,255,0.2);
                            border: none;
                            width: 36px;
                            height: 36px;
                            border-radius: 50%;
                            color: #fff;
                            cursor: pointer;
                            transition: all 0.2s;
                        }
                        .close-payment-btn:hover {
                            background: rgba(255,255,255,0.3);
                        }
                        .preorder-payment-summary {
                            padding: 12px 20px;
                            background: #f8f9fa;
                            border-bottom: 1px solid #eee;
                            display: flex;
                            justify-content: space-between;
                        }
                        .preorder-payment-summary .summary-item {
                            display: flex;
                            flex-direction: column;
                            gap: 2px;
                        }
                        .preorder-payment-summary .summary-item span:first-child {
                            font-size: 12px;
                            color: #666;
                        }
                        .preorder-payment-summary .summary-item .amount {
                            font-size: 16px;
                            font-weight: 700;
                            color: #5f2265;
                        }
                        .preorder-payment-summary .summary-item.remaining .amount {
                            color: #28a745;
                        }
                        .preorder-payment-iframe-container {
                            position: relative;
                            height: 500px;
                        }
                        .preorder-payment-iframe-container iframe {
                            width: 100%;
                            height: 100%;
                            border: none;
                        }
                        .iframe-loader {
                            position: absolute;
                            top: 0;
                            left: 0;
                            width: 100%;
                            height: 100%;
                            background: #fff;
                            display: flex;
                            flex-direction: column;
                            align-items: center;
                            justify-content: center;
                            z-index: 5;
                            transition: opacity 0.4s ease;
                        }
                        .loader-spinner {
                            width: 50px;
                            height: 50px;
                            border: 3px solid rgba(95, 34, 101, 0.05);
                            border-top-color: #5f2265;
                            border-radius: 50%;
                            margin-bottom: 20px;
                            animation: spin-premium 1s cubic-bezier(0.68, -0.55, 0.265, 1.55) infinite;
                        }
                        .iframe-loader p {
                            font-size: 15px;
                            color: #5f2265;
                            font-weight: 600;
                            margin: 0;
                            letter-spacing: 0.5px;
                        }
                        .iframe-loaded .iframe-loader {
                            opacity: 0;
                            pointer-events: none;
                        }
                        
                        @media (max-width: 768px) {
                            .preorder-payment-container {
                                width: 100%;
                                max-width: none;
                                height: 100%;
                                max-height: none;
                                border-radius: 0;
                            }
                            .preorder-payment-iframe-container {
                                height: calc(100vh - 140px);
                            }
                        }
                    </style>
                `;
                $('head').append(styles);
            }
            
            $('body').append(modalHtml);
            $('body').css('overflow', 'hidden');
        },

        onPaymentIframeLoad: function() {
            $('#preorderPaymentModal .preorder-payment-iframe-container').addClass('iframe-loaded');
        },

        closePaymentModal: function() {
            Swal.fire({
                title: '<div class="swal-title-advanced">Cancel Payment?</div>',
                html: `
                    <div class="swal-content-advanced text-center">
                        <div class="va-status-orb is-warning"><i class="fas fa-exclamation"></i></div>
                        <h4>Leave payment for later?</h4>
                        <p>Your order was created but payment is still pending. You can finish paying later from your reservation history.</p>
                    </div>
                `,
                width: '480px',
                showCancelButton: true,
                confirmButtonColor: '#aaa',
                cancelButtonColor: '#5f2265',
                confirmButtonText: 'Yes, cancel',
                cancelButtonText: 'Continue payment',
                customClass: { 
                    popup: 'venyo-customer-modal swal-popup-advanced',
                    confirmButton: 'swal-btn-advanced swal-btn-cancel',
                    cancelButton: 'swal-btn-advanced'
                },
                reverseButtons: true
            }).then((result) => {
                if (result.isConfirmed) {
                    $('#preorderPaymentModal').remove();
                    $('body').css('overflow', '');
                    window.location.reload();
                }
            });
        }
    };

    window.VENYO_PREORDER = VENYO_PREORDER;
    VENYO_PREORDER.init();
    
    // Handle responsive behavior
    $(window).on('resize', _.debounce(() => {
        if (VENYO_PREORDER.previousOrders && VENYO_PREORDER.previousOrders.length > 3) {
            VENYO_PREORDER.handlePreviousOrdersLayout();
        }
        
        // Show/hide mobile FAB based on screen size
        if (window.innerWidth < 768) {
            $('#mobileCartBtn').show();
        } else {
            $('#mobileCartBtn').hide();
        }
    }, 250));
    
    // Initial check for mobile FAB
    if (window.innerWidth < 768) {
        $('#mobileCartBtn').show();
    }
});