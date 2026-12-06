/**
 * Venyo Restaurant Notifications
 * Handles fetching, displaying, and managing notifications.
 */

$(document).ready(function () {
    // Ensure user is authenticated
    REST_AUTH.checkAccess();

    let allNotifications = [];
    let currentFilter = 'all';

    // Initial load
    loadNotifications();
    initSidebarToggle();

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

    // Mark all as read
    $('#btn-mark-all-read').on('click', function () {
        VENYO_API.put('/restaurant/notifications/read-all', null, true)
            .done(function (res) {
                if (res.success) {
                    $('.premium-feed-item').removeClass('unread');
                    
                    // Update local state array
                    allNotifications.forEach(n => {
                        if (!n.read_at) n.read_at = new Date().toISOString();
                    });
                    
                    $('#unread-total').text('0 Unread');
                    if (typeof PUSHER_NOTIFICATIONS !== 'undefined') {
                        PUSHER_NOTIFICATIONS.updateNotificationBadge(0, false);
                    }
                }
            });
    });

    // Filter handlers
    $('.filter-btn').on('click', function () {
        $('.filter-btn').removeClass('active');
        $(this).addClass('active');
        currentFilter = $(this).data('filter');
        renderNotifications();
    });

    function loadNotifications() {
        VENYO_API.get('/restaurant/notifications', null, true)
            .done(function (response) {
                if (response.success) {
                    allNotifications = response.data;
                    renderNotifications();
                    updateUnreadTotal();
                }
            })
            .fail(function () {
                $('#notifications-container').html('<div class="empty-state p-5 text-center"><i class="fa fa-exclamation-triangle fa-2x mb-3 text-danger"></i><p>Failed to synchronize activity feed</p></div>');
            });
    }

    function canQuickRespond(data) {
        if (!data || data.type !== 'reservation.created' || !data.reservation_id) return false;
        // Only while the booking is still pending (API enriches live status).
        return data.status === 'pending';
    }

    function renderNotifications() {
        const $container = $('#notifications-container');
        $container.empty();

        const filtered = allNotifications.filter(notif => {
            if (currentFilter === 'all') return true;
            const type = notif.data.type || '';
            if (currentFilter === 'booking') return type.includes('reservation') || type.includes('pre-order');
            if (currentFilter === 'billing') return type.includes('subscription');
            if (currentFilter === 'system') return !type.includes('reservation') && !type.includes('pre-order') && !type.includes('subscription');
            return true;
        });

        if (!filtered.length) {
            $container.html('<div class="empty-state"><i class="fa fa-bell-slash-o text-muted"></i><p class="text-muted">No activities found in this category</p></div>');
            return;
        }

        filtered.forEach(notif => {
            const data = notif.data;
            const isUnread = !notif.read_at;
            const timeAgo = moment(notif.created_at).fromNow();
            
            let iconClass = 'fa-bell';
            let iconBg = '#fdf8ff';
            let iconColor = 'var(--notif-purple)';
            let title = 'Activity Alert';
            let typeLabel = 'System';
            let accentColor = 'var(--notif-purple)';

            // Type mapping
            const typeConfig = {
                'reservation.created': { icon: 'fa-calendar-check-o', bg: '#e8f5e9', color: '#2e7d32', title: 'New Reservation', label: 'Booking' },
                'reservation.canceled': { icon: 'fa-calendar-times-o', bg: '#ffebee', color: '#c62828', title: 'Reservation Canceled', label: 'Alert' },
                'reservation.reminder': { icon: 'fa-clock-o', bg: '#e3f2fd', color: '#1976d2', title: 'Upcoming Reservation', label: 'Booking' },
                'reservation.status_due': { icon: 'fa-check-square-o', bg: '#fff3e0', color: '#ef6c00', title: 'Please close this reservation', label: 'Action needed' },
                'report.ready': { icon: 'fa-list-alt', bg: '#f3ecf5', color: '#5f2265', title: 'Report', label: 'Report' },
                'pre-order.created': { icon: 'fa-cube', bg: '#fff8e1', color: '#f9a825', title: 'New Pre-Order', label: 'Booking' },
                'subscription.warning': { icon: 'fa-warning', bg: '#fffde7', color: '#fbc02d', title: 'Renewal Warning', label: 'Billing' },
                'subscription.grace': { icon: 'fa-clock-o', bg: '#fff3e0', color: '#ef6c00', title: 'Grace Period Active', label: 'Billing' },
                'subscription.final': { icon: 'fa-ban', bg: '#ffebee', color: '#d32f2f', title: 'Service Interrupted', label: 'Billing' }
            };

            const config = typeConfig[data.type] || { icon: iconClass, bg: iconBg, color: iconColor, title: title, label: typeLabel };
            accentColor = config.color;

            // Build the ordered-items list for pre-order notifications
            let itemsHtml = '';
            if (Array.isArray(data.items) && data.items.length) {
                const rows = data.items.map(it => {
                    const note = it.special_instructions
                        ? `<div class="oi-note">${escapeHtml(it.special_instructions)}</div>`
                        : '';
                    return `<li><span class="oi-qty">${it.quantity}×</span> ${escapeHtml(it.name)}${note}</li>`;
                }).join('');
                const totalLine = (data.total != null)
                    ? `<div class="order-items-total">Total: ${Number(data.total).toFixed(2)} EGP</div>`
                    : '';
                itemsHtml = `<ul class="order-items-list">${rows}</ul>${totalLine}`;
            }

            let quickActions = '';
            if (canQuickRespond(data)) {
                quickActions = `
                    <div class="notif-quick-actions">
                        <button type="button" class="notif-action-btn accept" data-action="accepted" data-res-id="${data.reservation_id}" data-notif-id="${notif.id}">
                            <i class="fa fa-check"></i> Accept
                        </button>
                        <button type="button" class="notif-action-btn reject" data-action="rejected" data-res-id="${data.reservation_id}" data-notif-id="${notif.id}">
                            <i class="fa fa-times"></i> Reject
                        </button>
                    </div>
                `;
            }

            const itemHtml = `
                <div class="premium-feed-item ${isUnread ? 'unread' : ''}" 
                     data-id="${notif.id}" 
                     data-type="${data.type}" 
                     data-res-id="${data.reservation_id || ''}"
                     style="border-left: 5px solid ${accentColor}">
                    <div class="feed-item-icon" style="background: ${config.bg}; color: ${config.color};">
                        <i class="fa ${config.icon}"></i>
                    </div>
                    <div class="feed-item-title">
                        <h4>${config.title}</h4>
                        <p>${escapeHtml(data.message || '')}</p>
                        ${itemsHtml}
                        ${quickActions}
                    </div>
                    <div class="feed-item-meta">
                        <span class="feed-item-time">${timeAgo}</span>
                        <span class="feed-item-badge" style="background: ${config.bg}; color: ${config.color}; border: 1px solid ${config.color}22;">${config.label}</span>
                        <span class="action-hint">View Details <i class="fa fa-arrow-right"></i></span>
                    </div>
                </div>
            `;

            $container.append(itemHtml);
        });

        setupClickHandlers();
    }

    function setupClickHandlers() {
        $('#notifications-container').off('click', '.premium-feed-item').on('click', '.premium-feed-item', function (e) {
            if ($(e.target).closest('.notif-action-btn, .notif-quick-actions').length) {
                return;
            }

            const $item = $(this);
            const id = $item.data('id');
            const resId = $item.data('res-id');
            const type = $item.data('type');
            
            markNotificationRead($item, id);

            if (resId && resId !== 'undefined') {
                window.location.href = 'reservations.html?id=' + resId;
            } else if (type === 'report.ready') {
                window.location.href = 'reservations.html';
            } else if (type && type.includes('subscription')) {
                window.location.href = 'subscription.html';
            }
        });

        $('#notifications-container').off('click', '.notif-action-btn').on('click', '.notif-action-btn', function (e) {
            e.preventDefault();
            e.stopPropagation();

            const $btn = $(this);
            const action = $btn.data('action');
            const resId = $btn.data('res-id');
            const notifId = $btn.data('notif-id');

            // Accept / Reject immediately — no confirmation dialog.
            VENYO_UI.setLoading($btn, true);
            VENYO_API.put(`/restaurant/reservations/${resId}/status`, { status: action }, true)
                .done(function (response) {
                    if (response.success) {
                        VENYO_UI.showToast(
                            action === 'accepted' ? 'Reservation accepted' : 'Reservation rejected',
                            action === 'accepted' ? 'success' : 'info'
                        );
                        const notif = allNotifications.find(n => n.id == notifId);
                        if (notif && notif.data) notif.data.status = action;
                        const $item = $btn.closest('.premium-feed-item');
                        markNotificationRead($item, notifId);
                        $item.find('.notif-quick-actions').fadeOut(150, function () { $(this).remove(); });
                        if (typeof loadReservations === 'function') loadReservations();
                        if (typeof loadDashboardData === 'function') loadDashboardData();
                    }
                })
                .fail(function (xhr) {
                    const msg = xhr.responseJSON?.message || 'Failed to update reservation';
                    VENYO_UI.showToast(msg, 'danger');
                })
                .always(function () {
                    VENYO_UI.setLoading($btn, false);
                });
        });
    }

    function markNotificationRead($item, id) {
        if (!$item || !$item.hasClass('unread')) return;

        VENYO_API.put(`/restaurant/notifications/${id}/read`, null, true)
            .done(() => {
                $item.removeClass('unread');
                
                const notif = allNotifications.find(n => n.id == id);
                if (notif) notif.read_at = new Date().toISOString();
                
                updateUnreadTotal();
                
                if (typeof PUSHER_NOTIFICATIONS !== 'undefined') {
                    PUSHER_NOTIFICATIONS.updateNotificationBadge(-1, true);
                    setTimeout(() => {
                        PUSHER_NOTIFICATIONS.fetchUnreadCount();
                    }, 500);
                }
            });
    }

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function updateUnreadTotal() {
        const unreadCount = allNotifications.filter(n => !n.read_at).length;
        $('#unread-total').text(`${unreadCount} Unread`);
    }
});
