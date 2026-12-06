/**
 * Venyo Admin UI Utilities
 */
const ADMIN_UI = {
    /**
     * Show toast notification
     */
    showToast: function(message, type = 'info') {
        const bgColors = {
            success: '#10b981',
            danger: '#ef4444',
            warning: '#f59e0b',
            info: '#6366f1'
        };

        Toastify({
            text: message,
            duration: 3000,
            gravity: 'top',
            position: 'right',
            style: {
                background: bgColors[type] || bgColors.info,
                borderRadius: '12px',
                fontFamily: "'Outfit', sans-serif",
                fontWeight: '600',
                padding: '14px 24px'
            }
        }).showToast();
    },

    /**
     * Set loading state on button
     */
    setLoading: function($btn, isLoading) {
        if (isLoading) {
            $btn.data('original-text', $btn.html());
            $btn.html('<i class="fa fa-spinner fa-spin"></i>').prop('disabled', true);
        } else {
            $btn.html($btn.data('original-text')).prop('disabled', false);
        }
    },

    /**
     * Format date
     */
    formatDate: function(dateString) {
        if (!dateString) return '-';
        return new Date(dateString).toLocaleDateString('en-US', {
            year: 'numeric',
            month: 'short',
            day: 'numeric'
        });
    },

    /**
     * Format datetime
     */
    formatDateTime: function(dateString) {
        if (!dateString) return '-';
        return new Date(dateString).toLocaleString('en-US', {
            year: 'numeric',
            month: 'short',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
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

    /**
     * Get status badge HTML
     */
    statusBadge: function(status) {
        if (!status) return '<span class="admin-badge badge-secondary">N/A</span>';
        const s = status.toLowerCase();
        const config = {
            active: { class: 'success', text: 'Active' },
            inactive: { class: 'danger', text: 'Inactive' },
            pending: { class: 'info', text: 'Pending' },
            scheduled: { class: 'info', text: 'Scheduled' },
            pending_payment: { class: 'warning', text: 'Awaiting Payment' },
            completed: { class: 'primary', text: 'Completed' },
            expired: { class: 'secondary', text: 'Expired' },
            suspended: { class: 'dark', text: 'Suspended' },
            canceled: { class: 'danger', text: 'Canceled' },
            rejected: { class: 'danger', text: 'Rejected' },
            no_show: { class: 'warning', text: 'No-show' },
            voided: { class: 'secondary', text: 'Voided' },
            paid: { class: 'success', text: 'Paid' },
            unpaid: { class: 'warning', text: 'Unpaid' }
        };
        const item = config[s] || { class: 'secondary', text: status.charAt(0).toUpperCase() + status.slice(1) };
        return `<span class="admin-badge badge-${item.class}">${item.text}</span>`;
    },

    /**
     * Confirm action dialog
     */
    confirm: function(title, text, confirmText = 'Confirm') {
        return Swal.fire({
            title: title,
            text: text,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: confirmText,
            customClass: {
                popup: 'admin-swal-popup admin-swal-show',
                header: 'admin-swal-header',
                title: 'admin-swal-title',
                confirmButton: 'admin-swal-btn admin-swal-confirm',
                cancelButton: 'admin-swal-btn admin-swal-cancel',
                actions: 'admin-swal-footer'
            },
            buttonsStyling: false
        });
    },

    /**
     * Prompt for input dialog
     */
    prompt: function(title, text, placeholder = 'Enter note...') {
        return Swal.fire({
            title: title,
            text: text,
            input: 'textarea',
            inputPlaceholder: placeholder,
            showCancelButton: true,
            confirmButtonText: 'Submit',
            customClass: {
                popup: 'admin-swal-popup admin-swal-show',
                header: 'admin-swal-header',
                title: 'admin-swal-title',
                confirmButton: 'admin-swal-btn admin-swal-confirm',
                cancelButton: 'admin-swal-btn admin-swal-cancel',
                actions: 'admin-swal-footer'
            },
            buttonsStyling: false
        });
    },

    /**
     * Show premium details modal
     */
    showDetails: function(title, content) {
        return Swal.fire({
            title: title,
            html: `
                <div class="premium-details">
                    ${content}
                </div>
            `,
            confirmButtonColor: '#5f2265',
            confirmButtonText: 'Close',
            customClass: {
                popup: 'premium-modal-popup',
                title: 'premium-modal-title'
            },
            showClass: {
                popup: 'animate__animated animate__fadeInUp animate__faster'
            },
            hideClass: {
                popup: 'animate__animated animate__fadeOutDown animate__faster'
            }
        });
    },

    /**
     * Open Icon Picker Modal
     */
    openIconPicker: function(callback, currentIcon = '') {
        const commonIcons = [
            'fa fa-wifi', 'fa fa-parking', 'fa fa-smoking', 'fa fa-smoking-ban',
            'fa fa-wheelchair', 'fa fa-baby', 'fa fa-dog', 'fa fa-leaf',
            'fa fa-snowflake', 'fa fa-sun', 'fa fa-music', 'fa fa-tv',
            'fa fa-glass-martini', 'fa fa-utensils', 'fa fa-coffee', 'fa fa-beer',
            'fa fa-swimming-pool', 'fa fa-dumbbell', 'fa fa-spa', 'fa fa-concierge-bell',
            'fa fa-shuttle-van', 'fa fa-credit-card', 'fa fa-money-bill-wave', 'fa fa-wallet',
            'fa fa-phone', 'fa fa-envelope', 'fa fa-map-marker-alt', 'fa fa-clock',
            'fa fa-calendar-alt', 'fa fa-star', 'fa fa-heart', 'fa fa-image'
        ];

        let gridHtml = '<div class="icon-picker-grid">';
        commonIcons.forEach(icon => {
            const active = icon === currentIcon ? 'active' : '';
            gridHtml += `<div class="icon-picker-item ${active}" data-icon="${icon}"><i class="${icon}"></i></div>`;
        });
        gridHtml += '</div>';

        Swal.fire({
            title: 'Choose an Icon',
            html: `
                <div class="icon-picker-container">
                    <div class="admin-form-group icon-picker-search">
                        <input type="text" id="icon-search" class="admin-form-control" placeholder="Search icons...">
                    </div>
                    ${gridHtml}
                </div>
            `,
            showCancelButton: true,
            confirmButtonText: 'Select Icon',
            customClass: {
                popup: 'admin-swal-popup admin-swal-show',
                header: 'admin-swal-header',
                title: 'admin-swal-title',
                confirmButton: 'admin-swal-btn admin-swal-confirm',
                cancelButton: 'admin-swal-btn admin-swal-cancel',
                actions: 'admin-swal-footer',
                htmlContainer: 'p-0'
            },
            buttonsStyling: false,
            width: '500px',
            didOpen: () => {
                const $grid = $('.icon-picker-grid');
                const $items = $('.icon-picker-item');
                
                // Search functionality
                $('#icon-search').on('keyup', function() {
                    const term = $(this).val().toLowerCase();
                    $items.each(function() {
                        const icon = $(this).data('icon').toLowerCase();
                        $(this).toggle(icon.includes(term));
                    });
                });

                // Selection functionality
                $items.on('click', function() {
                    $items.removeClass('active');
                    $(this).addClass('active');
                });
            },
            preConfirm: () => {
                const selected = $('.icon-picker-item.active').data('icon');
                if (!selected) {
                    Swal.showValidationMessage('Please select an icon');
                    return false;
                }
                return selected;
            }
        }).then(result => {
            if (result.isConfirmed) {
                callback(result.value);
            }
        });
    },

    /**
     * Handle API error and show toast
     */
    handleError: function(xhr, defaultMsg = 'An error occurred') {
        let msg = defaultMsg;
        try {
            const res = xhr.responseJSON;
            if (res) {
                if (res.message) msg = res.message;
                if (res.errors) {
                    const firstError = Object.values(res.errors)[0];
                    if (Array.isArray(firstError)) msg = firstError[0];
                    else msg = firstError;
                }
            }
        } catch (e) {
            console.error('Error parsing detail:', e);
        }
        this.showToast(msg, 'danger');
    },

    /**
     * Update sidebar active state
     */
    setActiveNav: function(page) {
        $('.sidebar-nav a').removeClass('active');
        // Handle nested paths
        const pageName = page.split('/').pop();
        $(`.sidebar-nav a[href*="${pageName}"]`).addClass('active');
    },

    /**
     * Initialize DataTable with defaults
     */
    initDataTable: function(selector, options = {}) {
        const defaults = {
            responsive: true,
            pageLength: 15,
            lengthMenu: [[10, 15, 25, 50, -1], [10, 15, 25, 50, 'All']],
            language: {
                search: '',
                searchPlaceholder: 'Search...',
                lengthMenu: 'Show _MENU_'
            },
            dom: '<"dt-header"<"dt-search"f><"dt-length"l>>rt<"dt-footer"<"dt-info"i><"dt-pagination"p>>'
        };
        const dt = $(selector).DataTable({ ...defaults, ...options });
        
        // Custom styling for the search input
        $(selector + '_filter input').addClass('admin-form-control').attr('placeholder', 'Quick Search...');
        
        return dt;
    },

    /**
     * Initialize mobile support (toggle button and overlay)
     */
    initMobileSupport: function() {
        // Inject toggle button into header if it doesn't exist
        const $header = $('.admin-header');
        if ($header.length && !$('.mobile-toggle').length) {
            $header.prepend(`
                <button class="mobile-toggle" id="mobile-toggle" aria-label="Toggle Menu">
                    <i class="fa fa-bars"></i>
                </button>
            `);
        }

        // Inject overlay if it doesn't exist
        const $layout = $('.admin-layout');
        if ($layout.length && !$('.sidebar-overlay').length) {
            $layout.append('<div class="sidebar-overlay" id="sidebar-overlay"></div>');
        }

        // Toggle logic
        $(document).on('click', '#mobile-toggle, #sidebar-overlay', function() {
            const $sidebar = $('#sidebar');
            const $overlay = $('#sidebar-overlay');
            const $toggle = $('#mobile-toggle');
            const $icon = $toggle.find('i');
            
            if ($sidebar.hasClass('open')) {
                $sidebar.removeClass('open');
                $overlay.removeClass('active');
                $toggle.removeClass('active');
                $icon.removeClass('fa-times').addClass('fa-bars');
            } else {
                $sidebar.addClass('open');
                $overlay.addClass('active');
                $toggle.addClass('active');
                $icon.removeClass('fa-bars').addClass('fa-times');
            }
        });

        // Close sidebar on nav click (for mobile)
        $(document).on('click', '.sidebar-nav a', function() {
            if (window.innerWidth <= 1024) {
                $('#sidebar').removeClass('open');
                $('#sidebar-overlay').removeClass('active');
                $('#mobile-toggle').removeClass('active').find('i').removeClass('fa-times').addClass('fa-bars');
            }
        });
    }
};

// Initialize mobile support on load
$(document).ready(function() {
    ADMIN_UI.initMobileSupport();
});
