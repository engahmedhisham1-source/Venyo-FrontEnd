/**
 * Venyo Restaurant Profile Progress
 * Interactive progress bar with clickable missing items
 */

const PROFILE_PROGRESS = {
    restaurant: null,

    init: function() {
        this.load();
        this.bindEvents();
        this.handleAutoNavigation();
    },

    load: function() {
        const self = this;
        VENYO_API.get('/restaurant/profile', null, true)
            .done(function (response) {
                if (response.success) {
                    self.restaurant = response.data;
                    // Update header user name - Centralized
                    $('#user-name').text(self.restaurant.name_en || 'Restaurant');
                    
                    self.render();
                    
                    // Also render global subscription alert if needed
                    if (window.VENYO_UI && typeof window.VENYO_UI.renderSubscriptionAlert === 'function') {
                        window.VENYO_UI.renderSubscriptionAlert(self.restaurant.subscription_status);
                    }
                }
            });
    },

    render: function() {
        if (!this.restaurant || !this.restaurant.completeness) return;
        
        const completeness = this.restaurant.completeness;
        const percentage = completeness.percentage;

        $('#progress-percentage').text(percentage + '%');
        $('#progress-bar-fill').css('width', percentage + '%');

        // Map backend missing items to frontend tab/page navigation
        const missing = this.mapMissingItems(completeness.missing_items);

        // Store missing items for popover
        $('#profile-progress').data('missing', missing);
        $('#profile-progress').css('cursor', 'pointer');
    },

    mapMissingItems: function(backendMissing) {
        const mapping = {
            'Name (English)': { key: 'name_en', label: 'Restaurant Name (English)', tab: 'account', page: 'settings.html' },
            'Name (Arabic)': { key: 'name_ar', label: 'Restaurant Name (Arabic)', tab: 'account', page: 'settings.html' },
            'Description (English)': { key: 'description_en', label: 'Description (English)', tab: 'account', page: 'settings.html' },
            'Description (Arabic)': { key: 'description_ar', label: 'Description (Arabic)', tab: 'account', page: 'settings.html' },
            'Address': { key: 'address', label: 'Address', tab: 'address', page: 'settings.html' },
            'Phone Number': { key: 'phone', label: 'Phone Number', tab: 'account', page: 'settings.html' },
            'City, Area & Neighborhood': { key: 'sub_area_id', label: 'Location Details', tab: 'address', page: 'settings.html' },
            'Restaurant Type': { key: 'restaurant_type_id', label: 'Business Type', tab: 'account', page: 'settings.html' },
            'At least one Cuisine Type': { key: 'cuisines', label: 'Cuisine Selection', tab: 'account', page: 'settings.html' },
            'Opening Time': { key: 'opening_time', label: 'Opening Hours', tab: 'hours', page: 'settings.html' },
            'Closing Time': { key: 'closing_time', label: 'Closing Hours', tab: 'hours', page: 'settings.html' },
            'At least one gallery photo': { key: 'photos', label: 'Gallery Photos', tab: 'photos', page: 'settings.html' },
            'A cover photo': { key: 'cover_photo', label: 'Cover Photo', tab: 'photos', page: 'settings.html' },
            'At least one time slot': { key: 'slots', label: 'Operating Slots', tab: 'hours', page: 'settings.html' },
            'At least one facility': { key: 'facilities', label: 'Facilities/Features', tab: 'amenities', page: 'settings.html' },
            'Bank Name': { key: 'bank_name', label: 'Bank Name', tab: 'account', page: 'settings.html' },
            'Account Number': { key: 'account_number', label: 'Bank Account Number', tab: 'account', page: 'settings.html' },
            'IBAN': { key: 'iban', label: 'Bank IBAN', tab: 'account', page: 'settings.html' }
        };

        return backendMissing.map(item => {
            return mapping[item] || { key: 'unknown', label: item, tab: 'account', page: 'settings.html' };
        });
    },

    getMissing: function() {
        return this.mapMissingItems(this.restaurant?.completeness?.missing_items || []);
    },

    bindEvents: function() {
        const self = this;

        // Click on progress bar to show missing items
        $(document).on('click', '#profile-progress', function(e) {
            e.stopPropagation();
            const missing = $(this).data('missing') || [];
            
            if (!missing.length) {
                Swal.fire({
                    title: 'Perfect! 🎉',
                    text: 'Your profile is 100% complete.',
                    icon: 'success',
                    timer: 2000,
                    showConfirmButton: false,
                    customClass: { popup: 'venyo-premium-modal' }
                });
                return;
            }

            self.showMissingPopup(missing);
        });
    },

    showMissingPopup: function(missing) {
        const items = missing.map(m => `
            <div class="missing-item-advanced" data-page="${m.page}" data-tab="${m.tab || ''}">
                <div class="item-icon-box">
                    <i class="fa fa-info-circle"></i>
                </div>
                <div class="item-details">
                    <span class="item-title">${m.label}</span>
                    <span class="item-hint">Complete this to improve your visibility</span>
                </div>
                <div class="item-go">
                    <i class="fa fa-chevron-right"></i>
                </div>
            </div>
        `).join('');

        Swal.fire({
            title: '<span class="premium-title">Finish Your Profile</span>',
            html: `
                <div class="advanced-progress-modal">
                    <div class="progress-info-fancy">
                        <div class="info-icon"><i class="fa fa-rocket"></i></div>
                        <p>Complete your profile to reach 100% and unlock more reservations!</p>
                    </div>
                    <div class="missing-items-grid">
                        ${items}
                    </div>
                </div>
            `,
            showConfirmButton: false,
            showCloseButton: true,
            width: '500px',
            background: '#ffffff',
            showClass: {
                popup: 'animate__animated animate__zoomIn animate__faster'
            },
            hideClass: {
                popup: 'animate__animated animate__zoomOut animate__faster'
            },
            customClass: { 
                popup: 'venyo-advanced-modal',
                htmlContainer: 'no-padding'
            },
            didOpen: () => {
                $('.missing-item-advanced').on('click', function() {
                    const page = $(this).data('page');
                    const tab = $(this).data('tab');
                    
                    if (tab) {
                        localStorage.setItem('venyo_open_tab', tab);
                    }
                    
                    Swal.close();
                    window.location.href = page;
                });
            }
        });
    },

    handleAutoNavigation: function() {
        const openTab = localStorage.getItem('venyo_open_tab');
        if (openTab) {
            localStorage.removeItem('venyo_open_tab');
            setTimeout(() => {
                const $tabBtn = $(`.tab-btn[data-tab="${openTab}"]`);
                if ($tabBtn.length) {
                    $tabBtn.click();
                    // Scroll to top of tabs
                    $('html, body').animate({
                        scrollTop: $('.tabs-navigation').offset().top - 100
                    }, 500);
                }
            }, 300);
        }
    }
};

// Export to window for global access
window.PROFILE_PROGRESS = PROFILE_PROGRESS;
window.VENYO_PROGRESS = PROFILE_PROGRESS;

$(document).ready(function() {
    if ($('#profile-progress').length) {
        PROFILE_PROGRESS.init();
    }
});
