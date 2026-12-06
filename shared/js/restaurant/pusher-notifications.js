/**
 * Pusher Notifications for Restaurant Dashboard
 * Handles real-time events for reservations, payments, and system updates.
 */

const PUSHER_NOTIFICATIONS = {
    pusher: null,
    channel: null,

    init: function () {
        const owner = REST_AUTH.getUser();
        if (!owner || !owner.restaurant) {
            console.error('Pusher: User or Restaurant data missing. Cannot initialize.');
            return;
        }

        const restaurant = owner.restaurant;
        // The hashed ID might be in 'hashed_id' (from model appends) or 'id' (if it's a string from Resource)
        const hashedId = restaurant.hashed_id || (typeof restaurant.id === 'string' ? restaurant.id : null);

        if (!hashedId) {
            console.log('Pusher: Hashed ID missing from session, fetching profile...');
            VENYO_API.get('/restaurant/profile', null, true).done((res) => {
                if (res.success && res.data.id) {
                    // Update the local storage with the hashed ID for next time
                    owner.restaurant.hashed_id = res.data.id;
                    localStorage.setItem(VENYO_CONFIG.STORAGE_KEYS.OWNER_DATA, JSON.stringify(owner));
                    PUSHER_NOTIFICATIONS.proceedInit(res.data.id);
                } else {
                    console.error('Pusher: Could not resolve hashed ID from profile.');
                }
            });
        } else {
            PUSHER_NOTIFICATIONS.proceedInit(hashedId);
        }

        // Fetch current unread count and setup UI
        PUSHER_NOTIFICATIONS.fetchUnreadCount();
        PUSHER_NOTIFICATIONS.setupBellClick();
        PUSHER_NOTIFICATIONS.initSound();
    },

    proceedInit: function (restaurantId) {
        const token = localStorage.getItem(VENYO_CONFIG.STORAGE_KEYS.OWNER_TOKEN);
        if (!token) return;

        // Initialize Pusher
        this.pusher = new Pusher(VENYO_CONFIG.PUSHER_KEY, {
            cluster: VENYO_CONFIG.PUSHER_CLUSTER,
            encrypted: true,
            authEndpoint: VENYO_CONFIG.API_BASE_URL + '/restaurant/broadcasting/auth',
            auth: {
                headers: {
                    'Authorization': 'Bearer ' + token,
                    'Accept': 'application/json'
                }
            }
        });

        // Subscribe to private restaurant channel
        const channelName = 'private-restaurant.' + restaurantId;
        this.channel = this.pusher.subscribe(channelName);
        console.log('Pusher: Subscribed to ' + channelName);

        this.bindEvents();
    },

    bindEvents: function () {
        if (!this.channel) return;

        console.log('Pusher: Listening for events on channel...');

        // 1. Reservation Created
        this.channel.bind('reservation.created', (data) => {
            console.log('Pusher Event Received: [reservation.created]', data);
            this.handleNewReservation(data);
        });

        // 2. Reservation Canceled
        this.channel.bind('reservation.canceled', (data) => {
            console.log('Pusher Event Received: [reservation.canceled]', data);
            this.handleReservationCanceled(data);
        });

        // 3. Pre-Order Created (Pending Payment)
        this.channel.bind('pre-order.created', (data) => {
            console.log('Pusher Event Received: [pre-order.created]', data);
            this.handleNewOrder(data);
        });

        // 4. Pre-Order Paid (Confirmed)
        this.channel.bind('pre-order.paid', (data) => {
            console.log('Pusher Event Received: [pre-order.paid]', data);
            this.handleOrderPaid(data);
        });

        // 5. Reservation Reminder (1 hour before)
        this.channel.bind('reservation.reminder', (data) => {
            console.log('Pusher Event Received: [reservation.reminder]', data);
            this.handleReservationReminder(data);
        });

        // 6. Release 3: "please close this reservation" (1h / 3h after its time)
        this.channel.bind('reservation.status_due', (data) => {
            console.log('Pusher Event Received: [reservation.status_due]', data);
            this.handleStatusDue(data);
        });

        // 7. Release 3: daily / weekly report at closing time
        this.channel.bind('report.ready', (data) => {
            console.log('Pusher Event Received: [report.ready]', data);
            this.handleOpenSummary(data);
        });

        // Legacy/Generic Updated (kept for safety)
        this.channel.bind('reservation.updated', (data) => {
            console.log('Pusher Event Received: [reservation.updated]', data);
            this.handleReservationUpdate(data);
        });

        // Connection status logs
        this.pusher.connection.bind('state_change', (states) => {
            console.log('Pusher Connection State changed to: ' + states.current);
        });
    },

    /**
     * Handle new reservation event
     */
    handleNewReservation: function (data) {
        const payload = data && data.reservation_id ? data : (data && data.data ? data.data : data);
        const status = payload.status || 'pending';

        VENYO_UI.showPremiumNotification({
            title: 'New Reservation',
            message: `${payload.user_name || 'A guest'} has booked for ${payload.guests_count || '?'} guests.` + (payload.campaign_offer ? ` Campaign offer: ${payload.campaign_offer}.` : ''),
            type: 'success',
            reservationId: payload.reservation_id,
            status: status,
            showReservationActions: status === 'pending',
            duration: 20000
        });
        PUSHER_NOTIFICATIONS.playNotificationSound();
        PUSHER_NOTIFICATIONS.updateNotificationBadge(1);
        if (typeof loadDashboardData === 'function') loadDashboardData();
        if (typeof loadReservations === 'function') loadReservations();
    },

    /**
     * Accept / Reject from live toast or notifications feed — no confirm for Accept.
     */
    quickUpdateReservation: function (reservationId, status, $btn) {
        if (!reservationId || !status) return;

        if ($btn && $btn.length && typeof VENYO_UI !== 'undefined') {
            VENYO_UI.setLoading($btn, true);
        }

        VENYO_API.put(`/restaurant/reservations/${reservationId}/status`, { status: status }, true)
            .done(function (response) {
                if (response.success) {
                    VENYO_UI.showToast(
                        status === 'accepted' ? 'Reservation accepted' : 'Reservation rejected',
                        status === 'accepted' ? 'success' : 'info'
                    );
                    Swal.close();
                    if (typeof loadReservations === 'function') loadReservations();
                    if (typeof loadDashboardData === 'function') loadDashboardData();
                }
            })
            .fail(function (xhr) {
                const msg = xhr.responseJSON?.message || 'Failed to update reservation';
                VENYO_UI.showToast(msg, 'danger');
            })
            .always(function () {
                if ($btn && $btn.length && typeof VENYO_UI !== 'undefined') {
                    VENYO_UI.setLoading($btn, false);
                }
            });
    },

    handleReservationCanceled: function (data) {
        VENYO_UI.showPremiumNotification({
            title: 'Reservation Canceled ❌',
            message: `${data.user_name} has canceled their booking for ${data.guests_count} guests.`,
            type: 'danger',
            reservationId: data.reservation_id,
            duration: 10000
        });
        PUSHER_NOTIFICATIONS.playNotificationSound();
        PUSHER_NOTIFICATIONS.updateNotificationBadge(1);
        if (typeof loadDashboardData === 'function') loadDashboardData();
    },

    handleNewOrder: function (data) {
        const itemsText = data.items_summary
            ? ` Order: ${data.items_summary}.`
            : '';
        VENYO_UI.showPremiumNotification({
            title: 'New Pre-Order (Pending Payment) 🛒',
            message: `${data.user_name} has initiated a pre-order.${itemsText} Waiting for payment...`,
            type: 'warning',
            reservationId: data.reservation_id,
            duration: 8000
        });
        PUSHER_NOTIFICATIONS.playNotificationSound();
        PUSHER_NOTIFICATIONS.updateNotificationBadge(1);
    },

    handleOrderPaid: function (data) {
        VENYO_UI.showPremiumNotification({
            title: 'Pre-Order Paid & Confirmed! 💰',
            message: data.message || `${data.user_name} has paid for Order #${data.order_number}.`,
            type: 'success',
            reservationId: data.reservation_id,
            duration: 15000
        });
        // We don't increment badge for the second notification of the same order, 
        // but we play sound and refresh data
        PUSHER_NOTIFICATIONS.playNotificationSound();
        if (typeof loadDashboardData === 'function') loadDashboardData();
    },

    handleReservationReminder: function (data) {
        VENYO_UI.showPremiumNotification({
            title: 'Upcoming Reservation ⏰',
            message: data.message || `${data.user_name} has a reservation at ${data.reservation_time} (in ~1 hour)`,
            type: 'warning',
            reservationId: data.reservation_id,
            duration: 15000 // Keep reminder visible longer
        });
        PUSHER_NOTIFICATIONS.playNotificationSound();
        PUSHER_NOTIFICATIONS.updateNotificationBadge(1);
        if (typeof loadDashboardData === 'function') loadDashboardData();
    },

    handleStatusDue: function (data) {
        VENYO_UI.showPremiumNotification({
            title: 'Please close this reservation',
            message: data.message,
            type: 'warning',
            reservationId: data.reservation_id,
            duration: 20000
        });
        PUSHER_NOTIFICATIONS.playNotificationSound();
        PUSHER_NOTIFICATIONS.updateNotificationBadge(1);
    },

    handleOpenSummary: function (data) {
        VENYO_UI.showPremiumNotification({
            title: data.report_title || 'Report',
            message: data.message,
            type: 'warning',
            duration: 20000
        });
        PUSHER_NOTIFICATIONS.playNotificationSound();
        PUSHER_NOTIFICATIONS.updateNotificationBadge(1);
    },

    handleReservationUpdate: function (data) {
        VENYO_UI.showPremiumNotification({
            title: 'Reservation Update 🔔',
            message: data.message,
            type: 'info',
            reservationId: data.reservation_id,
            duration: 6000
        });
        if (typeof loadDashboardData === 'function') loadDashboardData();
    },

    /**
     * Handle payment success
     */
    handlePaymentSuccess: function (data) {
        VENYO_UI.showToast(`Payment Successful! Your subscription is now active.`, 'success');
        
        if (typeof loadDashboardData === 'function') {
            loadDashboardData();
        }
    },

    /**
     * Notification UI Helpers
     */
    fetchUnreadCount: function () {
        VENYO_API.get('/restaurant/notifications/unread-count', null, true).done((res) => {
            if (res.success) {
                PUSHER_NOTIFICATIONS.updateNotificationBadge(res.data.count, false);
            }
        });
    },

    setupBellClick: function () {
        // Use delegation to document to ensure click works regardless of DOM order or dynamic changes
        $(document).off('click.notif').on('click.notif', '#notification-bell', function () {
            console.log('Notification bell clicked - redirecting...');
            window.location.href = 'notifications.html';
        });
        $('#notification-bell').css('cursor', 'pointer');
    },

    updateNotificationBadge: function (count, increment = true) {
        const $badge = $('#notification-count');
        let newCount = count;
        
        if (increment) {
            let currentCount = parseInt($badge.text()) || 0;
            newCount = currentCount + count;
        }
        
        if (newCount > 0) {
            $badge.text(newCount).show();
            // Pulse animation
            $badge.addClass('pulse');
            setTimeout(() => $badge.removeClass('pulse'), 1000);
        } else {
            $badge.hide();
        }
    },

    // ------------------------------------------------------------------
    // Sound (Release 3). Browsers block sound until the user has clicked or
    // tapped somewhere on the page. So: (1) the first click/tap/key press on any
    // dashboard page unlocks the sound automatically, (2) an "Enable sound"
    // button shows next to the bell until that happened, so the host knows,
    // (3) if the sound file is missing, a built-in chime is played instead.
    // ------------------------------------------------------------------
    soundUnlocked: false,
    audioCtx: null,
    audioEl: null,
    fileFailed: false,

    initSound: function () {
        if (this.soundInitDone) return;
        this.soundInitDone = true;

        try {
            this.audioEl = new Audio('../assets/audio/notification.mp3');
            this.audioEl.preload = 'auto';
            this.audioEl.addEventListener('error', () => { this.fileFailed = true; });
        } catch (e) {
            this.fileFailed = true;
        }

        this.renderSoundButton();

        const unlock = () => PUSHER_NOTIFICATIONS.unlockSound();
        ['click', 'touchstart', 'keydown'].forEach(evt => {
            document.addEventListener(evt, unlock, { once: true, capture: true });
        });
    },

    unlockSound: function () {
        if (this.soundUnlocked) return;
        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (Ctx && !this.audioCtx) this.audioCtx = new Ctx();
            if (this.audioCtx && this.audioCtx.state === 'suspended') this.audioCtx.resume();
            if (this.audioCtx) {
                // play one silent sample: this is what really unlocks Web Audio
                const buf = this.audioCtx.createBuffer(1, 1, 22050);
                const src = this.audioCtx.createBufferSource();
                src.buffer = buf;
                src.connect(this.audioCtx.destination);
                src.start(0);
            }
            if (this.audioEl && !this.fileFailed) {
                const a = this.audioEl;
                a.muted = true;
                const p = a.play();
                if (p && p.then) {
                    p.then(() => { a.pause(); a.currentTime = 0; a.muted = false; })
                     .catch(() => { a.muted = false; });
                }
            }
            this.soundUnlocked = true;
        } catch (e) {
            console.log('Sound unlock failed', e);
        }
        this.renderSoundButton();
    },

    renderSoundButton: function () {
        let $btn = $('#enable-sound-btn');
        if (!$btn.length) {
            const $bell = $('#notification-bell');
            if (!$bell.length) return;
            $btn = $('<button type="button" id="enable-sound-btn" class="enable-sound-btn"></button>');
            $btn.insertBefore($bell);
            $btn.on('click', function () {
                PUSHER_NOTIFICATIONS.unlockSound();
                PUSHER_NOTIFICATIONS.playNotificationSound(); // lets the host hear a test
            });
        }
        if (this.soundUnlocked) {
            $btn.removeClass('off pulse').addClass('on').html('<i class="fa fa-volume-up"></i> Sound on').attr('title', 'Notification sound is on for this page');
        } else {
            $btn.removeClass('on').addClass('off').html('<i class="fa fa-volume-off"></i> Enable sound').attr('title', 'Click once so this page can play the notification sound');
        }
    },

    playBeep: function () {
        try {
            if (!this.audioCtx) return;
            const ctx = this.audioCtx;
            const now = ctx.currentTime;
            [[880, 0], [1175, 0.18]].forEach(([freq, offset]) => {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.value = freq;
                gain.gain.setValueAtTime(0.0001, now + offset);
                gain.gain.exponentialRampToValueAtTime(0.25, now + offset + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.0001, now + offset + 0.3);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(now + offset);
                osc.stop(now + offset + 0.32);
            });
        } catch (e) {
            console.log('Beep failed', e);
        }
    },

    playNotificationSound: function () {
        // Not unlocked yet: the browser would block it. Make the button impossible to miss.
        if (!this.soundUnlocked) {
            $('#enable-sound-btn').addClass('pulse');
            return;
        }
        if (this.fileFailed || !this.audioEl) {
            this.playBeep();
            return;
        }
        try {
            this.audioEl.currentTime = 0;
            const p = this.audioEl.play();
            if (p && p.catch) {
                p.catch(() => this.playBeep());
            }
        } catch (e) {
            this.playBeep();
        }
    }
};

// Auto-initialize when document is ready
$(document).ready(function () {
    // Only init if we are on a page that needs it (logged in restaurant owners)
    const token = localStorage.getItem(VENYO_CONFIG.STORAGE_KEYS.OWNER_TOKEN);
    if (token) {
        // The "Enable sound" button must exist even if the live-notification library failed to load.
        PUSHER_NOTIFICATIONS.initSound();
    }
    if (token && typeof Pusher !== 'undefined') {
        PUSHER_NOTIFICATIONS.init();
    }
});
