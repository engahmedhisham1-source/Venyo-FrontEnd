$(document).ready(function() {
    // Load components
    VENYO_UI.loadComponent('#header-placeholder', '../shared/components/header.html');
    VENYO_UI.loadComponent('#footer-placeholder', '../shared/components/footer.html');

    const urlParams = new URLSearchParams(window.location.search);
    const reservationId = urlParams.get('reservation_id');

    if (!reservationId) {
        window.location.href = 'index.html';
        return;
    }

    const VENYO_RESERVATION_DETAILS = {
        id: reservationId,
        reviewData: null,
        wantsReview: urlParams.get('review') === '1',
        paymentStatus: urlParams.get('payment'),

        init: function() {
            if (typeof VENYO_UI !== 'undefined' && VENYO_UI.ensureAlertStyles) {
                VENYO_UI.ensureAlertStyles();
            }
            this.setupStarRating();

            // The review-request email links here with an ?auth= token. Redeem it
            // first so the page loads signed in and the guest never sees a login
            // screen; if there is no token this resolves immediately.
            VENYO_AUTH.signInFromEmailLink().always(() => {
                this.loadReservation();
                this.handlePaymentStatus();
            });
        },

        /**
         * Scroll to the review box when the guest arrived from the
         * "write your review" email.
         */
        focusReviewIfRequested: function() {
            if (!this.wantsReview) {
                return;
            }
            this.wantsReview = false;

            const $box = $('#reviewSection');
            if (!$box.length || !$box.is(':visible')) {
                return;
            }

            $('html, body').animate({ scrollTop: $box.offset().top - 90 }, 400);
        },

        loadReservation: function() {
            VENYO_API.get(`/customer/reservations/${this.id}`, null, true)
                .done((response) => {
                    if (response.success) {
                        this.reservationData = response.data; // Store for later access
                        this.render(response.data);
                        VENYO_UI.hideLoader();
                        
                        if (sessionStorage.getItem('reservation_just_completed')) {
                            VENYO_UI.showToast('Your table awaits. We can\'t wait to host you!', 'success');
                            sessionStorage.removeItem('reservation_just_completed');
                        }
                    }
                })
                .fail(() => {
                    VENYO_UI.showToast('Unable to retrieve details.', 'danger');
                    setTimeout(() => window.location.href = 'my-profile.html#dining-history', 3000);
                });
        },

        // Release D5 (G102): plain notice of the treat / badge perk waiting for this visit.
        renderTreatNotice: function(res) {
            const $box = $('#treatNotice');
            const $body = $('#treatNoticeBody');
            const hidden = ['canceled', 'cancelled', 'rejected', 'no_show'];
            const treat = res.treat_due || null;
            const perk = res.badge_perk || null;
            if (hidden.includes(res.status) || (!treat && !perk)) {
                $box.hide();
                $body.empty();
                return;
            }
            const esc = (v) => $('<div>').text(v == null ? '' : String(v)).html();
            let html = '';
            if (treat) html += `<div style="margin-bottom:6px;"><strong><i class="fas fa-gift" style="color:#b8860b;"></i> Treat due on this visit:</strong> ${esc(treat)}</div>`;
            if (perk) html += `<div style="margin-bottom:6px;"><strong><i class="fas fa-trophy" style="color:#5f2265;"></i> Badge perk:</strong> ${esc(perk)}</div>`;
            html += '<div style="font-size:13px;color:#777;">Show this to your host when you arrive.</div>';
            $body.html(html);
            $box.show();
        },

        render: function(res) {
            // Header Info
            $('#resName').text(res.restaurant.name_en);
            $('#resDate').text(res.formatted_date);
            $('#resTime').text(res.formatted_time);
            $('#resGuests').text(`${res.guests_count} People`);
            this.renderTreatNotice(res);
            this.renderTableDeposit(res);
            
            if (res.restaurant.cover_photo_url) {
                $('#resImage').attr('src', res.restaurant.cover_photo_url);
            }

            if (res.restaurant.dress_code) {
                $('#resDressCode').text(res.restaurant.dress_code);
                $('#dressCodeSpec').show();
            } else {
                $('#dressCodeSpec').hide();
            }

            // Status Logic & UI Feedback
            const $statusText = $('#statusText');
            const $statusIcon = $('#statusIcon');
            const $banner = $('#statusBanner');
            const $cancelBtn = $('#cancelBtn');
            const $infoBox = $('#statusInfoBox');

            $statusText.text(res.status.toUpperCase());
            
            // Remove previous status classes
            $banner.removeClass('status-hold status-pending status-accepted status-completed status-canceled');
            $infoBox.removeClass('status-accepted status-canceled');
            $banner.addClass(`status-${res.status}`);

            // Hide cancel button for completed/canceled
            if (['completed', 'canceled', 'no_show'].includes(res.status)) {
                $cancelBtn.hide();
            }

            if (res.status === 'pending') {
                $('#mainStatusTitle').text('Request Received');
                $('#mainStatusMessage').text("Our team is preparing your experience.");
                $('#statusInfoMessage').html('Your request is currently being reviewed by the restaurant. You\'ll be notified as soon as they confirm your table.');
                $statusIcon.attr('class', 'fas fa-hourglass-half');
            } else if (res.status === 'accepted') {
                $('#mainStatusTitle').text('Table Confirmed');
                $('#mainStatusMessage').text('Your experience is secured!');
                $('#statusInfoMessage').html('Your reservation is **confirmed**! We\'ve locked in your table. You can now explore the menu, pre-order your favorite dishes, and share your early thoughts below.');
                $statusIcon.attr('class', 'fas fa-circle-check');
                $infoBox.addClass('status-accepted');

                // Show Inline Review Section
                this.renderReviewSection(res);
            } else if (res.status === 'completed') {
                $('#mainStatusTitle').text('Memories Made');
                $('#mainStatusMessage').text('We hope you enjoyed every moment.');
                $('#statusInfoMessage').html('This dining experience is marked as **completed**. We would love to hear your thoughts on the service and food in the review section below!');
                $statusIcon.attr('class', 'fas fa-circle-check');
                
                // Show Inline Review Section
                this.renderReviewSection(res);
            } else if (res.status === 'hold') {
                $('#mainStatusTitle').text('Spot Reserved');
                $('#mainStatusMessage').text('Secure your table before the time runs out.');
                $('#statusInfoMessage').html('We are holding this spot just for you! Please complete the booking process to confirm your table and unlock pre-ordering.');
                $statusIcon.attr('class', 'fas fa-clock');
                $('#actionButtons').html(`
                    <button onclick="window.location.href='complete-reservation.html'" class="btn btn-primary btn-block py-3 mb-3" style="background: var(--venyo-gold); border: none; border-radius: 15px; font-weight: 800; color: #000;">
                        <i class="fas fa-arrow-right mr-2"></i> COMPLETE BOOKING
                    </button>
                `);
            } else if (res.status === 'canceled') {
                $('#mainStatusTitle').text('Experience Canceled');
                $('#mainStatusMessage').text('This reservation is no longer active.');
                $('#statusInfoMessage').html('This reservation has been **canceled**. You can easily book another table at your preferred restaurant from the home page.');
                $statusIcon.attr('class', 'fas fa-circle-xmark');
                $infoBox.addClass('status-canceled');
            } else if (res.status === 'no_show') {
                $('#mainStatusTitle').text('Reservation Missed');
                $('#mainStatusMessage').text('The restaurant marked this booking as not attended.');
                $('#statusInfoMessage').html('The restaurant recorded that this reservation was **not attended**. If you believe this is a mistake, please contact the restaurant directly. You can book another table any time from the home page.');
                $statusIcon.attr('class', 'fas fa-circle-xmark');
                $infoBox.addClass('status-canceled');
            }

            // User Info
            const user = JSON.parse(localStorage.getItem(VENYO_CONFIG.STORAGE_KEYS.CUSTOMER_DATA));
            if (user) {
                $('#userName').text(user.name);
                if (user.avatar_url) {
                    $('#userAvatar').attr('src', user.avatar_url).show();
                    $('#userAvatarIcon').hide();
                }
            }

            // Details
            $('#resOccasion').text(res.occasion || 'A special moment');
            $('#resDietary').text(res.dietary_preferences || 'No specific dietary needs.');
            $('#resAllergies').text(res.allergies || 'None specified.');
            $('#resSpecialRequest').text(res.special_request || 'No custom requests provided.');

            // Location & Contact
            $('#resAddress').text(res.restaurant.area?.name_en || 'Cairo, Egypt');
            $('#resPhone').text(res.restaurant.phone || 'Contact Private');

            // Action Links & Conditional Disabling
            if (res.restaurant.id) {
                const menuLink = $('#menuLink');
                const preorderBtn = $('#preorderBtn');
                
                // Explore menu & Pre-order must be disabled UNTIL reservation is accepted only
                if (res.status !== 'accepted') {
                    menuLink.addClass('disabled').attr('title', 'Pre-ordering is available once your reservation is confirmed').attr('href', 'javascript:void(0)');
                    preorderBtn.addClass('disabled').attr('title', 'Available after confirmation');
                } else {
                    menuLink.removeClass('disabled').removeAttr('title');
                    preorderBtn.removeClass('disabled').removeAttr('title');
                    // Point to the interactive pre-order page
                    menuLink.attr('href', `pre-order.html?reservation_id=${res.id}`).removeAttr('target');
                    preorderBtn.attr('href', `pre-order.html?reservation_id=${res.id}`);
                }

                // Directions Link
                if (res.restaurant.google_maps_link) {
                    $('#directionsLink').attr('href', res.restaurant.google_maps_link).removeClass('disabled');
                } else {
                    const fallbackMapsUrl = `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(res.restaurant.name_en)}`;
                    $('#directionsLink').attr('href', fallbackMapsUrl).removeClass('disabled');
                }
            }

            // Pre-order Section Visibility
            if (['pending', 'accepted'].includes(res.status)) {
                $('#preorderSection').fadeIn();
                
                // Display ORDERS list (not flat items)
                if (res.orders && res.orders.length > 0) {
                    $('#orderedItemsSection').fadeIn();
                    const list = $('#orderedItemsList');
                    list.empty();
                    
                    res.orders.forEach((order, index) => {
                        const statusClass = order.payment_status === 'paid' ? 'paid' : (order.payment_status === 'failed' ? 'failed' : 'pending');
                        const statusLabel = order.payment_status === 'paid' ? 'Paid' : (order.payment_status === 'failed' ? 'Payment Failed' : 'Pending Payment');
                        
                        let itemsHtml = '';
                        if (order.items && order.items.length > 0) {
                            order.items.forEach(item => {
                                itemsHtml += `
                                    <li class="order-item-row">
                                        <span><span class="order-item-qty">${item.quantity}x</span> ${item.menu_item?.name_en || item.name || 'Item'}</span>
                                        <span class="order-item-price">EGP ${parseFloat(item.total).toFixed(2)}</span>
                                    </li>
                                `;
                            });
                        }

                        // Deposit is configurable and can change over time, so read the
                        // split off this order's own amounts instead of assuming 70/30.
                        const orderTotal = parseFloat(order.total) || 0;
                        const onlinePct = orderTotal > 0 ? Math.round((parseFloat(order.online_amount) || 0) / orderTotal * 100) : 0;

                        list.append(`
                            <div class="order-detail-card">
                                <div class="order-detail-header">
                                    <div class="order-number-group">
                                        <h4>Order #${order.order_number || (index + 1)}</h4>
                                        <small>${order.formatted_date}</small>
                                    </div>
                                    <span class="status-badge ${statusClass}">${statusLabel}</span>
                                </div>
                                
                                <ul class="order-items-summary">
                                    ${itemsHtml}
                                </ul>

                                <div class="payment-breakdown-box">
                                    <div class="breakdown-line">
                                        <span class="label">Total Amount</span>
                                        <span class="value">EGP ${parseFloat(order.total).toFixed(2)}</span>
                                    </div>
                                    ${parseFloat(order.online_amount) > 0 ? `
                                        <div class="breakdown-line online-paid">
                                            <span class="label">Amount Paid Online (${onlinePct}%)</span>
                                            <span class="value">${order.payment_status === 'paid' ? '✔ Paid ' : ''}EGP ${parseFloat(order.online_amount).toFixed(2)}</span>
                                        </div>
                                        <div class="breakdown-line remaining">
                                            <span class="label">Remaining at Restaurant (${100 - onlinePct}%)</span>
                                            <span class="value">EGP ${parseFloat(order.remaining_amount).toFixed(2)}</span>
                                        </div>
                                    ` : `
                                        <div class="breakdown-line online-paid" style="opacity: 0.7;">
                                            <span class="label">Promotional Offer</span>
                                            <span class="value">0.00 EGP Paid Online</span>
                                        </div>
                                        <div class="breakdown-line remaining" style="background: rgba(40, 167, 69, 0.1); border-color: #28a745;">
                                            <span class="label" style="color: #1e7e34; font-weight: 700;">Pay at Restaurant (100%)</span>
                                            <span class="value" style="color: #1e7e34; font-weight: 800;">EGP ${parseFloat(order.remaining_amount).toFixed(2)}</span>
                                        </div>
                                    `}
                                    <div class="breakdown-line total-line">
                                        <span class="label">Grand Total</span>
                                        <span class="value">EGP ${parseFloat(order.total).toFixed(2)}</span>
                                    </div>
                                </div>
                            </div>
                        `);
                    });
                    
                    // Update CTA for adding more
                    $('#preorderCTATitle').html('<i class="fas fa-plus-circle" style="color: #5f2265;"></i> Add Another Pre-order');
                    $('#preorderCTAMessage').text('Want to add more items? Click the button below to create a new order.');
                }
            } else {
                $('#preorderSection').hide();
                $('#orderedItemsSection').hide();
            }
        },

        // Release E2: Paymob returns here with ?payment=success|failed after a
        // table-deposit payment (PaymentCallbackController). Mirror pre-order.js.
        handlePaymentStatus: function() {
            const payment = this.paymentStatus;
            if (!payment || !['success', 'failed'].includes(payment)) {
                return;
            }

            const removePaymentParam = () => {
                const url = new URL(window.location.href);
                url.searchParams.delete('payment');
                window.history.replaceState({}, document.title, url.toString());
            };

            if (payment === 'success') {
                Swal.fire({
                    title: '<div class="swal-title-advanced">Deposit Paid</div>',
                    html: `
                        <div class="swal-content-advanced text-center">
                            <div class="va-status-orb is-success"><i class="fas fa-check"></i></div>
                            <h4>Table deposit confirmed</h4>
                            <p>Your table deposit was paid successfully. Your table is secured — we can't wait to host you!</p>
                        </div>
                    `,
                    width: '480px',
                    confirmButtonText: 'Great, thanks',
                    confirmButtonColor: '#5f2265',
                    customClass: {
                        popup: 'venyo-customer-modal swal-popup-advanced success-glow',
                        confirmButton: 'swal-btn-advanced'
                    }
                }).then(removePaymentParam);
            } else {
                Swal.fire({
                    title: '<div class="swal-title-advanced">Payment Failed</div>',
                    html: `
                        <div class="swal-content-advanced text-center">
                            <div class="va-status-orb is-danger"><i class="fas fa-times"></i></div>
                            <h4>Deposit payment declined</h4>
                            <p>We could not process your table deposit payment. If this booking shows a deposit due, you can try paying again from this page.</p>
                        </div>
                    `,
                    width: '480px',
                    confirmButtonText: 'Try again later',
                    confirmButtonColor: '#5f2265',
                    customClass: {
                        popup: 'venyo-customer-modal swal-popup-advanced',
                        confirmButton: 'swal-btn-advanced'
                    }
                }).then(removePaymentParam);
            }
        },

        // Release E2 (G): table deposit box. Only rendered when the booking has
        // a deposit status; the Pay button appears only when the server says
        // table_deposit_payable (accepted, or hold at an auto-accept restaurant).
        renderTableDeposit: function(res) {
            const $box = $('#tableDepositSection');
            const $body = $('#tableDepositBody');
            const hidden = ['canceled', 'cancelled', 'rejected'];
            if (!res.table_deposit_status || hidden.includes(res.status)) {
                $box.hide();
                $body.empty();
                return;
            }

            const esc = (v) => $('<div>').text(v == null ? '' : String(v)).html();
            const amount = parseFloat(res.table_deposit_amount) || 0;
            const money = `EGP ${amount.toFixed(2)}`;
            const status = res.table_deposit_status;
            let html = '';

            if (status === 'pending') {
                html += `<div style="margin-bottom:6px;"><strong><i class="fas fa-wallet" style="color:#5f2265;"></i> Deposit due:</strong> ${money}</div>`;
                if (res.table_deposit_payable) {
                    html += '<div style="font-size:13px;color:#777;margin-bottom:12px;">Please pay this deposit to secure your table.</div>';
                    html += `<button type="button" id="payTableDepositBtn" onclick="VENYO_RESERVATION_DETAILS.payTableDeposit()" class="btn btn-primary btn-block py-2" style="background: var(--venyo-gold); border:none; border-radius:12px; font-weight:800; color:#000;"><i class="fas fa-lock mr-2"></i> Pay ${money}</button>`;
                } else {
                    html += '<div style="font-size:13px;color:#777;">This deposit will be available to pay once your reservation is confirmed.</div>';
                }
            } else if (status === 'paid') {
                const paidAt = res.table_deposit_paid_at ? new Date(res.table_deposit_paid_at).toLocaleString() : '';
                html += `<div style="margin-bottom:6px;"><strong><i class="fas fa-circle-check" style="color:#28a745;"></i> Deposit paid:</strong> ${money}</div>`;
                if (paidAt) html += `<div style="font-size:13px;color:#777;">Paid on ${esc(paidAt)}</div>`;
            } else if (status === 'waived_vip') {
                html += '<div><strong><i class="fas fa-crown" style="color:#b8860b;"></i> Deposit waived</strong> <span style="color:#777;">— as a VIP guest, no table deposit is required for this booking.</span></div>';
            } else if (status === 'replaced_by_preorder') {
                html += '<div><strong><i class="fas fa-circle-check" style="color:#28a745;"></i> Deposit covered</strong> <span style="color:#777;">— your paid pre-order covers this table deposit, nothing extra is due.</span></div>';
            } else if (status === 'failed') {
                html += '<div><strong><i class="fas fa-triangle-exclamation" style="color:#c62828;"></i> Deposit payment failed</strong> <span style="color:#777;">— please try paying again, or contact the restaurant.</span></div>';
            } else {
                html += `<div><strong>Table deposit:</strong> ${esc(status)}${amount > 0 ? ` (${money})` : ''}</div>`;
            }

            $body.html(html);
            $box.show();
        },

        // Release E2: ask the server for a Paymob iframe, then redirect there.
        // Paymob returns to this page with ?payment=success|failed (handled above).
        payTableDeposit: function() {
            const $btn = $('#payTableDepositBtn');
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin mr-2"></i> Preparing secure payment...');

            VENYO_API.post(`/customer/reservations/${this.id}/table-deposit/pay`, {}, true)
                .done((response) => {
                    if (response.success && response.data && response.data.iframe_url) {
                        window.location.href = response.data.iframe_url;
                    } else {
                        VENYO_UI.showToast('Unable to load payment. Please try again.', 'danger');
                        $btn.prop('disabled', false).html('<i class="fas fa-lock mr-2"></i> Pay table deposit');
                    }
                })
                .fail((xhr) => {
                    const errorMsg = xhr.responseJSON?.message || 'Failed to initiate payment.';
                    VENYO_UI.showToast(errorMsg, 'danger');
                    $btn.prop('disabled', false).html('<i class="fas fa-lock mr-2"></i> Pay table deposit');
                });
        },

        viewOrderDetails: function(orderId) {
            // Find the order in reservation data
            const res = this.reservationData;
            if (!res || !res.orders) return;
            
            const order = res.orders.find(o => o.id === orderId);
            if (!order) return;

            let itemsHtml = '<ul style="list-style: none; padding: 0; margin: 0;">';
            order.items.forEach(item => {
                itemsHtml += `<li style="display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid #f1f1f1;">
                    <span>${item.quantity}x ${item.name || 'Item'}</span>
                    <span style="color: #5f2265; font-weight: 600;">EGP ${item.total.toFixed(2)}</span>
                </li>`;
            });
            itemsHtml += '</ul>';

            Swal.fire({
                title: `<div class="swal-title-advanced">${order.order_number || 'Order details'}</div>`,
                html: `
                    <div class="swal-content-advanced">
                        <p class="order-date-swal">Placed on ${order.formatted_date}</p>
                        ${itemsHtml}
                        <div class="order-total-swal">
                            <span>Total</span>
                            <span>EGP ${parseFloat(order.total).toFixed(2)}</span>
                        </div>
                    </div>
                `,
                confirmButtonColor: '#5f2265',
                confirmButtonText: 'Close',
                customClass: {
                    popup: 'venyo-customer-modal premium-swal-popup',
                    confirmButton: 'premium-swal-btn swal-btn-advanced'
                }
            });
        },

        renderReviewSection: function(res) {
            $('#reviewSection').show();
            setTimeout(() => this.focusReviewIfRequested(), 350);
            if (!res.has_review) {
                $('#writeReviewBox').show();
                $('#viewReviewBox').hide();
            } else if (res.review) {
                this.reviewData = res.review;
                $('#writeReviewBox').hide();
                $('#viewReviewBox').show();
                
                let starsHtml = '';
                for (let i = 1; i <= 5; i++) {
                    starsHtml += `<i class="fas fa-star" style="color: #f1c40f;"></i>`;
                }
                $('#reviewStarsDisplay').html(starsHtml);
                $('#reviewQuote').text(res.review.comment);
                $('#reviewDate').text(new Date(res.review.created_at).toLocaleDateString());
            }
        },

        setupStarRating: function() {
            const stars = $('#starRatingDetails i');
            const input = $('#reviewRatingDetails');

            stars.on('mouseenter', function() {
                const val = $(this).data('value');
                stars.each(function() {
                    $(this).attr('class', $(this).data('value') <= val ? 'fas fa-star' : 'far fa-star');
                });
            });

            stars.on('mouseleave', function() {
                const currentVal = input.val();
                stars.each(function() {
                    $(this).attr('class', $(this).data('value') <= currentVal ? 'fas fa-star' : 'far fa-star');
                });
            });

            stars.on('click', function() {
                const val = $(this).data('value');
                input.val(val);
                stars.each(function() {
                    $(this).attr('class', $(this).data('value') <= val ? 'fas fa-star' : 'far fa-star');
                });
                $(this).parent().addClass('selected');
            });
        },

        submitReview: function() {
            const rating = $('#reviewRatingDetails').val();
            const comment = $('#reviewCommentDetails').val();
            const btn = $('#submitReviewBtnDetails');

            if (rating == 0) {
                VENYO_UI.showToast('Please select a star rating.', 'warning');
                return;
            }

            if (!comment || comment.length < 5) {
                VENYO_UI.showToast('Please share a brief comment about your experience.', 'warning');
                return;
            }

            const data = {
                reservation_id: this.id,
                rating: rating,
                comment: comment
            };

            VENYO_UI.setLoading(btn, true);

            VENYO_API.post('/customer/reviews', data, true)
                .done((response) => {
                    if (response.success) {
                        VENYO_UI.showToast('Your feedback has been shared. Thank you!', 'success');
                        
                        // Update UI inline (fancy display)
                        $('#writeReviewBox').fadeOut(300, () => {
                            let starsHtml = '';
                            for (let i = 1; i <= 5; i++) {
                                starsHtml += `<i class="fas fa-star" style="color: #f1c40f;"></i>`;
                            }
                            $('#reviewStarsDisplay').html(starsHtml);
                            $('#reviewQuote').text(comment);
                            $('#reviewDate').text('Just now');
                            $('#viewReviewBox').fadeIn(300);
                        });
                    }
                })
                .fail((xhr) => {
                    const message = xhr.responseJSON?.message || 'Unable to share review.';
                    VENYO_UI.showToast(message, 'danger');
                })
                .always(() => VENYO_UI.setLoading(btn, false));
        },

        cancel: function() {
            if (typeof VENYO_UI !== 'undefined' && VENYO_UI.ensureAlertStyles) {
                VENYO_UI.ensureAlertStyles();
            }
            Swal.fire({
                title: '<div class="swal-title-advanced">Cancel reservation?</div>',
                html: `
                    <div class="swal-content-advanced text-center">
                        <div class="va-status-orb is-warning"><i class="fa fa-exclamation"></i></div>
                        <h4>Are you sure you want to cancel?</h4>
                        <p>This will cancel your reservation at this restaurant. You will need to book again if you change your mind.</p>
                    </div>
                `,
                width: '560px',
                showCancelButton: true,
                focusCancel: true,
                confirmButtonColor: '#c62828',
                cancelButtonColor: '#5f2265',
                confirmButtonText: 'Yes, cancel reservation',
                cancelButtonText: 'Keep reservation',
                reverseButtons: true,
                customClass: {
                    popup: 'venyo-confirm-modal venyo-customer-modal',
                    confirmButton: 'swal-btn-advanced',
                    cancelButton: 'swal-btn-advanced'
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    VENYO_API.post(`/customer/reservations/${this.id}/cancel`, null, true)
                        .done(() => {
                            Swal.fire({
                                title: '<div class="swal-title-advanced">Reservation canceled</div>',
                                html: `
                                    <div class="swal-content-advanced text-center">
                                        <div class="va-status-orb is-success"><i class="fa fa-check"></i></div>
                                        <h4>You're all set</h4>
                                        <p>Your reservation was canceled successfully.</p>
                                    </div>
                                `,
                                width: '520px',
                                confirmButtonColor: '#5f2265',
                                confirmButtonText: 'OK',
                                customClass: {
                                    popup: 'venyo-confirm-modal venyo-customer-modal success-glow',
                                    confirmButton: 'swal-btn-advanced'
                                }
                            }).then(() => {
                                window.location.reload();
                            });
                        })
                        .fail(() => {
                            VENYO_UI.showToast('Cancellation not possible at this time.', 'danger');
                        });
                }
            });
        }
    };

    window.VENYO_RESERVATION_DETAILS = VENYO_RESERVATION_DETAILS;
    VENYO_RESERVATION_DETAILS.init();
});
