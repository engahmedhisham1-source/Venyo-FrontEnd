const VENYO_UI = {
    /**
     * Format date
     */
    formatDate: function(dateString) {
        if (!dateString) return '-';
        return new Date(dateString).toLocaleDateString('en-GB', {
            year: 'numeric',
            month: 'short',
            day: 'numeric'
        });
    },

    /**
     * Format currency
     */
    formatCurrency: function(amount, currency = 'EGP') {
        return new Intl.NumberFormat('en-EG', {
            style: 'currency',
            currency: currency
        }).format(amount || 0);
    },

    ensureAlertStyles: function() {
        if (typeof document === 'undefined') return;
        if (document.getElementById('venyo-alerts-css')) return;

        const link = document.createElement('link');
        link.id = 'venyo-alerts-css';
        link.rel = 'stylesheet';
        link.type = 'text/css';
        const path = window.location.pathname || '';
        const nested = /\/(customer|restaurant|admin)(\/|$)/i.test(path);
        link.href = nested
            ? '../shared/css/customer/venyo-alerts.css'
            : 'shared/css/customer/venyo-alerts.css';
        document.head.appendChild(link);
    },

    escapeHtml: function(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    },

    normalizeAlertType: function(type) {
        const t = String(type || 'success').toLowerCase();
        if (t === 'danger' || t === 'error') return 'error';
        if (t === 'warn') return 'warning';
        if (['success', 'warning', 'info', 'error', 'question'].includes(t)) return t;
        return 'info';
    },

    toastMeta: function(type) {
        const map = {
            success: { label: 'Success', icon: 'fa-check' },
            error: { label: 'Error', icon: 'fa-times' },
            warning: { label: 'Please note', icon: 'fa-exclamation' },
            info: { label: 'Info', icon: 'fa-info' },
            question: { label: 'Confirm', icon: 'fa-question' }
        };
        return map[type] || map.info;
    },

    customerModalClasses: function(extraPopupClass) {
        return {
            popup: ('venyo-customer-modal swal-popup-advanced' + (extraPopupClass ? ' ' + extraPopupClass : '')).trim(),
            title: 'swal-title-container',
            confirmButton: 'swal-btn-advanced',
            cancelButton: 'swal-btn-advanced swal-btn-cancel',
            closeButton: 'swal-close-btn'
        };
    },

    showToast: function(message, type = 'success') {
        this.ensureAlertStyles();

        const alertType = this.normalizeAlertType(type);
        const meta = this.toastMeta(alertType);
        const safeMessage = this.escapeHtml(message);

        const Toast = Swal.mixin({
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            showCloseButton: false,
            timer: 4200,
            timerProgressBar: true,
            padding: 0,
            background: 'transparent',
            customClass: {
                popup: 'venyo-toast premium-toast'
            },
            didOpen: (toast) => {
                toast.addEventListener('mouseenter', Swal.stopTimer);
                toast.addEventListener('mouseleave', Swal.resumeTimer);
            }
        });

        Toast.fire({
            icon: alertType === 'error' ? 'error' : alertType,
            html: `
                <div class="venyo-toast-card is-${alertType === 'error' ? 'danger' : alertType}">
                    <div class="venyo-toast-accent"></div>
                    <div class="venyo-toast-body">
                        <div class="venyo-toast-icon"><i class="fa ${meta.icon}"></i></div>
                        <div class="venyo-toast-copy">
                            <span class="venyo-toast-label">${meta.label}</span>
                            <p class="venyo-toast-message">${safeMessage}</p>
                        </div>
                    </div>
                </div>
            `
        });
    },

    showPremiumNotification: function(options) {
        this.ensureAlertStyles();
        const {
            title,
            message,
            icon = 'fa-bell',
            type = 'info',
            reservationId,
            duration = 10000,
            status = null,
            showReservationActions = false
        } = options;
        
        // Ensure Premium CSS is loaded
        if (!$('link[href*="notifications-premium.css"]').length) {
            const path = window.location.pathname || '';
            const nested = /\/(customer|restaurant|admin)(\/|$)/i.test(path);
            const href = nested
                ? '../shared/css/restaurant/notifications-premium.css'
                : 'shared/css/restaurant/notifications-premium.css';
            $('head').append('<link rel="stylesheet" type="text/css" href="' + href + '">');
        }

        let iconHtml = `<i class="fa ${icon}"></i>`;
        if (type === 'success') iconHtml = `<i class="fa fa-calendar-check-o"></i>`;
        if (type === 'warning') iconHtml = `<i class="fa fa-exclamation-triangle"></i>`;
        if (type === 'danger') iconHtml = `<i class="fa fa-times-circle"></i>`;

        // Pending (or unknown/legacy status) → Accept/Reject. Auto-accept → View only.
        const isPending = !status || status === 'pending';
        const canAct = !!(showReservationActions && reservationId && isPending);

        const actionsHtml = canAct
            ? `
                <div class="premium-banner-actions premium-banner-actions-stack">
                    <button type="button" class="btn-premium-action btn-notif-accept" data-res-id="${reservationId}">
                        <i class="fa fa-check"></i> Accept
                    </button>
                    <button type="button" class="btn-premium-outline btn-notif-reject" data-res-id="${reservationId}">
                        <i class="fa fa-times"></i> Reject
                    </button>
                </div>
            `
            : (reservationId
                ? `
                <div class="premium-banner-actions">
                    <button type="button" class="btn-premium-action" onclick="window.location.href='reservations.html?id=${reservationId}'">
                        <i class="fa fa-external-link"></i> View
                    </button>
                </div>`
                : '');

        const toastTimer = canAct ? Math.max(duration, 20000) : duration;

        Swal.fire({
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: toastTimer,
            timerProgressBar: false,
            padding: '0',
            background: 'transparent',
            width: canAct ? '520px' : '480px',
            customClass: {
                popup: 'premium-notif-toast' + (canAct ? ' has-actions' : '')
            },
            html: `
                <div class="premium-banner-layout">
                    <div class="premium-banner-accent" style="animation-duration: ${toastTimer}ms;"></div>
                    <div class="premium-banner-content">
                        <div class="premium-banner-icon">
                            ${iconHtml}
                        </div>
                        <div class="premium-banner-text">
                            <h4>${title}</h4>
                            <p>${message}</p>
                        </div>
                        ${actionsHtml}
                    </div>
                </div>
            `,
            didOpen: (toast) => {
                toast.addEventListener('mouseenter', Swal.stopTimer);
                toast.addEventListener('mouseleave', Swal.resumeTimer);

                const $toast = $(toast);
                $toast.find('.btn-notif-accept').on('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    const id = $(this).data('res-id');
                    if (typeof PUSHER_NOTIFICATIONS !== 'undefined' && PUSHER_NOTIFICATIONS.quickUpdateReservation) {
                        PUSHER_NOTIFICATIONS.quickUpdateReservation(id, 'accepted', $(this));
                    }
                });
                $toast.find('.btn-notif-reject').on('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    const id = $(this).data('res-id');
                    if (typeof PUSHER_NOTIFICATIONS !== 'undefined' && PUSHER_NOTIFICATIONS.quickUpdateReservation) {
                        PUSHER_NOTIFICATIONS.quickUpdateReservation(id, 'rejected', $(this));
                    }
                });
            }
        });
    },

    setLoading: function(element, isLoading) {
        const $btn = $(element);
        const hasSpan = $btn.find('span').length > 0;
        
        // Detect if it's an icon-only or small button (mini, action-btn, page-btn)
        const isSmall = $btn.hasClass('mini') || $btn.hasClass('action-btn') || $btn.hasClass('page-btn') || $btn.hasClass('mini-btn');
        
        if (isLoading) {
            $btn.attr('disabled', true).addClass('btn-loading');
            const originalText = $btn.html();
            $btn.data('original-text', originalText);
            
            // For small buttons, just show the spinner. For others, show spinner + text.
            const loadingHtml = isSmall 
                ? '<i class="fa fa-spinner fa-spin"></i>' 
                : '<i class="fa fa-spinner fa-spin"></i> Processing...';
            
            if (hasSpan) {
                $btn.html(`<span>${loadingHtml}</span>`);
            } else {
                $btn.html(loadingHtml);
            }
        } else {
            $btn.attr('disabled', false).removeClass('btn-loading');
            const originalText = $btn.data('original-text');
            if (originalText) {
                $btn.html(originalText);
            }
        }
    },

    togglePassword: function(id = 'password', iconId = 'toggleIcon') {
        const passwordInput = document.getElementById(id);
        const toggleIcon = document.getElementById(iconId);
        
        if (passwordInput.type === 'password') {
            passwordInput.type = 'text';
            toggleIcon.classList.remove('fa-eye');
            toggleIcon.classList.add('fa-eye-slash');
        } else {
            passwordInput.type = 'password';
            toggleIcon.classList.remove('fa-eye-slash');
            toggleIcon.classList.add('fa-eye');
        }
    },

    toggleConfirmPassword: function(id = 'confirm_password', iconId = 'toggleConfirmIcon') {
        const passwordInput = document.getElementById(id);
        const toggleIcon = document.getElementById(iconId);
        
        if (passwordInput.type === 'password') {
            passwordInput.type = 'text';
            toggleIcon.classList.remove('fa-eye');
            toggleIcon.classList.add('fa-eye-slash');
        } else {
            passwordInput.type = 'password';
            toggleIcon.classList.remove('fa-eye-slash');
            toggleIcon.classList.add('fa-eye');
        }
    },

    showLoader: function() {
        // Implement global page loader if needed
        console.log('Global loader shown');
    },

    hideLoader: function() {
        $('#pageLoader, #pageSkeleton, .profile-loader, #loader').addClass('fade-out');
        setTimeout(() => $('#pageLoader, #pageSkeleton, .profile-loader, #loader').hide(), 500);
    },

    loadComponent: function(selector, url) {
        const _this = this;
        $(selector).load(url, function(response, status, xhr) {
            if (status == "error") {
                console.error("Error loading component: " + xhr.status + " " + xhr.statusText);
            } else {
                // If we loaded the header, re-run auth check to update UI
                if (url.includes('header.html')) {
                    if (typeof VENYO_AUTH !== 'undefined') {
                        VENYO_AUTH.checkGuestAccess();
                        VENYO_AUTH.updateNavbar();
                    }
                    _this.updateActiveNav();

                    // Re-init mobile menu if venyo is available
                    if (window.venyo && typeof window.venyo.menuOffcanvas === 'function') {
                        window.venyo.menuOffcanvas();
                    }
                }
            }
        });
    },

    updateActiveNav: function() {
        const currentPath = window.location.pathname.split('/').pop() || 'index.html';
        $('#main-nav li').removeClass('current-menu-item');
        
        $(`#main-nav li a[href="${currentPath}"]`).parent('li').addClass('current-menu-item');
        
        // Also handle cases like 'index.html' vs '/'
        if (currentPath === 'index.html' || currentPath === '') {
            $('#main-nav li a[href="index.html"]').parent('li').addClass('current-menu-item');
        }
    },

    /**
     * Render Subscription Alert Bar
     * @param {Object} status - Subscription status from API
     */
    renderSubscriptionAlert: function(status) {
        if (!status) return;

        // Remove existing alert if any
        $('.subscription-alert-bar').remove();

        // Only show if no active sub or warning (5 days or less)
        if (status.has_active && !status.warning) return;

        const alertClass = status.has_active ? 'warning' : 'danger';
        const icon = status.has_active ? 'fa-exclamation-triangle' : 'fa-times-circle';
        const actionText = status.has_active ? 'Renew Plan' : 'Choose a Plan';
        
        const alertHtml = `
            <div class="subscription-alert-bar ${alertClass}">
                <div class="alert-content">
                    <i class="fa ${icon}"></i>
                    <span>${status.message}</span>
                </div>
                <div class="alert-actions">
                    <a href="subscription.html" class="alert-action">${actionText}</a>
                </div>
            </div>
        `;

        $('main.dashboard-main').prepend(alertHtml);
    },

    /**
     * Render Premium Pagination
     * @param {Object} data - Pagination data from API (current_page, last_page, total, etc.)
     * @param {String} selector - Selector of the container to render pagination in
     * @param {Function} callback - Callback function(page) when a page is clicked
     */
    renderPagination: function(data, selector, callback) {
        const $container = $(selector);
        if (!$container.length) return;
        $container.empty();

        // Use meta/last_page if available (from ResponseTrait::paginate), or direct fields
        const lastPage = data.last_page || (data.meta ? data.meta.last_page : null);
        const currentPage = data.current_page || (data.meta ? data.meta.current_page : 1);
        const total = data.total || (data.meta ? data.meta.total : 0);
        const perPage = data.per_page || (data.meta ? data.meta.per_page : 15);
        
        if (!lastPage || lastPage <= 1) return;

        // "Showing X to Y of Z" info
        const from = (currentPage - 1) * perPage + 1;
        const to = Math.min(currentPage * perPage, total);
        
        let html = `
            <div class="premium-pagination-wrapper">
                <div class="pagination-info">
                    Showing <span>${from}-${to}</span> of <span>${total}</span> records
                </div>
                <div class="venyo-pagination">
        `;
        
        // Previous Button
        const prevDisabled = currentPage === 1 ? 'disabled' : '';
        html += `<button class="pagination-btn prev" ${prevDisabled} data-page="${currentPage - 1}">
                    <i class="fa fa-chevron-left"></i>
                 </button>`;

        // Page Numbers
        const delta = 2; // Pages to show before and after current
        const range = [];
        for (let i = 1; i <= lastPage; i++) {
            if (i === 1 || i === lastPage || (i >= currentPage - delta && i <= currentPage + delta)) {
                range.push(i);
            }
        }

        let l;
        for (let i of range) {
            if (l) {
                if (i - l === 2) {
                    html += `<button class="pagination-btn" data-page="${l + 1}">${l + 1}</button>`;
                } else if (i - l !== 1) {
                    html += `<span class="pagination-ellipsis">...</span>`;
                }
            }
            const activeClass = i === currentPage ? 'active' : '';
            html += `<button class="pagination-btn ${activeClass}" data-page="${i}">${i}</button>`;
            l = i;
        }

        // Next Button
        const nextDisabled = currentPage === lastPage ? 'disabled' : '';
        html += `<button class="pagination-btn next" ${nextDisabled} data-page="${currentPage + 1}">
                    <i class="fa fa-chevron-right"></i>
                 </button>`;

        html += `
                </div>
            </div>
        `;

        $container.html(html);

        // Bind Clicks
        $container.find('.pagination-btn[data-page]:not([disabled]):not(.active)').on('click', function() {
            const page = $(this).data('page');
            if (typeof callback === 'function') {
                callback(page);
            }
        });
    }
};

// Load shared alert styles as early as possible on customer/restaurant pages
if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof VENYO_UI !== 'undefined') VENYO_UI.ensureAlertStyles();
        });
    } else if (typeof VENYO_UI !== 'undefined') {
        VENYO_UI.ensureAlertStyles();
    }
}
