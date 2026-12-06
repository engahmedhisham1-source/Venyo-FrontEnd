$(document).ready(function() {
    if (!VENYO_AUTH.isLoggedIn()) {
        VENYO_UI.showToast('Please login to make a reservation', 'info');
        setTimeout(() => window.location.href = 'log-in.html', 2000);
        return;
    }

    VENYO_RESERVATION.init();
});

const VENYO_RESERVATION = {
    lockedReservationId: null,
    restaurantId: null,

    init: function() {
        const urlParams = new URLSearchParams(window.location.search);
        const restaurantSlug = urlParams.get('restaurant_slug');
        const slotId = urlParams.get('slot_id');

        if (restaurantSlug) {
            this.loadRestaurantDetails(restaurantSlug);
        }

        $('.form-submit, .reserve-btn').on('click', (e) => {
            e.preventDefault();
            this.handleBooking($(e.currentTarget));
        });

        // Time slot selection in widget
        $('.time-slot-btn').on('click', function(e) {
            e.preventDefault();
            $('.time-slot-btn').removeClass('active');
            $(this).addClass('active');
        });

        // Populate user info if logged in
        const user = VENYO_AUTH.getUser();
        if (user) {
            $('input[placeholder="Username"]').val(user.name);
            $('input[placeholder="Email"]').val(user.email);
            $('input[placeholder="Phone"]').val(user.phone || '');
        }
    },

    loadRestaurantDetails: function(slug) {
        VENYO_API.get('/customer/restaurants/' + slug).done((response) => {
            if (response.success) {
                const restaurant = response.data;
                this.restaurantId = restaurant.id;
                $('.reservation-form-title span').text(restaurant.name_en);
                // Populate time and date if possible
            }
        });
    },

    handleBooking: function($btn) {
        $btn = $btn || $('.form-submit');
        
        // Check if we are using the widget or the form
        const isWidget = $btn.hasClass('reserve-btn');
        let data = {};

        if (isWidget) {
            const timeText = $('.time-slot-btn.active').text();
            // In a real app, map timeText to an ID or send time string
            // For now, valid slot_id is required by backend, defaulting to 1 or from URL
            
            data = {
                restaurant_id: this.restaurantId,
                time_slot_id: new URLSearchParams(window.location.search).get('slot_id') || 1, 
                reservation_date: $('.reservation-date').val(),
                party_size: parseInt($('.reservation-select').val()) || 2
            };
        } else {
             data = {
                restaurant_id: this.restaurantId,
                time_slot_id: new URLSearchParams(window.location.search).get('slot_id') || 1,
                reservation_date: $('.datepicker').val(),
                party_size: parseInt($('select[placeholder="People"]').val()) || 2
            };
        }

        // Validate
        if (!data.reservation_date) {
             VENYO_UI.showToast('Please select a date', 'warning');
             return;
        }

        // Step 1: Lock Slot
        VENYO_UI.setLoading($btn, true);
        VENYO_API.post('/customer/reservations/lock-slot', data, true)
            .done((response) => {
                if (response.success) {
                    this.lockedReservationId = response.data.reservation.id;
                    this.confirmBooking();
                }
            })
            .fail((xhr) => {
                const message = xhr.responseJSON?.message || 'This slot is no longer available. Please choose another.';
                VENYO_UI.showToast(message, 'danger');
                VENYO_UI.setLoading($btn, false);
            });
    },

    confirmBooking: function($btn) {
        $btn = $btn || $('.form-submit, .reserve-btn');
        const data = {
            reservation_id: this.lockedReservationId,
            notes: $('textarea').val()
        };

        VENYO_API.post('/customer/reservations', data, true)
            .done((response) => {
                if (response.success) {
                    VENYO_UI.showToast('Reservation confirmed! Redirecting to profile...', 'success');
                    setTimeout(() => window.location.href = 'my-profile.html', 2000);
                }
            })
            .fail((xhr) => {
                const message = xhr.responseJSON?.message || 'Could not confirm your reservation. Please try again.';
                VENYO_UI.showToast(message, 'danger');
            })
            .always(() => VENYO_UI.setLoading($btn, false));
    }
};
