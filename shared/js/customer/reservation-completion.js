$(document).ready(function() {
    // Load components
    VENYO_UI.loadComponent('#header-placeholder', '../shared/components/header.html');
    VENYO_UI.loadComponent('#footer-placeholder', '../shared/components/footer.html');

    if (!VENYO_AUTH.isLoggedIn()) {
        window.location.href = 'log-in.html';
        return;
    }

    const reservationId = sessionStorage.getItem('pending_reservation_id');
    if (!reservationId) {
        VENYO_UI.showToast('No active reservation session found.', 'warning');
        setTimeout(() => window.location.href = 'index.html', 2000);
        return;
    }

    const VENYO_RESERVATION = {
        id: reservationId,
        timerInterval: null,
        user: JSON.parse(localStorage.getItem(VENYO_CONFIG.STORAGE_KEYS.CUSTOMER_DATA)),

        init: function() {
            this.loadReservationData();
            this.setupForm();
            this.setupCharCounter();
            this.setupOccasionCombo();
            this.setupDietaryTags();
            this.setupAllergyTags();
            this.setupBirthdayAsk();
        },

        // Release C4 (A2, E30): when the occasion is a birthday and the diner has no birthday saved,
        // ask for its day and month (optional) and save it to his profile with the booking.
        hasBirthday: true,
        setupBirthdayAsk: function() {
            const $day = $('#askBirthDay');
            for (let d = 1; d <= 31; d++) $day.append(`<option value="${d}">${d}</option>`);
            VENYO_API.get('/customer/profile', null, true).done((res) => {
                const u = (res && res.data) || {};
                this.hasBirthday = !!(u.birth_day && u.birth_month);
                this.toggleBirthdayAsk();
            });
            $('#occasionDisplay').on('input change blur', () => this.toggleBirthdayAsk());
        },

        toggleBirthdayAsk: function() {
            const isBirthday = /birthday/i.test($('#occasionDisplay').val() || '');
            $('#birthdayAsk').toggle(isBirthday && !this.hasBirthday);
        },

        loadReservationData: function() {
            VENYO_API.get(`/customer/reservations/${this.id}`, null, true)
                .done((response) => {
                    if (response.success) {
                        this.renderReservation(response.data);
                        this.prefillUserData();
                        VENYO_UI.hideLoader();
                    }
                })
                .fail((xhr) => {
                    const message = xhr.responseJSON?.message || 'Unable to retrieve reservation details.';
                    VENYO_UI.showToast(message, 'danger');
                    setTimeout(() => window.location.href = 'my-profile.html#dining-history', 3000);
                });
        },

        renderReservation: function(res) {
            $('#resName').text(res.restaurant.name_en);
            $('#resDate').text(new Date(res.reservation_date).toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' }));
            $('#resTime').text(res.time_slot.start_time.substring(0, 5));
            $('#resGuests').text(`${res.guests_count} people`);
            this.renderTreatNotice(res);
            if (res.restaurant.cover_photo_url) {
                $('#resImage').attr('src', res.restaurant.cover_photo_url);
            }

            if (res.status === 'hold' && res.locked_until) {
                this.startTimer(res.locked_until);
                $('#timerWrapper').show();
            } else {
                $('#timerWrapper').hide();
            }
        },

        // Release D5 (G102): plain notice of the treat / badge perk waiting on this visit.
        renderTreatNotice: function(res) {
            const $box = $('#treatNotice');
            const hidden = ['canceled', 'cancelled', 'rejected', 'no_show'];
            const treat = res.treat_due || null;
            const perk = res.badge_perk || null;
            if (!$box.length || hidden.includes(res.status) || (!treat && !perk)) {
                $box.hide().empty();
                return;
            }
            const esc = (v) => $('<div>').text(v == null ? '' : String(v)).html();
            let html = '';
            if (treat) html += `<div style="margin-bottom:6px;"><strong><i class="fas fa-gift" style="color:#b8860b;"></i> Treat due on this visit:</strong> ${esc(treat)}</div>`;
            if (perk) html += `<div style="margin-bottom:6px;"><strong><i class="fas fa-trophy" style="color:#5f2265;"></i> Badge perk:</strong> ${esc(perk)}</div>`;
            html += '<div style="font-size:13px;color:#777;">Show this to your host when you arrive.</div>';
            $box.html(html).show();
        },

        prefillUserData: function() {
            if (this.user) {
                $('#displayUserName').html(`<i class="fas fa-user-circle"></i> ${this.user.name}`);
                $('#name').val(this.user.name);
                $('#email').val(this.user.email);
                $('#phone').val(this.user.phone || '');
            }
        },

        startTimer: function(untilStr) {
            const until = new Date(untilStr).getTime();
            
            this.timerInterval = setInterval(() => {
                const now = new Date().getTime();
                const diff = until - now;

                if (diff <= 0) {
                    clearInterval(this.timerInterval);
                    $('#resTimer').text('Expired');
                    VENYO_UI.showToast('Your table hold has expired.', 'warning');
                    setTimeout(() => window.location.href = 'index.html', 3000);
                    return;
                }

                const minutes = Math.floor(diff / 60000);
                const seconds = Math.floor((diff % 60000) / 1000);
                $('#resTimer').text(`${minutes}:${seconds < 10 ? '0' : ''}${seconds}`);
            }, 1000);
        },

        setupOccasionCombo: function() {
            // Logic for hybrid combo box (same as profile)
            this.eventSuggestions = [
                { label: 'Birthday', icon: 'fas fa-cake-candles' },
                { label: 'Anniversary', icon: 'fas fa-heart' },
                { label: 'Date Night', icon: 'fas fa-moon' },
                { label: 'Business Meal', icon: 'fas fa-briefcase' },
                { label: 'Graduation', icon: 'fas fa-graduation-cap' },
                { label: 'Celebration', icon: 'fas fa-champagne-glasses' },
                { label: 'Engagement', icon: 'fas fa-ring' },
                { label: 'Other', icon: 'fas fa-ellipsis-h' }
            ];

            // Close dropdown on outside click
            $(document).on('click', (e) => {
                if (!$(e.target).closest('#occasionWrapper').length) {
                    this.hideCombo();
                }
            });
        },

        showCombo: function() {
            this.renderComboSuggestions();
            $('#comboResults').removeClass('hidden-element');
        },

        toggleCombo: function() {
            const list = $('#comboResults');
            if (list.hasClass('hidden-element')) {
                this.showCombo();
            } else {
                this.hideCombo();
            }
        },

        hideCombo: function() {
            $('#comboResults').addClass('hidden-element');
        },

        filterCombo: function() {
            const query = $('#occasionDisplay').val().toLowerCase();
            this.renderComboSuggestions(query);
        },

        renderComboSuggestions: function(query = '') {
            const container = $('#comboResults');
            container.empty();
            
            const filtered = this.eventSuggestions.filter(s => 
                s.label.toLowerCase().includes(query)
            );

            if (filtered.length === 0) {
                container.addClass('hidden-element');
                return;
            }

            filtered.forEach(s => {
                const item = $(`
                    <div class="combo-result-item" onclick="VENYO_RESERVATION.selectSuggestion('${s.label}')">
                        <i class="${s.icon}"></i> ${s.label}
                    </div>
                `);
                container.append(item);
            });

            container.removeClass('hidden-element');
        },

        selectSuggestion: function(label) {
            $('#occasionDisplay').val(label).removeClass('error');
            $('#occasion').val(label.toLowerCase());
            this.hideCombo();
            this.toggleBirthdayAsk();
        },

        setupDietaryTags: function() {
            $('#dietaryTags .diet-tag').on('click', function() {
                $(this).toggleClass('active');
                const selected = $('#dietaryTags .diet-tag.active').map(function() {
                    return $(this).data('value');
                }).get().join(', ');
                $('#dietaryPreferences').val(selected);
            });
        },

        setupAllergyTags: function() {
            const syncAllergies = function() {
                const values = [];
                $('#allergyTags .diet-tag.active').each(function() {
                    // Skip the "Other" placeholder; its value comes from the text input.
                    if ($(this).data('other')) return;
                    values.push($(this).data('value'));
                });
                const otherText = $('#allergyOther').val().trim();
                if ($('#allergyTags .diet-tag[data-other]').hasClass('active') && otherText) {
                    values.push(otherText);
                }
                $('#allergies').val(values.join(', '));
            };

            $('#allergyTags .diet-tag').on('click', function() {
                const $tag = $(this);
                const isNone = !!$tag.data('none');
                const isOther = !!$tag.data('other');

                $tag.toggleClass('active');

                if (isNone && $tag.hasClass('active')) {
                    // "No allergies" is exclusive — clear everything else.
                    $('#allergyTags .diet-tag').not($tag).removeClass('active');
                    $('#allergyOther').val('').hide();
                } else if (!isNone && $tag.hasClass('active')) {
                    // Selecting a real allergy clears the "No allergies" option.
                    $('#allergyTags .diet-tag[data-none]').removeClass('active');
                }

                if (isOther) {
                    $('#allergyOther').toggle($tag.hasClass('active'));
                    if (!$tag.hasClass('active')) $('#allergyOther').val('');
                    if ($tag.hasClass('active')) $('#allergyOther').trigger('focus');
                }

                syncAllergies();
            });

            $('#allergyOther').on('input', syncAllergies);
        },

        setupForm: function() {
            // Handle visit frequency change to show/hide favorite table
            $('#visitFrequency').on('change', function() {
                if ($(this).val() === 'returning') {
                    $('#favoriteTableGroup').fadeIn();
                } else {
                    $('#favoriteTableGroup').fadeOut();
                    $('#favoriteTable').val('');
                }
            });

            $('form').on('submit', (e) => {
                e.preventDefault();
                this.submitReservation();
            });
        },

        setupCharCounter: function() {
            $('#specialRequest').on('input', function() {
                const len = $(this).val().length;
                $('#charCounter').text(`${len}/75 characters`);
            });
        },

        submitReservation: function() {
            const btn = $('.submit-btn');
            const occasion = $('#occasionDisplay').val().trim();

            // Validate occasion (required)
            if (!occasion) {
                $('#occasionDisplay').addClass('error');
                VENYO_UI.showToast('Please select or type an occasion for your visit.', 'warning');
                return;
            }

            // Release C4 (A2, E30): the optional birthday question.
            let birthday = null;
            if ($('#birthdayAsk').is(':visible')) {
                const bm = $('#askBirthMonth').val();
                const bd = $('#askBirthDay').val();
                if ((bm && !bd) || (!bm && bd)) {
                    VENYO_UI.showToast('Please choose both the day and the month of your birthday, or leave both empty.', 'warning');
                    return;
                }
                if (bm && bd) birthday = { birth_day: parseInt(bd, 10), birth_month: parseInt(bm, 10) };
            }

            const data = {
                reservation_id: this.id,
                occasion: occasion,
                instagram_handle: $('#instagram').val(),
                special_request: $('#specialRequest').val(),
                dietary_preferences: $('#dietaryPreferences').val(),
                allergies: $('#allergies').val(),
                visit_frequency: $('#visitFrequency').val(),
                favorite_table: $('#visitFrequency').val() === 'returning' ? $('#favoriteTable').val() : null,
                subscribe_newsletter: $('#newsletter').is(':checked')
            };

            VENYO_UI.setLoading(btn, true);
            
            VENYO_API.post('/customer/reservations', data, true)
                .done((response) => {
                    if (response.success) {
                        const res = response.data || {};
                        // Release E2: an auto-accept booking with a pending table
                        // deposit goes straight to secure payment; the Paymob
                        // callback confirms the booking on success.
                        if (res.table_deposit_payable) {
                            sessionStorage.removeItem('pending_reservation_id');
                            VENYO_UI.showToast('Please complete the table deposit payment to confirm your booking.', 'info');
                            VENYO_API.post(`/customer/reservations/${this.id}/table-deposit/pay`, {}, true)
                                .done((payment) => {
                                    if (payment.success && payment.data && payment.data.iframe_url) {
                                        window.location.href = payment.data.iframe_url;
                                    } else {
                                        window.location.href = `reservation-details.html?reservation_id=${this.id}`;
                                    }
                                })
                                .fail(() => {
                                    window.location.href = `reservation-details.html?reservation_id=${this.id}`;
                                });
                            return;
                        }
                        // Clear the session ID after success
                        sessionStorage.removeItem('pending_reservation_id');
                        // Set flag for toast on details page
                        sessionStorage.setItem('reservation_just_completed', 'true');
                        const goToDetails = () => { window.location.href = `reservation-details.html?reservation_id=${this.id}`; };
                        // Release C4: save the birthday too, then go on; a failed save never blocks the booking.
                        if (birthday) {
                            VENYO_API.put('/customer/profile/birthday', birthday, true).always(goToDetails);
                        } else {
                            goToDetails();
                        }
                    }
                })
                .fail((xhr) => {
                    const message = xhr.responseJSON?.message || 'Failed to complete reservation.';
                    VENYO_UI.showToast(message, 'danger');
                })
                .always(() => VENYO_UI.setLoading(btn, false));
        }
    };

    window.VENYO_RESERVATION = VENYO_RESERVATION;
    VENYO_RESERVATION.init();
});
