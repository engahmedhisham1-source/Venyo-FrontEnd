/**
 * Venyo Restaurant Reservations Management
 * Handles fetching, filtering, pagination, and status updates
 */

$(document).ready(function () {
    REST_AUTH.checkAccess();

    let currentPage = 1;
    let currentFilters = {};

    // Release 3: a link such as reservations.html?status=accepted (from the 12 AM report)
    // opens the list already filtered.
    const initialStatus = new URLSearchParams(window.location.search).get('status');
    if (initialStatus && /^[a-z_]+$/.test(initialStatus)) {
        currentFilters = { status: initialStatus };
        $('#filter-status').val(initialStatus);
    }

    /**
     * Sidebar toggle for mobile
     */
    function initSidebarToggle() {
        $('#sidebar-toggle').on('click', function () {
            $('#sidebar').toggleClass('open');
        });
    }

    // Initialize
    loadReservations();
    initFilters();
    initSidebarToggle();
    checkDirectLink();

    /**
     * Load reservations with filters and pagination
     */
    function loadReservations(page = 1) {
        currentPage = page;
        
        const params = {
            page: page,
            limit: 15,
            ...currentFilters
        };

        VENYO_API.get('/restaurant/reservations', params, true)
            .done(function (response) {
                if (response.success) {
                    renderReservations(response.data.data || response.data);
                    VENYO_UI.renderPagination(response, '#pagination-container', (p) => loadReservations(p));
                }
            })
            .fail(function () {
                $('#reservations-table-body').html('<tr><td colspan="8" class="empty-state">Failed to load reservations</td></tr>');
            })
            .always(function() {
                VENYO_UI.setLoading($('#btn-apply-filters'), false);
                VENYO_UI.setLoading($('#btn-clear-filters'), false);
            });
    }

    /**
     * Render reservations in table
     */
    function renderReservations(reservations) {
        const $tbody = $('#reservations-table-body');
        $tbody.empty();

        if (!reservations || !reservations.length) {
            $tbody.html('<tr><td colspan="8" class="empty-state"><i class="fa fa-calendar-o"></i> No reservations found</td></tr>');
            return;
        }

        reservations.forEach(res => {
            const date = new Date(res.reservation_date).toLocaleDateString('en-US', { 
                month: 'short', day: 'numeric', year: 'numeric' 
            });

            const preorderCell = res.has_preorder
                ? `<button class="btn-filter mini btn-view-preorder" data-id="${res.id}" title="View pre-order details">
                        <i class="fa fa-cutlery"></i> View
                   </button>`
                : `<span class="text-muted" style="font-size:0.85rem;">No pre-orders</span>`;
            
            $tbody.append(`
                <tr data-id="${res.id}">
                    <td>
                        <div class="guest-info">
                            <span class="guest-name">${res.user?.name || 'Guest'}${res.badge ? ` <span title="${res.badge === 'vip' ? 'VIP: 5 or more visits' : 'Regular: 3 or 4 visits'} at your restaurant" style="display:inline-block;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:700;background:linear-gradient(135deg,#f6e08a,#d4af37);color:#4a3500;vertical-align:middle;"><i class="fa fa-star"></i> ${res.badge === 'vip' ? 'VIP' : 'Regular'}</span>` : ''}${venyoBadgeChip(res.venyo_badge)}${treatChip(res)}</span>
                            <span class="guest-email">${res.user?.phone || ''}</span>
                            ${res.campaign ? `<span title="${escHtml(res.campaign.campaign || '')} (${escHtml(res.campaign.period || '')}). Give this offer only when this tag shows." style="display:inline-block;margin-top:4px;padding:3px 9px;border-radius:8px;font-size:11px;font-weight:700;background:rgba(95,34,101,.1);color:#5f2265;"><i class="fa fa-tag"></i> Offer: ${escHtml(res.campaign.offer || '')}</span>` : ''}
                        </div>
                    </td>
                    <td>${date}</td>
                    <td>${res.reservation_time}</td>
                    <td>${res.guests_count}</td>
                    <td><span class="status-badge ${res.status}">${String(res.status).replace('_', ' ')}</span></td>
                    <td>${preorderCell}</td>
                    <td>
                        <button class="btn-filter mini btn-view-details" data-id="${res.id}">
                            <i class="fa fa-eye"></i> View
                        </button>
                    </td>
                    <td class="actions-cell">
                        ${renderActions(res)}
                    </td>
                </tr>
            `);
        });
    }

    /**
     * True when the reservation date + time is already in the past (browser clock).
     */
    function isPastReservationTime(res, minutesAfter) {
        const day = String(res.reservation_date || '').substring(0, 10);
        const time = String(res.reservation_time || '').substring(0, 5);
        const when = new Date(`${day}T${time}:00`);
        const extra = (minutesAfter || 0) * 60000;
        return !isNaN(when.getTime()) && when.getTime() + extra <= Date.now();
    }

    // Release D3: "Guest cancelled" appears only 1.5 hours after the booking time (the engine enforces it too).
    const GUEST_CANCEL_AFTER_MINUTES = 90;

    /**
     * Render action buttons based on current status
     */
    function renderActions(res) {
        const actions = [];
        
        if (res.status === 'pending') {
            actions.push(`<button class="action-btn accept" data-action="accepted" data-id="${res.id}" title="Accept"><i class="fa fa-check"></i></button>`);
            actions.push(`<button class="action-btn reject" data-action="rejected" data-id="${res.id}" title="Reject"><i class="fa fa-times"></i></button>`);
        }
        
        if (res.status === 'accepted') {
            // Complete: only offered once the reservation time has come (the engine enforces it too; Release C4, E85)
            if (isPastReservationTime(res)) {
                actions.push(`<button class="action-btn complete" data-action="completed" data-id="${res.id}" title="Mark Complete"><i class="fa fa-check-circle"></i></button>`);
            }
            // Decision B191: No-show is allowed at any time while accepted (before or after the reservation time)
            actions.push(`<button class="action-btn noshow" data-action="no_show" data-id="${res.id}" title="Mark No-show"><i class="fa fa-user-times"></i></button>`);
            if (isPastReservationTime(res, GUEST_CANCEL_AFTER_MINUTES)) {
                actions.push(`<button class="action-btn cancel" data-action="canceled" data-id="${res.id}" title="Guest cancelled"><i class="fa fa-ban"></i></button>`);
            }
        }

        if (!actions.length) {
            return '<span class="text-muted">--</span>';
        }

        return actions.join('');
    }

    /**
     * Render pagination controls
     */
    /**
     * Local pagination removed in favor of global VENYO_UI.renderPagination
     */

    /**
     * Initialize filter handlers
     */
    function initFilters() {
        $('#btn-apply-filters').on('click', function () {
            const $btn = $(this);
            VENYO_UI.setLoading($btn, true);
            
            currentFilters = {
                status: $('#filter-status').val(),
                date: $('#filter-date').val()
            };
            
            loadReservations(1);
            // We'll clear the loading state in renderReservations or loadReservations
        });

        $('#btn-clear-filters').on('click', function () {
            const $btn = $(this);
            VENYO_UI.setLoading($btn, true);
            
            $('#filter-status').val('');
            $('#filter-date').val('');
            currentFilters = {};
            loadReservations(1);
        });
    }

    /**
     * Handle status update actions
     */
    $(document).on('click', '.action-btn, .close-res-btn', function () {
        const $btn = $(this);
        const id = $btn.data('id');
        const action = $btn.data('action');
        
        const actionLabels = {
            accepted: { title: 'Accept this reservation?', text: 'Do you want to accept this reservation?' },
            rejected: { title: 'Reject this reservation?', text: 'Do you want to reject this reservation?' },
            completed: { title: 'Mark as completed?', text: 'Confirm that this guest came and the reservation is finished.' },
            canceled: { title: 'Mark as cancelled by the guest?', text: 'Use this only if the guest told you they are not coming. The booking is saved as cancelled by the guest, and we e-mail the guest so they know.' },
            no_show: { title: 'Mark as no-show?', text: 'Confirm that this guest did not come.' }
        };
        const label = actionLabels[action] || { title: 'Are you sure?', text: 'Do you want to continue?' };

        Swal.fire({
            title: label.title,
            text: label.text,
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: action === 'canceled' || action === 'rejected' ? '#dc3545' : '#5f2265',
            confirmButtonText: 'Yes, proceed',
            cancelButtonText: 'Cancel',
            customClass: { popup: 'venyo-premium-modal' }
        }).then((result) => {
            if (result.isConfirmed) {
                VENYO_UI.setLoading($btn, true);
                updateReservationStatus(id, action, $btn);
            }
        });
    });

    /**
     * API call to update reservation status
     */
    function updateReservationStatus(id, status, $btn) {
        VENYO_API.put(`/restaurant/reservations/${id}/status`, { status: status }, true)
            .done(function (response) {
                if (response.success) {
                    VENYO_UI.showToast(`Reservation marked as ${String(status).replace('_', ' ')}`, 'success');
                    $('#details-modal').fadeOut(150);
                    loadReservations(currentPage);
                }
            })
            .fail(function (xhr) {
                const msg = xhr.responseJSON?.message || 'Failed to update reservation';
                VENYO_UI.showToast(msg, 'danger');
            })
            .always(function() {
                if ($btn) VENYO_UI.setLoading($btn, false);
            });
    }

    /**
     * Pagination handled by VENYO_UI.renderPagination callback
     */

    /**
     * Handle "View Details" click
     */
    $(document).on('click', '.btn-view-details', function() {
        const $btn = $(this);
        const id = $btn.data('id');
        VENYO_UI.setLoading($btn, true);
        showReservationDetails(id, $btn);
    });

    /**
     * Handle dedicated Pre-order column popup
     */
    $(document).on('click', '.btn-view-preorder', function() {
        const $btn = $(this);
        const id = $btn.data('id');
        VENYO_UI.setLoading($btn, true);
        showPreOrderDetails(id, $btn);
    });

    /**
     * Modal closing handlers
     */
    $('#details-modal-close, #btn-close-details').on('click', function() {
        $('#details-modal').fadeOut(200);
    });

    $('#details-modal').on('click', function(e) {
        if (e.target === this) $('#details-modal').fadeOut(200);
    });

    $('#preorder-modal-close, #btn-close-preorder').on('click', function() {
        $('#preorder-modal').fadeOut(200);
    });

    $('#preorder-modal').on('click', function(e) {
        if (e.target === this) $('#preorder-modal').fadeOut(200);
    });

    /**
     * Fetch and show reservation details
     */
    function showReservationDetails(id, $btn) {
        const $content = $('#reservation-details-content');
        $content.html('<div class="loading-skeleton">Fetching complete details...</div>');
        $('#details-modal').fadeIn(200);

        VENYO_API.get(`/restaurant/reservations/${id}`, null, true)
            .done(function(response) {
                if (response.success) {
                    renderFullDetails(response.data);
                }
            })
            .fail(function() {
                $content.html('<div class="empty-state text-danger">Failed to load details. Please try again.</div>');
            })
            .always(function() {
                if ($btn) VENYO_UI.setLoading($btn, false);
            });
    }

    /**
     * Fetch and show dedicated pre-order finance modal
     */
    function showPreOrderDetails(id, $btn) {
        const $content = $('#preorder-modal-content');
        $content.html('<div class="loading-skeleton">Fetching pre-order details...</div>');
        $('#preorder-modal').fadeIn(200);

        VENYO_API.get(`/restaurant/reservations/${id}`, null, true)
            .done(function(response) {
                if (response.success) {
                    renderPreOrderModal(response.data);
                }
            })
            .fail(function() {
                $content.html('<div class="po-empty text-danger">Failed to load pre-order details.</div>');
            })
            .always(function() {
                if ($btn) VENYO_UI.setLoading($btn, false);
            });
    }

    // Release D1: the diner's Venyo badge, shown to every host (Explorer silver, Gold gold, Platinum purple).
    function venyoBadgeChip(badge) {
        if (!badge) return '';
        const styles = {
            explorer: 'background:linear-gradient(135deg,#f4f4f6,#c9ccd3,#f4f4f6);color:#3a3d44;',
            gold: 'background:linear-gradient(135deg,#B8922A,#F3DE8A,#C9A227);color:#1D1428;',
            platinum: 'background:linear-gradient(135deg,#4E1877,#8A4BC0);color:#fff;'
        };
        const names = { explorer: 'Explorer', gold: 'Gold', platinum: 'Platinum' };
        return ` <span title="Venyo ${names[badge] || badge} badge" style="display:inline-block;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:700;vertical-align:middle;${styles[badge] || ''}"><i class="fa fa-trophy"></i> ${names[badge] || badge}</span>`;
    }

    // Release D2: a reminder to the host that a treat is due on this visit (ladder or badge perk).
    function treatChip(res) {
        const text = [res.treat_due, res.badge_perk].filter(Boolean).join(' | ');
        if (!text) return '';
        return ` <span title="${escHtml(text)}" style="display:inline-block;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:700;vertical-align:middle;background:#e7f6ec;color:#1c7c3a;"><i class="fa fa-gift"></i> Treat due</span>`;
    }

    function escHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function money(n) {
        return parseFloat(n || 0).toFixed(2);
    }

    /**
     * Powerful dedicated pre-order modal
     */
    function renderPreOrderModal(res) {
        const user = res.user || {};
        const orders = res.orders || [];
        const dateStr = new Date(res.reservation_date).toLocaleDateString('en-GB', {
            weekday: 'short', day: 'numeric', month: 'short', year: 'numeric'
        });

        $('#preorder-modal-title').text(user.name ? `Pre-order — ${user.name}` : 'Pre-order details');
        $('#preorder-modal-subtitle').text(`${dateStr} · ${res.reservation_time || ''} · ${res.guests_count || 0} guests · ${res.status || ''}`);

        if (!orders.length) {
            $('#preorder-modal-content').html('<div class="po-empty"><i class="fa fa-cutlery fa-2x"></i><p>No pre-orders for this reservation.</p></div>');
            return;
        }

        let totalPaid = 0;
        let totalPending = 0;
        let paidOnline = 0;
        let paidRemaining = 0;
        let totalCommission = 0;
        let totalShare = 0;

        const orderCards = orders.map((order, index) => {
            const isPaid = order.payment_status === 'paid';
            const orderTotal = parseFloat(order.total || 0);
            const orderOnline = parseFloat(order.online_amount || 0);
            const orderRemaining = parseFloat(order.remaining_amount || 0);
            const orderShare = parseFloat(order.restaurant_share || 0);
            const orderCommission = parseFloat(order.venyo_commission || 0);
            const onlinePct = orderTotal > 0 ? Math.round(orderOnline / orderTotal * 100) : 0;

            if (isPaid) {
                totalPaid += orderTotal;
                paidOnline += orderOnline;
                paidRemaining += orderRemaining;
                totalCommission += orderCommission;
                totalShare += orderShare;
            } else {
                totalPending += orderTotal;
            }

            const itemsHtml = (order.items || []).map(item => {
                const name = item.menu_item?.name_en || item.name || 'Item';
                const sub = item.quantity * item.price;
                const note = item.special_instructions
                    ? `<div class="po-item-note"><i class="fa fa-sticky-note-o"></i> ${escHtml(item.special_instructions)}</div>`
                    : '';
                return `
                    <div class="po-item">
                        <div>
                            <div class="po-item-name">${escHtml(name)}</div>
                            <div class="po-item-meta">${item.quantity} × ${money(item.price)} EGP</div>
                            ${note}
                        </div>
                        <div class="po-item-price">${money(sub)} EGP</div>
                    </div>
                `;
            }).join('');

            return `
                <div class="po-order-card ${isPaid ? '' : 'is-pending'}">
                    <div class="po-order-head">
                        <div>
                            <span class="order-id">Order #${escHtml(order.order_number || (index + 1))}</span>
                            <span class="status-badge ${isPaid ? 'paid' : 'pending'}" style="margin-left:8px;${isPaid ? 'background:#28a745;' : 'background:#ffc107;color:#000;'}">
                                ${isPaid ? 'Paid' : 'Payment Pending'}
                            </span>
                        </div>
                        <span style="font-size:0.85rem;color:#666;">${escHtml(order.formatted_date || '')}</span>
                    </div>
                    <div class="po-order-body">${itemsHtml || '<div class="po-empty">No items</div>'}</div>
                    <div class="po-order-foot">
                        <div style="font-weight:800;color:#5f2265;margin-bottom:8px;">Order total: ${money(orderTotal)} EGP</div>
                        <div class="po-split-row">
                            ${orderOnline > 0 ? `
                                <span>Online (${onlinePct}%${order.deposit_status_name ? ', ' + escHtml(order.deposit_status_name) + ' deposit' : ''}): <strong>${money(orderOnline)} EGP</strong></span>
                                <span>Due at restaurant (${100 - onlinePct}%): <strong>${money(orderRemaining)} EGP</strong></span>
                                <span>Venyo fee: <strong>${money(orderCommission)} EGP</strong></span>
                                <span>Your share (from deposit): <strong>${money(orderShare)} EGP</strong></span>
                            ` : `
                                <span>Promotional / free pre-order — collect <strong>${money(orderRemaining)} EGP</strong> at restaurant</span>
                            `}
                        </div>
                        ${!isPaid && orderOnline > 0 ? '<div class="po-warn"><i class="fa fa-exclamation-triangle"></i> Do not prepare until payment is confirmed.</div>' : ''}
                    </div>
                </div>
            `;
        }).join('');

        const html = `
            <div class="po-context-bar">
                <div class="po-context-chip"><span class="lbl">Guest</span><span class="val">${escHtml(user.name || 'Guest')}</span></div>
                <div class="po-context-chip"><span class="lbl">Phone</span><span class="val">${escHtml(user.phone || '—')}</span></div>
                <div class="po-context-chip"><span class="lbl">When</span><span class="val">${escHtml(dateStr)} · ${escHtml(res.reservation_time || '')}</span></div>
                <div class="po-context-chip"><span class="lbl">Party</span><span class="val">${res.guests_count || 0} guests</span></div>
            </div>

            ${orderCards}

            <div class="po-finance-panel">
                <h5>Confirmed financials (paid orders)</h5>
                <div class="po-finance-grid">
                    <div class="po-finance-cell">
                        <div class="lbl">Paid online</div>
                        <div class="val">${money(paidOnline)} EGP</div>
                    </div>
                    <div class="po-finance-cell">
                        <div class="lbl">Collect at restaurant</div>
                        <div class="val" style="color:#69f0ae;">${money(paidRemaining)} EGP</div>
                    </div>
                    <div class="po-finance-cell">
                        <div class="lbl">Venyo fee (7.5% of paid totals)</div>
                        <div class="val">${money(totalCommission || totalPaid * 0.075)} EGP</div>
                    </div>
                    <div class="po-finance-cell">
                        <div class="lbl">Your share (from deposits)</div>
                        <div class="val">${money(totalShare)} EGP</div>
                    </div>
                    <div class="po-finance-cell span-2">
                        <div class="lbl">Pending online payments (not confirmed yet)</div>
                        <div class="val">${money(totalPending)} EGP</div>
                    </div>
                </div>
            </div>
        `;

        $('#preorder-modal-content').html(html);
    }

    /**
     * Render full reservation details in modal
     */
    function renderFullDetails(res) {
        const $content = $('#reservation-details-content');
        const user = res.user || {};
        
        // Format Date/Time
        const dateStr = new Date(res.reservation_date).toLocaleDateString('en-GB', {
            weekday: 'long', day: 'numeric', month: 'long', year: 'numeric'
        });

        const orderCount = (res.orders || []).length;

        $content.html(`
            <div class="details-grid">
                <div class="details-section">
                    <h4><i class="fa fa-user"></i> Guest Information</h4>
                    <div class="info-row">
                        <span class="label">Name:</span>
                        <span class="value">${user.name || 'N/A'}</span>
                    </div>
                    <div class="info-row">
                        <span class="label">Phone:</span>
                        <span class="value">${user.phone || 'N/A'}</span>
                    </div>
                    <div class="info-row">
                        <span class="label">Visit Frequency:</span>
                        <span class="value">${res.visit_frequency === 'returning' ? 'Returning Visitor' : (res.visit_frequency === 'first_time' ? 'First Time Visit' : 'N/A')}</span>
                    </div>
                    ${res.favorite_table ? `
                    <div class="info-row">
                        <span class="label">Favorite Table:</span>
                        <span class="value">${res.favorite_table}</span>
                    </div>` : ''}
                    ${res.instagram_handle ? `
                    <div class="info-row">
                        <span class="label">Instagram:</span>
                        <span class="value">@${res.instagram_handle}</span>
                    </div>` : ''}
                </div>

                <div class="details-section">
                    <h4><i class="fa fa-calendar"></i> Reservation Info</h4>
                    <div class="info-row">
                        <span class="label">Scheduled:</span>
                        <span class="value">${dateStr} at ${res.reservation_time}</span>
                    </div>
                    <div class="info-row">
                        <span class="label">Party Size:</span>
                        <span class="value">${res.guests_count} People</span>
                    </div>
                    <div class="info-row">
                        <span class="label">Occasion:</span>
                        <span class="value">${res.occasion || 'General Dining'}</span>
                    </div>
                    ${res.badge ? `<div class="info-row"><span class="label">Guest level:</span><span class="value"><strong style="color:#8a6410;"><i class="fa fa-star"></i> ${res.badge === 'vip' ? 'VIP (5 or more visits)' : 'Regular (3 or 4 visits)'}</strong></span></div>` : ''}
                    ${res.treat_due ? `<div class="info-row"><span class="label">Treat due:</span><span class="value"><strong style="color:#1c7c3a;"><i class="fa fa-gift"></i> ${escHtml(res.treat_due)}</strong></span></div>` : ''}
                    ${res.badge_perk ? `<div class="info-row"><span class="label">Badge perk:</span><span class="value"><strong style="color:#5f2265;"><i class="fa fa-trophy"></i> ${escHtml(res.badge_perk)}</strong></span></div>` : ''}
                    ${res.venyo_badge ? `<div class="info-row"><span class="label">Venyo badge:</span><span class="value">${venyoBadgeChip(res.venyo_badge)} <span style="color:#666;font-size:12px;">(completed Venyo bookings at any restaurant, last 12 months)</span></span></div>` : ''}
                    ${res.campaign ? `<div class="info-row"><span class="label">Campaign offer:</span><span class="value"><strong style="color:#5f2265;"><i class="fa fa-tag"></i> ${escHtml(res.campaign.offer || '')}</strong><br><small>Campaign: ${escHtml(res.campaign.campaign || '')} &middot; ${escHtml(res.campaign.period || '')}<br>${(res.campaign.terms || []).map(escHtml).join(' &middot; ')}</small></span></div>` : ''}
                    <div class="info-row">
                        <span class="label">Status:</span>
                        <span class="value"><span class="status-badge ${res.status}">${res.status}</span></span>
                    </div>
                </div>

                <div class="details-section full-width">
                    <h4><i class="fa fa-commenting"></i> Special Requests & Preferences</h4>
                    <div class="bubble-info">
                        <strong>Dietary Prefs:</strong>
                        <p>${res.dietary_preferences || 'None specified'}</p>
                    </div>
                    <div class="bubble-info" ${res.allergies ? 'style="border-left:3px solid #e67e22;"' : ''}>
                        <strong>${res.allergies ? '⚠️ ' : ''}Allergies:</strong>
                        <p>${res.allergies || 'None specified'}</p>
                    </div>
                    <div class="bubble-info">
                        <strong>Special Request:</strong>
                        <p>${res.special_request || 'No special requests'}</p>
                    </div>
                </div>

                ${res.status === 'accepted' ? `
                <div class="details-section full-width">
                    <h4><i class="fa fa-flag-checkered"></i> Close this reservation</h4>
                    <p style="margin-bottom:12px;color:#666;">What happened with this booking? Closing it keeps your numbers correct and gives the guest credit for the visit.</p>
                    <div class="close-res-actions">
                        ${isPastReservationTime(res) ? `<button type="button" class="close-res-btn complete" data-action="completed" data-id="${res.id}"><i class="fa fa-check-circle"></i> Complete</button>` : `<span style="color:#666;align-self:center;">Complete appears when the reservation time comes.</span>`}
                        <button type="button" class="close-res-btn noshow" data-action="no_show" data-id="${res.id}"><i class="fa fa-user-times"></i> No-show</button>
                        ${!isPastReservationTime(res, GUEST_CANCEL_AFTER_MINUTES) ? `<span style="color:#666;align-self:center;">"Guest cancelled" appears 1.5 hours after the reservation time.</span>` : ''}
                        ${isPastReservationTime(res, GUEST_CANCEL_AFTER_MINUTES) ? `<button type="button" class="close-res-btn cancel" data-action="canceled" data-id="${res.id}"><i class="fa fa-ban"></i> Guest cancelled</button>` : ''}
                    </div>
                </div>` : ''}

                <div class="details-section full-width">
                    <h4><i class="fa fa-shopping-basket"></i> Pre-ordered Items</h4>
                    ${orderCount
                        ? `<p style="margin-bottom:12px;color:#666;">This reservation has <strong>${orderCount}</strong> pre-order(s). Open the dedicated panel for items, notes, and full finances.</p>
                           <button type="button" class="btn-filter mini btn-view-preorder" data-id="${res.id}"><i class="fa fa-cutlery"></i> Open Pre-order Panel</button>`
                        : '<div class="empty-state mini">No items pre-ordered</div>'}
                </div>
            </div>
        `);
    }

    /**
     * Sidebar toggle for mobile
     */
    function initSidebarToggle() {
        $('#sidebar-toggle').on('click', function () {
            $('#sidebar').toggleClass('open');
        });
    }

    /**
     * Check for direct reservation ID in URL
     */
    function checkDirectLink() {
        const urlParams = new URLSearchParams(window.location.search);
        const resId = urlParams.get('id');
        if (resId) {
            console.log('Direct link detected for reservation:', resId);
            showReservationDetails(resId);
        }
    }
});
