$(document).ready(function() {
    // Emails link here with an ?auth= token so the guest is not bounced to the
    // login page just to read their own dining history.
    VENYO_AUTH.signInFromEmailLink().always(function () {
        startProfile();
    });
});

function startProfile() {
    if (!VENYO_AUTH.isLoggedIn()) {
        window.location.href = 'log-in.html';
        return;
    }

    VENYO_PROFILE.bindBirthdayReminder();
    VENYO_PROFILE.loadProfile();
    VENYO_PROFILE.loadDiningHistory();
    VENYO_PROFILE.checkEmailVerification();

    // Restore tab from URL hash or default to 'account'
    const hash = window.location.hash.replace('#', '');
    const validTabs = ['account', 'security', 'dining-history', 'favourites', 'rewards'];
    if (hash && validTabs.includes(hash)) {
        switchTab(hash);
    }

    if (hash === 'favourites') {
        VENYO_PROFILE.loadFavourites();
    }

    // Close combo box when clicking outside
    $(document).on('click', function(e) {
        if (!$(e.target).closest('.combo-box-wrapper').length) {
            VENYO_PROFILE.hideCombo();
        }
    });

    VENYO_PROFILE.setupReviewStars();
}

const VENYO_PROFILE = {
    hasCustomAvatar: false,

    // Release D1: Venyo Rewards: points, badge and the Explorer voucher.
    loadRewards: function() {
        const esc = (v) => $('<div>').text(v == null ? '' : String(v)).html();
        const egp = (n) => { const v = Number(n || 0); return 'EGP ' + v.toLocaleString('en-US', Number.isInteger(v) ? { maximumFractionDigits: 0 } : { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
        VENYO_API.get('/customer/rewards', null, true).done(function (res) {
            const d = res.data || {};
            const r = d.rules || {};
            const badgeHtml = d.badge
                ? `<span class="vr-badge vr-${esc(d.badge)}"><i class="fas fa-medal"></i> ${esc(d.badge_name)}</span>`
                : `<span class="vr-badge vr-none">No badge yet</span>`;
            const target = { explorer: r.explorer_at, gold: r.gold_at, platinum: r.platinum_at }[d.next_badge] || 0;
            const pct = target ? Math.min(100, Math.round(100 * d.completed_last_12_months / target)) : 100;
            const nextLine = d.next_badge
                ? `${d.bookings_to_next} more completed booking${d.bookings_to_next === 1 ? '' : 's'} to <strong>${esc(d.next_badge_name)}</strong>`
                : 'You hold the highest badge. Thank you!';
            let voucherHtml = '<div class="vr-k">Reach the Explorer badge (' + esc(r.explorer_at) + ' completed bookings) to get an ' + egp(r.explorer_voucher_egp) + ' voucher off a pre-order deposit.</div>';
            if (d.voucher && d.voucher.status === 'available') {
                voucherHtml = `<div class="vr-big">${egp(d.voucher.amount)}</div><div class="vr-k">Explorer voucher, ready to use off your next pre-order deposit (on a pre-order where Venyo's share covers it).</div>`;
            } else if (d.voucher) {
                voucherHtml = `<div class="vr-k">Your ${egp(d.voucher.amount)} Explorer voucher has been used. Thank you!</div>`;
            }
            const hist = (d.history || []).map(h => `<tr><td>${esc(new Date(h.created_at).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }))}</td><td>${esc(h.description || '')}</td><td style="text-align:right;font-weight:700;color:${h.points >= 0 ? '#1c7c3a' : '#b91c1c'};">${h.points >= 0 ? '+' : ''}${esc(h.points)}</td></tr>`).join('');
            $('#vr-body').html(`
                <div class="vr-grid">
                    <div class="vr-card"><div class="vr-k">Your Venyo badge</div><div style="margin:10px 0;">${badgeHtml}</div>
                        <div class="vr-k">${esc(d.completed_last_12_months)} completed booking(s) in the last 12 months. ${nextLine}</div>
                        <div class="vr-bar"><div style="width:${pct}%"></div></div>
                        <div class="vr-k" style="margin-top:8px;">Explorer at ${esc(r.explorer_at)}, Gold at ${esc(r.gold_at)}, Platinum at ${esc(r.platinum_at)} completed bookings. Every Venyo host sees your badge.</div></div>
                    <div class="vr-card"><div class="vr-k">Your points</div><div class="vr-big">${Number(d.points || 0).toLocaleString('en-US')}</div>
                        <div class="vr-k">Worth ${egp(d.points_value_egp)} off a pre-order deposit. You earn ${esc(r.points_per_booking)} points for each completed booking, ${esc(r.points_per_preorder_booking)} when it had a pre-order. 1,000 points = ${egp(r.egp_per_1000_points)}. Points can cover up to ${esc(r.commission_percent)}% of a pre-order's value.</div></div>
                    <div class="vr-card"><div class="vr-k">Your voucher</div>${voucherHtml}</div>
                </div>
                ${d.badge ? `<div style="margin:-4px 0 16px;"><button type="button" class="btn btn-sm" id="vr-share" style="background:#5f2265;color:#fff;border-radius:20px;padding:7px 18px;"><i class="fas fa-share-alt"></i> Share my badge card</button> <span class="vr-k">For your Instagram or WhatsApp status.</span></div>` : ''}
                <h3 style="font-size:16px;margin:8px 0;">Points history</h3>
                ${hist ? `<table class="vr-hist">${hist}</table>` : '<p class="text-muted">No points yet. Your first completed booking earns ' + esc(r.points_per_booking) + ' points.</p>'}
            `);
            $('#vr-share').off('click').on('click', () => VENYO_PROFILE.shareBadgeCard(d));
        }).fail(function () {
            $('#vr-body').html('<p class="text-muted">Could not load your rewards. Please try again.</p>');
        });
    },

    // Release D2 (Loyalty Final V3 B4): a story-sized badge card (1080 x 1920) to share or save.
    shareBadgeCard: function(d) {
        const c = document.createElement('canvas');
        c.width = 1080; c.height = 1920;
        const x = c.getContext('2d');
        const colors = { explorer: ['#3a3d44', '#c9ccd3', '#f4f4f6'], gold: ['#7a5a12', '#C9A227', '#F3DE8A'], platinum: ['#2a0b44', '#4E1877', '#8A4BC0'] }[d.badge] || ['#2a0b44', '#4E1877', '#8A4BC0'];
        const g = x.createLinearGradient(0, 0, 1080, 1920);
        g.addColorStop(0, colors[0]); g.addColorStop(0.5, colors[1]); g.addColorStop(1, colors[2]);
        x.fillStyle = g; x.fillRect(0, 0, 1080, 1920);
        const ink = d.badge === 'platinum' ? '#ffffff' : '#1D1428';
        x.textAlign = 'center';
        x.fillStyle = ink;
        x.font = '700 64px Arial, sans-serif';
        x.fillText('VENYO', 540, 260);
        x.beginPath(); x.arc(540, 820, 250, 0, Math.PI * 2);
        x.fillStyle = 'rgba(255,255,255,0.22)'; x.fill();
        x.lineWidth = 10; x.strokeStyle = ink; x.stroke();
        x.fillStyle = ink;
        // Release D4: shrink the badge name until it fits inside the circle (about 440 px wide).
        const fitFont = (text, weight, size, maxWidth) => {
            x.font = weight + ' ' + size + 'px Arial, sans-serif';
            while (size > 30 && x.measureText(text).width > maxWidth) {
                size -= 4;
                x.font = weight + ' ' + size + 'px Arial, sans-serif';
            }
        };
        fitFont(d.badge_name || '', '800', 120, 440);
        x.fillText(d.badge_name || '', 540, 860);
        const first = (($('#firstName').val() || '') + '').trim();
        x.font = '600 60px Arial, sans-serif';
        x.fillText(first ? first + ' is a' : 'I am a', 540, 1240);
        fitFont('Venyo ' + (d.badge_name || ''), '800', 90, 960);
        x.fillText('Venyo ' + (d.badge_name || ''), 540, 1350);
        x.font = '500 46px Arial, sans-serif';
        x.fillText((d.completed_last_12_months || 0) + ' dining experiences booked on Venyo', 540, 1460);
        x.font = '500 40px Arial, sans-serif';
        x.fillText('venyo.site', 540, 1780);
        c.toBlob((blob) => {
            if (!blob) return;
            const file = new File([blob], 'venyo-' + d.badge + '-badge.png', { type: 'image/png' });
            if (navigator.canShare && navigator.canShare({ files: [file] })) {
                navigator.share({ files: [file], title: 'Venyo ' + d.badge_name }).catch(() => {});
            } else {
                const a = document.createElement('a');
                a.href = URL.createObjectURL(blob);
                a.download = file.name;
                document.body.appendChild(a); a.click(); a.remove();
                VENYO_UI.showToast('Your badge card was saved. Share it on Instagram or WhatsApp.', 'success');
            }
        }, 'image/png');
    },

    bindBirthdayReminder: function() {
        $(document).on('click', '#birthdayReminderBtn', function () {
            const $f = $('#birthMonth');
            if (!$f.length) return;
            const top = $f.offset().top - 140;
            const el = $f[0];
            // One smooth scroll only; preventScroll stops focus() from scrolling a second time.
            if ('scrollBehavior' in document.documentElement.style) {
                window.scrollTo({ top: top, behavior: 'smooth' });
            } else {
                $('html, body').stop().animate({ scrollTop: top }, 300);
            }
            if (el && el.focus) {
                try { el.focus({ preventScroll: true }); } catch (e) { el.focus(); }
            }
        });
    },

    loadProfile: function() {
        VENYO_API.get('/customer/profile', null, true)
            .done(function(response) {
                if (response.success) {
                    const user = response.data;
                    const names = (user.name || '').split(' ');
                    const firstName = names[0] || '';
                    const lastName = names.slice(1).join(' ') || '';
                    
                    $('#firstName').val(firstName);
                    $('#lastName').val(lastName);
                    $('#email').val(user.email);
                    $('#phone').val(user.phone || '');
                    $('#birthDay').val(user.birth_day || '');
                    $('#birthMonth').val(user.birth_month || '');
                    // Release C4 (A2, E30): remind the diner to add his birthday while it is missing.
                    $('#birthdayReminder').css('display', (user.birth_day && user.birth_month) ? 'none' : 'flex');
                    
                    // Update header display
                    $('#profileName').text(user.name || 'User');
                    $('#profileEmail').text(user.email);

                    // Update Avatar - use initials if no custom avatar
                    if (user.avatar_url) {
                        // Bind error handler BEFORE setting src to catch early failures or cached 404s
                        $('#profilePicture').off('error').on('error', function() {
                            VENYO_PROFILE.setInitialsAvatar(firstName, lastName);
                            VENYO_PROFILE.hasCustomAvatar = false;
                            VENYO_PROFILE.updateDeleteBtnState();
                            $(this).off('error'); // Prevent infinite loop if initials URL also fails
                        });
                        
                        $('#profilePicture').attr('src', user.avatar_url);
                        VENYO_PROFILE.hasCustomAvatar = true;
                    } else {
                        VENYO_PROFILE.setInitialsAvatar(firstName, lastName);
                        VENYO_PROFILE.hasCustomAvatar = false;
                    }
                    
                    VENYO_PROFILE.updateDeleteBtnState();

                    // Load dates
                    VENYO_PROFILE.renderDates(user.important_dates || []);

                    // Sync email verification status (Fix for persistent warning)
                    const isVerified = user.email_verified || !!user.email_verified_at;
                    localStorage.setItem('email_verified', isVerified ? 'true' : 'false');
                    VENYO_PROFILE.checkEmailVerification();

                    // Hide loader
                    VENYO_PROFILE.hideLoader();
                }
            })
            .fail(() => {
                VENYO_PROFILE.hideLoader();
                VENYO_UI.showToast('Failed to load profile data', 'danger');
            });
    },

    setInitialsAvatar: function(firstName, lastName) {
        const initials = (firstName.charAt(0) + (lastName.charAt(0) || '')).toUpperCase() || 'U';
        const avatarUrl = `https://ui-avatars.com/api/?name=${encodeURIComponent(initials)}&background=5f2265&color=fff&size=120&rounded=true&bold=true`;
        $('#profilePicture').attr('src', avatarUrl);
    },

    updateDeleteBtnState: function() {
        const btn = $('#deletePhotoBtn');
        if (this.hasCustomAvatar) {
            btn.css({ 'opacity': '1', 'pointer-events': 'auto', 'cursor': 'pointer' });
        } else {
            btn.css({ 'opacity': '0.5', 'pointer-events': 'none', 'cursor': 'not-allowed' });
        }
    },

    setupReviewStars: function() {
        const self = this;
        $('#starRating i').on('mouseover', function() {
            const val = $(this).data('value');
            $('#starRating i').each(function() {
                if ($(this).data('value') <= val) {
                    $(this).removeClass('far').addClass('fas text-warning');
                } else {
                    $(this).removeClass('fas text-warning').addClass('far');
                }
            });
        }).on('click', function() {
            const val = $(this).data('value');
            $('#reviewRating').val(val);
            // Lock the stars
            $('#starRating i').each(function() {
                if ($(this).data('value') <= val) {
                    $(this).removeClass('far').addClass('fas text-warning');
                } else {
                    $(this).removeClass('fas text-warning').addClass('far');
                }
            });
        });

        $('#starRating').on('mouseleave', function() {
            const val = $('#reviewRating').val();
            $('#starRating i').each(function() {
                if ($(this).data('value') <= val) {
                    $(this).removeClass('far').addClass('fas text-warning');
                } else {
                    $(this).removeClass('fas text-warning').addClass('far');
                }
            });
        });
    },

    currentReviewReservationId: null,

    openReviewModal: function(resId) {
        this.currentReviewReservationId = resId;
        $('#reviewRating').val(0);
        $('#reviewComment').val('');
        $('#starRating i').removeClass('fas text-warning').addClass('far');
        $('#reviewModal').modal('show');
    },

    submitReview: function() {
        const rating = $('#reviewRating').val();
        const comment = $('#reviewComment').val();
        const btn = $('#submitReviewBtn');

        if (rating == 0) {
            VENYO_UI.showToast('Please select a rating', 'warning');
            return;
        }

        if (!comment.trim()) {
            VENYO_UI.showToast('Please enter a comment', 'warning');
            return;
        }

        VENYO_UI.setLoading(btn, true);

        const data = {
            reservation_id: this.currentReviewReservationId,
            rating: rating,
            comment: comment
        };

        VENYO_API.post('/customer/reviews', data, true)
            .done((response) => {
                if (response.success) {
                    $('#reviewModal').modal('hide');
                    VENYO_UI.showToast('Review posted successfully!', 'success');
                    // Reload history to reflect the reviewed state
                    VENYO_PROFILE.loadDiningHistory();
                }
            })
            .fail((xhr) => {
                const message = xhr.responseJSON?.message || 'Failed to post review.';
                VENYO_UI.showToast(message, 'danger');
            })
            .always(() => VENYO_UI.setLoading(btn, false));
    },

    viewReview: function(resId) {
        const res = this.reservations.find(r => r.id == resId || r.hashed_id == resId);
        if (!res || !res.review) return;
        
        let starsHtml = '';
        for (let i = 1; i <= 5; i++) {
            starsHtml += `<i class="fa${i <= res.review.rating ? 's' : 'r'} fa-star" style="color: #f1c40f; font-size: 24px; margin: 0 2px;"></i>`;
        }

        Swal.fire({
            title: 'Your Review',
            html: `
                <div class="mt-3 mb-4">${starsHtml}</div>
                <div class="p-3" style="background: #f8f9fa; border-radius: 15px; font-style: italic; color: #444; line-height: 1.6;">
                    "${res.review.comment}"
                </div>
            `,
            showCloseButton: true,
            showConfirmButton: false,
            background: '#fff',
            customClass: {
                popup: 'venyo-customer-modal premium-review-modal'
            }
        });
    },

    saveProfile: function() {
        const btn = $('.save-btn').first();
        const $form = $('#account-tab');

        // Reset states
        $form.find('.form-control').removeClass('is-invalid shake');

        const data = {
            firstName: $('#firstName').val().trim(),
            lastName: $('#lastName').val().trim(),
            phone: $('#phone').val().trim()
        };

        // Validation
        let isValid = true;
        if (!data.firstName) { isValid = false; $('#firstName').addClass('is-invalid shake'); }
        if (!data.lastName) { isValid = false; $('#lastName').addClass('is-invalid shake'); }
        if (!data.phone) { isValid = false; $('#phone').addClass('is-invalid shake'); }

        if (!isValid) {
            VENYO_UI.showToast('Please fill in all required fields.', 'warning');
            return;
        }

        data.name = data.firstName + ' ' + data.lastName;

        // Release A (CRM): optional birthday (day and month only). Both empty = remove it.
        const bDay = $('#birthDay').val();
        const bMonth = $('#birthMonth').val();
        if ((bDay && !bMonth) || (!bDay && bMonth)) {
            VENYO_UI.showToast('Please choose both the day and the month of your birthday.', 'warning');
            return;
        }
        data.birth_day = bDay ? parseInt(bDay, 10) : null;
        data.birth_month = bMonth ? parseInt(bMonth, 10) : null;

        VENYO_UI.setLoading(btn, true);
        VENYO_API.put('/customer/profile', data, true)
            .done(function(response) {
                if (response.success) {
                    VENYO_UI.showToast('Profile updated successfully!', 'success');
                    localStorage.setItem(VENYO_CONFIG.STORAGE_KEYS.CUSTOMER_DATA, JSON.stringify(response.data.user || response.data));
                    VENYO_AUTH.updateNavbar();
                    VENYO_PROFILE.loadProfile(); // Refresh
                }
            })
            .fail(function(xhr) {
                if (xhr.status === 422) {
                    // Release C6b: some refusals (phone already registered, not a valid mobile, birthday) have a
                    // message but no field list; mark the phone field for the phone ones.
                    const errors = (xhr.responseJSON && xhr.responseJSON.errors) || {};
                    Object.keys(errors).forEach(key => {
                        let field = $(`#${key}`);
                        if (key === 'name') field = $('#firstName, #lastName');
                        field.addClass('is-invalid shake');
                    });
                    if (!Object.keys(errors).length && /phone|mobile/i.test((xhr.responseJSON && xhr.responseJSON.message) || '')) {
                        $('#phone').addClass('is-invalid shake');
                    }
                }
                handleApiError(xhr);
            })
            .always(() => VENYO_UI.setLoading(btn, false));
    },

    hideLoader: function() {
        VENYO_UI.hideLoader();
        $('#profileContainer').css('opacity', '1');
    },

    // Custom Premium Combo Box Logic
    eventSuggestions: [
        { label: 'Birthday', icon: 'fas fa-cake-candles' },
        { label: 'Anniversary', icon: 'fas fa-heart' },
        { label: 'Engagement', icon: 'fas fa-ring' },
        { label: 'Graduation', icon: 'fas fa-graduation-cap' },
        { label: 'First Date', icon: 'fas fa-glass-cheers' },
        { label: 'Wedding', icon: 'fas fa-church' },
        { label: 'Promotion', icon: 'fas fa-briefcase' }
    ],

    showCombo: function() {
        this.renderComboSuggestions();
        $('#comboResults').removeClass('hidden-element');
    },

    toggleCombo: function() {
        if ($('#comboResults').hasClass('hidden-element')) {
            this.showCombo();
        } else {
            this.hideCombo();
        }
    },

    hideCombo: function() {
        $('#comboResults').addClass('hidden-element');
    },

    filterCombo: function() {
        const query = $('#eventName').val().toLowerCase();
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
                <div class="combo-result-item" onclick="VENYO_PROFILE.selectSuggestion('${s.label}')">
                    <i class="${s.icon}"></i> ${s.label}
                </div>
            `);
            container.append(item);
        });

        container.removeClass('hidden-element');
    },

    selectSuggestion: function(label) {
        $('#eventName').val(label).removeClass('is-invalid');
        this.hideCombo();
    },

    handleAvatarUpload: function(e) {
        const file = e.target.files[0];
        if (!file) return;

        if (!file.type.match('image.*')) {
            VENYO_UI.showToast('Please select an image file.', 'warning');
            return;
        }

        const formData = new FormData();
        formData.append('avatar', file);

        const token = localStorage.getItem(VENYO_CONFIG.STORAGE_KEYS.CUSTOMER_TOKEN);
        
        // Show progress UI immediately
        $('#uploadProgress').removeClass('hidden-element');
        $('#popupOptions').addClass('hidden-element');
        $('#progressBar').css('width', '0%').attr('aria-valuenow', 0);
        $('#progressText').text('0%');

        const xhr = new XMLHttpRequest();
        
        xhr.upload.addEventListener('progress', function(event) {
            if (event.lengthComputable) {
                const percent = Math.round((event.loaded / event.total) * 100);
                $('#progressBar').css('width', percent + '%').attr('aria-valuenow', percent);
                $('#progressText').text(percent + '%');
            }
        });

        xhr.onreadystatechange = function() {
            if (xhr.readyState === XMLHttpRequest.DONE) {
                if (xhr.status === 200) {
                    try {
                        const response = JSON.parse(xhr.responseText);
                        if (response.success) {
                            const avatarUrl = response.data.avatar_url;
                            
                            // Bind error handler before setting new src
                            $('#profilePicture').off('error').on('error', function() {
                                const names = ($('#firstName').val() + ' ' + $('#lastName').val()).split(' ');
                                VENYO_PROFILE.setInitialsAvatar(names[0] || 'U', names[1] || '');
                                VENYO_PROFILE.hasCustomAvatar = false;
                                VENYO_PROFILE.updateDeleteBtnState();
                                $(this).off('error');
                            });

                            $('#profilePicture').attr('src', avatarUrl);
                            VENYO_PROFILE.hasCustomAvatar = true;
                            VENYO_PROFILE.updateDeleteBtnState();
                            
                            VENYO_UI.showToast('Profile photo updated!', 'success');
                            if (typeof VENYO_AUTH !== 'undefined') VENYO_AUTH.updateNavbar();
                        } else {
                            VENYO_UI.showToast(response.message || 'We couldn\'t update your photo. Please try again.', 'danger');
                        }
                    } catch (err) {
                        VENYO_UI.showToast('Error parsing server response.', 'danger');
                    }
                } else {
                    VENYO_UI.showToast('We encountered an issue while uploading. Please try again later.', 'danger');
                }
                
                // Cleanup UI
                setTimeout(() => {
                    $('#uploadProgress').addClass('hidden-element');
                    $('#popupOptions').removeClass('hidden-element');
                    $('#fileInput').val('');
                    closePicturePopup();
                }, 500);
            }
        };

        xhr.open('POST', VENYO_CONFIG.API_BASE_URL + '/customer/profile/avatar', true);
        xhr.setRequestHeader('Authorization', 'Bearer ' + token);
        xhr.send(formData);
    },

    removeAvatar: function() {
        VENYO_UI.showToast('Removing photo...', 'info');
        
        VENYO_API.delete('/customer/profile/avatar', null, true)
            .done(function(response) {
                if (response.success) {
                    const firstName = $('#firstName').val() || '';
                    const lastName = $('#lastName').val() || '';
                    VENYO_PROFILE.setInitialsAvatar(firstName, lastName);
                    
                    VENYO_PROFILE.hasCustomAvatar = false;
                    VENYO_PROFILE.updateDeleteBtnState();
                    VENYO_UI.showToast('Profile photo removed!', 'success');
                    if (typeof VENYO_AUTH !== 'undefined') VENYO_AUTH.updateNavbar();
                }
            })
            .fail(handleApiError)
            .always(() => closePicturePopup());
    },

    renderDates: function(dates) {
        const list = $('#important-dates-list');
        list.empty();

        if (!dates || dates.length === 0) {
            list.html(`
                <div class="text-center py-4 bg-light rounded-lg border-2 dashed" style="border: 2px dashed #eee;">
                    <i class="fas fa-calendar-alt fa-3x mb-3" style="color: #dee2e6;"></i>
                    <p class="text-muted">No important dates added yet.</p>
                </div>
            `);
            return;
        }

        dates.forEach(date => {
            const dateObj = new Date(date.date);
            const dateStr = dateObj.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' });
            
            // Determine icon based on type
            let icon = 'fa-calendar-day';
            if (date.type === 'birthday') icon = 'fa-birthday-cake';
            if (date.type === 'anniversary') icon = 'fa-heart';
            if (date.type === 'other') icon = 'fa-star';

            const displayLabel = (date.type === 'other' && date.label) ? date.label : date.type;

            const item = `
                <div class="date-card">
                    <div class="date-icon-wrapper">
                        <i class="fas ${icon}"></i>
                    </div>
                    <div class="date-content">
                        <span class="date-label">${displayLabel}</span>
                        <span class="date-value">
                            <i class="far fa-clock"></i> ${dateStr}
                        </span>
                    </div>
                    <div class="date-actions">
                        <button class="delete-date-btn" onclick="VENYO_PROFILE.deleteDate('${date.id}')" title="Delete date">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                </div>
            `;
            list.append(item);
        });
    },

    addDate: function() {
        const eventName = $('#eventName').val().trim();
        const date = $('#newDateValue').val();
        const btn = $('button[onclick="VENYO_PROFILE.addDate()"]');

        if (!eventName) {
            VENYO_UI.showToast('Please specify the occasion!', 'warning');
            $('#eventName').addClass('is-invalid shake');
            setTimeout(() => $('#eventName').removeClass('shake'), 500);
            return;
        }

        if (!date) {
            VENYO_UI.showToast('When is this social moment?', 'warning');
            return;
        }

        // Map selection keywords to internal API types
        let type = 'other';
        let label = eventName;
        
        const lowerName = eventName.toLowerCase();
        if (lowerName === 'birthday') {
            type = 'birthday';
            label = '';
        } else if (lowerName === 'anniversary') {
            type = 'anniversary';
            label = '';
        }

        VENYO_UI.setLoading(btn, true);
        const payload = { type, date };
        if (label) payload.label = label;

        VENYO_API.post('/customer/profile/dates', payload, true)
            .done(function(response) {
                if (response.success) {
                    VENYO_UI.showToast('Celebration added!', 'success');
                    $('#eventName').val('').removeClass('is-invalid');
                    $('#newDateValue').val('');
                    VENYO_PROFILE.loadProfile();
                }
            })
            .fail(handleApiError)
            .always(() => VENYO_UI.setLoading(btn, false));
    },

    deleteDate: function(id) {
        Swal.fire({
            title: 'Are you sure?',
            text: "You won't be able to revert this!",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Yes, delete it!'
        }).then((result) => {
            if (result.isConfirmed) {
                VENYO_API.delete('/customer/profile/dates/' + id, null, true)
                    .done(function(response) {
                        if (response.success) {
                            VENYO_UI.showToast('Date removed.', 'success');
                            VENYO_PROFILE.loadProfile();
                        }
                    })
                    .fail(handleApiError);
            }
        });
    },

    changePassword: function() {
        const current = $('#currentPassword').val();
        const btn = $('#security-tab .save-btn');
        const $form = $('#security-tab');

        // Reset states
        $form.find('.form-control').removeClass('is-invalid shake');

        const data = {
            current_password: $('#currentPassword').val(),
            password: $('#newPassword').val(),
            password_confirmation: $('#confirmPassword').val()
        };

        // Validation
        let isValid = true;
        if (!data.current_password) { isValid = false; $('#currentPassword').addClass('is-invalid shake'); }
        if (!data.password || data.password.length < 8) { isValid = false; $('#newPassword').addClass('is-invalid shake'); }
        if (data.password !== data.password_confirmation) { isValid = false; $('#confirmPassword').addClass('is-invalid shake'); }

        if (!isValid) {
            VENYO_UI.showToast('Please check your password entries.', 'warning');
            return;
        }

        VENYO_UI.setLoading(btn, true);
        VENYO_API.put('/customer/profile/password', data, true)
            .done(function(response) {
                if (response.success) {
                    VENYO_UI.showToast('Password updated successfully!', 'success');
                    $('#currentPassword, #newPassword, #confirmPassword').val('');
                }
            })
            .fail(function(xhr) {
                if (xhr.status === 422) {
                    const errors = (xhr.responseJSON && xhr.responseJSON.errors) || {};
                    Object.keys(errors).forEach(key => {
                        const fieldId = key === 'current_password' ? 'currentPassword' : 
                                      (key === 'password' ? 'newPassword' : key);
                        $(`#${fieldId}`).addClass('is-invalid shake');
                    });
                }
                handleApiError(xhr);
            })
            .always(() => VENYO_UI.setLoading(btn, false));
    },

    loadDiningHistory: function() {
        const listContainer = $('#reservations-list');
        const emptyState = $('#empty-reservations');
        
        // Clear existing timers
        if (this.timers) {
            this.timers.forEach(t => clearInterval(t));
        }
        this.timers = [];

        VENYO_API.get('/customer/reservations', null, true)
            .done((response) => {
                listContainer.find('.loading-state').remove();
                
                if (response.success && response.data && response.data.length > 0) {
                    const reservations = response.data;
                    this.reservations = reservations; // Store for lookup
                    
                    $('#statTotalVisits').text(reservations.length);
                    $('#statUniqueRestaurants').text([...new Set(reservations.map(r => r.restaurant_id))].length);
                    $('#statCompleted').text(reservations.filter(r => r.status === 'accepted' || r.status === 'completed').length);
                    $('#statPending').text(reservations.filter(r => r.status === 'pending').length);
                    
                    listContainer.empty();
                    
                    reservations.forEach((res, index) => {
                        const gradientColors = ['linear-gradient(135deg, #5f2265, #7a2d82)', 'linear-gradient(135deg, #dc3545, #c82333)', 'linear-gradient(135deg, #28a745, #20c997)', 'linear-gradient(135deg, #007bff, #0056b3)', 'linear-gradient(135deg, #fd7e14, #e55d00)'];
                        const icons = ['fa-utensils', 'fa-pizza-slice', 'fa-bowl-food', 'fa-burger', 'fa-fish'];
                        const statusColor = this.getStatusColor(res.status);
                        const statusIcon = this.getStatusIcon(res.status);
                        const formattedDate = new Date(res.reservation_date).toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
                        
                        const canReview = ['accepted', 'completed'].includes(res.status) && !res.has_review;

                        const cardHtml = `
                            <div class="reservation-card-group" onclick="location.href='reservation-details.html?reservation_id=${res.id}'" style="cursor: pointer;">
                                <div class="benefit-card reservation-card" style="border-left: 4px solid ${statusColor};">
                                    <div class="benefit-header" style="display: flex; align-items: flex-start; gap: 15px;">
                                        <div class="benefit-logo" style="background: ${gradientColors[index % 5]}; color: white; flex-shrink: 0;">
                                            <i class="fas ${icons[index % 5]}"></i>
                                        </div>
                                        <div style="flex: 1;">
                                            <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 10px;">
                                                <div>
                                                    <h3 class="benefit-title" style="margin-bottom: 5px;">${res.restaurant?.name_en || 'Restaurant'}</h3>
                                                    <p style="color: #6c757d; margin: 0; font-size: 14px;">
                                                        <i class="fas fa-map-marker-alt" style="margin-right: 5px;"></i>${res.restaurant?.area?.name_en || 'Cairo'}
                                                    </p>
                                                </div>
                                                <span style="background: ${statusColor}15; color: ${statusColor}; padding: 5px 12px; border-radius: 20px; font-size: 12px; font-weight: 600;">
                                                    <i class="fas ${statusIcon}" style="margin-right: 5px;"></i>${res.status.toUpperCase()}
                                                </span>
                                            </div>
                                            <div style="display: flex; flex-wrap: wrap; gap: 20px; margin-top: 15px; padding-top: 15px; border-top: 1px solid #eee;">
                                                <div><small style="color: #adb5bd; display: block;">Date</small><span style="color: #495057; font-weight: 500;"><i class="fas fa-calendar" style="margin-right: 5px; color: #5f2265;"></i>${formattedDate}</span></div>
                                                <div><small style="color: #adb5bd; display: block;">Time</small><span style="color: #495057; font-weight: 500;"><i class="fas fa-clock" style="margin-right: 5px; color: #5f2265;"></i>${res.time_slot?.start_time?.substring(0, 5) || 'N/A'}</span></div>
                                                <div><small style="color: #adb5bd; display: block;">Party Size</small><span style="color: #495057; font-weight: 500;"><i class="fas fa-users" style="margin-right: 5px; color: #5f2265;"></i>${res.guests_count || res.party_size || 0} Guests</span></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                ${res.status === 'hold' ? `
                                    <div class="reservation-actions status-hold" style="margin-top: 0; border-top: 1px dashed #e91e63;">
                                        <div class="status-message">
                                            <i class="fas fa-hourglass-half"></i>
                                            Action Required: Completing in <span class="lock-timer" data-until="${res.locked_until}">--:--</span>
                                        </div>
                                        <div class="status-actions">
                                            <button onclick="event.stopPropagation(); VENYO_PROFILE.cancelReservation('${res.id}', this)" class="btn btn-sm btn-outline-danger">
                                                Cancel
                                            </button>
                                            <button onclick="event.stopPropagation(); VENYO_PROFILE.continueReservation('${res.id}')" class="btn btn-sm btn-danger">
                                                Continue
                                            </button>
                                        </div>
                                    </div>
                                ` : ''}

                                ${res.status === 'pending' ? `
                                    <div class="reservation-actions status-pending" style="margin-top: 0; border-top: 1px dashed #f1c40f;">
                                        <div class="status-message">
                                            <i class="fas fa-info-circle"></i>
                                            Waiting for restaurant confirmation...
                                        </div>
                                        <button onclick="event.stopPropagation(); VENYO_PROFILE.cancelReservation('${res.id}', this)" class="btn btn-sm btn-outline-danger">
                                            Cancel
                                        </button>
                                    </div>
                                ` : ''}

                                ${(!['hold', 'pending'].includes(res.status)) ? `
                                    <div class="reservation-actions">
                                        <a href="reservation-details.html?reservation_id=${res.id}" onclick="event.stopPropagation()" class="add-btn">
                                            <i class="fas fa-info-circle"></i> View
                                        </a>
                                        <a href="restaurant-details.html?slug=${res.restaurant?.slug}#book" onclick="event.stopPropagation()" class="save-btn">
                                            <i class="fas fa-redo"></i> Rebook
                                        </a>

                                        ${canReview ? `
                                            <button onclick="event.stopPropagation(); window.location.href='reservation-details.html?reservation_id=${res.id}'" class="btn btn-sm btn-outline-warning btn-review">
                                                <i class="fas fa-star"></i> Write Review
                                            </button>
                                        ` : (res.has_review ? `
                                            <button onclick="event.stopPropagation(); VENYO_PROFILE.viewReview('${res.id}')" class="btn btn-sm btn-outline-info btn-review">
                                                <i class="fas fa-eye"></i> View Review
                                            </button>
                                        ` : (['accepted', 'completed'].includes(res.status) ? '' : `
                                            <button disabled class="btn btn-sm btn-light text-muted btn-review">
                                                <i class="fas fa-star"></i> Review Locked
                                            </button>
                                        `))}

                                        ${(res.status === 'accepted') ? `
                                            <button onclick="event.stopPropagation(); VENYO_PROFILE.cancelReservation('${res.id}', this)" class="btn btn-sm btn-outline-danger btn-cancel">
                                                <i class="fas fa-times-circle"></i> Cancel
                                            </button>
                                        ` : ''}
                                    </div>
                                ` : ''}
                            </div>
                        `;
                        listContainer.append(cardHtml);
                    });
                    emptyState.addClass('hidden-element');
                    this.startCountdownTimers();
                } else {
                    listContainer.empty();
                    emptyState.removeClass('hidden-element');
                    $('#statTotalVisits, #statUniqueRestaurants, #statCompleted, #statPending').text('0');
                }
            })
            .fail(() => {
                listContainer.find('.loading-state').html('<div class="text-center py-4"><p>Failed to load reservations.</p><button class="btn btn-sm btn-outline-primary" onclick="VENYO_PROFILE.loadDiningHistory()">Retry</button></div>');
            });
    },

    getStatusIcon: function(status) {
        switch(status) {
            case 'accepted': case 'completed': return 'fa-check-circle';
            case 'pending': case 'hold': return 'fa-clock';
            case 'rejected': return 'fa-times-circle';
            case 'cancelled': case 'canceled': return 'fa-ban';
            case 'no_show': return 'fa-user-times';
            default: return 'fa-question-circle';
        }
    },

    getStatusColor: function(status) {
        switch(status) {
            case 'accepted': case 'completed': return '#28a745';
            case 'pending': case 'hold': return '#ffc107';
            case 'rejected': return '#dc3545';
            case 'cancelled': case 'canceled': return '#6c757d';
            case 'no_show': return '#c96a00';
            default: return '#5f2265';
        }
    },

    loadFavourites: function() {
        const container = $('#favourites-list');
        const emptyState = $('#empty-favorites');
        
        VENYO_API.get('/customer/favorites', null, true)
            .done((response) => {
                container.find('.loading-state').remove();
                
                if (response.success && response.data && response.data.length > 0) {
                    this.renderFavourites(response.data);
                    emptyState.addClass('hidden-element');
                    container.show();
                } else {
                    container.empty();
                    emptyState.removeClass('hidden-element');
                }
            })
            .fail(() => {
                container.find('.loading-state').html('<div class="text-center py-4"><p>Failed to load favorites.</p><button class="btn btn-sm btn-outline-primary" onclick="VENYO_PROFILE.loadFavourites()">Retry</button></div>');
            });
    },

    renderFavourites: function(favorites) {
        const container = $('#favourites-list');
        container.empty();

        favorites.forEach((fav, index) => {
            const res = fav.restaurant;
            if (!res) return;

            const gradientColors = ['linear-gradient(135deg, #5f2265, #7a2d82)', 'linear-gradient(135deg, #dc3545, #c82333)', 'linear-gradient(135deg, #28a745, #20c997)', 'linear-gradient(135deg, #007bff, #0056b3)', 'linear-gradient(135deg, #fd7e14, #e55d00)'];
            const icons = ['fa-utensils', 'fa-pizza-slice', 'fa-bowl-food', 'fa-burger', 'fa-fish'];

            const cardHtml = `
                <div class="col-12 mb-3">
                    <div class="benefit-card reservation-card" style="margin-bottom: 0; transition: all 0.3s ease; border-left: 4px solid #e91e63;">
                        <div class="benefit-header" style="display: flex; align-itemstart; gap: 15px;">
                            <div class="benefit-logo" style="background: ${gradientColors[index % 5]}; color: white; flex-shrink: 0;">
                                <i class="fas ${icons[index % 5]}"></i>
                            </div>
                            <div style="flex: 1;">
                                <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 10px;">
                                    <div>
                                        <h3 class="benefit-title" style="margin-bottom: 5px;">${res.name_en}</h3>
                                        <p style="color: #6c757d; margin: 0; font-size: 14px;">
                                            <i class="fas fa-map-marker-alt" style="margin-right: 5px;"></i>${res.area?.name_en || 'Cairo'}
                                        </p>
                                    </div>
                                    <button onclick="VENYO_PROFILE.toggleFavorite('${res.id}', this)" 
                                            class="fav-btn active" 
                                            style="background: #fff0f3; border: none; width: 35px; height: 35px; border-radius: 50%; color: #e91e63; display: flex; align-items: center; justify-content: center; cursor: pointer; transition: all 0.2s;">
                                        <i class="fas fa-heart"></i>
                                    </button>
                                </div>
                                <div style="display: flex; flex-wrap: wrap; gap: 20px; margin-top: 15px; padding-top: 15px; border-top: 1px solid #eee;">
                                    <div><small style="color: #adb5bd; display: block;">Type</small><span style="color: #495057; font-weight: 500;">${res.type?.name_en || 'Casual'}</span></div>
                                    <div><small style="color: #adb5bd; display: block;">Cuisine</small><span style="color: #495057; font-weight: 500;">${res.cuisine?.name_en || 'International'}</span></div>
                                    <div><small style="color: #adb5bd; display: block;">Rating</small><span style="color: #495057; font-weight: 500;"><i class="fas fa-star" style="color: #ffc107; margin-right: 5px;"></i>${res.rating || 'N/A'}</span></div>
                                </div>
                            </div>
                        </div>
                        <div style="display: flex; gap: 10px; margin: 15px 0; padding-top: 15px; border-top: 1px dashed #eee;">
                            <a href="restaurant-details.html?slug=${res.slug}" class="add-btn" style="padding: 8px 16px; font-size: 13px; margin: 0; text-decoration: none; display: inline-flex; align-items: center;">
                                <i class="fas fa-info-circle" style="margin-right: 5px;"></i> View Restaurant
                            </a>
                            <a href="restaurant-details.html?slug=${res.slug}#book" class="save-btn" style="padding: 8px 16px; font-size: 13px; margin: 0; text-decoration: none; display: inline-flex; align-items: center;">
                                <i class="fas fa-calendar-check" style="margin-right: 5px;"></i> Book a Table
                            </a>
                        </div>
                    </div>
                </div>
            `;
            container.append(cardHtml);
        });
    },

    toggleFavorite: function(restaurantId, btn) {
        $(btn).prop('disabled', true).css('opacity', '0.7');
        
        VENYO_API.post('/customer/favorites/toggle', { restaurant_id: restaurantId }, true)
            .done((response) => {
                if (response.success) {
                    VENYO_UI.showToast(response.message, 'success');
                    // Refresh the list as we are in the profile view
                    this.loadFavourites();
                }
            })
            .fail(handleApiError)
            .always(() => $(btn).prop('disabled', false).css('opacity', '1'));
    },

    cancelReservation: function(reservationId, btn) {
        Swal.fire({
            title: 'Cancel Reservation?',
            text: "Are you sure you want to cancel this booking?",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Yes, cancel it'
        }).then((result) => {
            if (result.isConfirmed) {
                const $btn = $(btn);
                VENYO_UI.setLoading($btn, true);
                
                VENYO_API.post(`/customer/reservations/${reservationId}/cancel`, null, true)
                    .done((response) => {
                        if (response.success) {
                            VENYO_UI.showToast('Reservation canceled successfully', 'success');
                            this.loadDiningHistory();
                        }
                    })
                    .fail(handleApiError)
                    .always(() => VENYO_UI.setLoading($btn, false));
            }
        });
    },

    startCountdownTimers: function() {
        $('.lock-timer').each((i, el) => {
            const until = new Date($(el).data('until')).getTime();
            
            const timer = setInterval(() => {
                const now = new Date().getTime();
                const diff = until - now;

                if (diff <= 0) {
                    clearInterval(timer);
                    $(el).text('Expired');
                    setTimeout(() => this.loadDiningHistory(), 2000);
                    return;
                }

                const minutes = Math.floor(diff / 60000);
                const seconds = Math.floor((diff % 60000) / 1000);
                $(el).text(`${minutes}:${seconds < 10 ? '0' : ''}${seconds}`);
            }, 1000);

            this.timers.push(timer);
        });
    },

    continueReservation: function(id) {
        sessionStorage.setItem('pending_reservation_id', id);
        window.location.href = 'complete-reservation.html';
    },

    // Email Verification Methods
    checkEmailVerification: function() {
        const emailVerified = localStorage.getItem('email_verified');
        if (emailVerified === 'true') {
            $('#emailVerificationWarning').hide();
        } else {
            $('#emailVerificationWarning').show();
        }
    }
};

// Helpers
function handleApiError(xhr) {
    if (xhr.status === 422 && xhr.responseJSON?.errors) {
        const firstError = Object.values(xhr.responseJSON.errors)[0][0];
        VENYO_UI.showToast(firstError, 'danger');
    } else {
        const message = xhr.responseJSON?.message || 'An unexpected error occurred. Please try again.';
        VENYO_UI.showToast(message, 'danger');
    }
}

// Global scope
window.switchTab = function(tabName) {
    $('.tab-content').removeClass('active');
    $('.tab-btn').removeClass('active');
    $(`#${tabName}-tab`).addClass('active');
    $(`button[onclick="switchTab('${tabName}')"]`).addClass('active');
    history.replaceState(null, null, '#' + tabName);

    if (tabName === 'dining-history') {
        VENYO_PROFILE.loadDiningHistory();
    } else if (tabName === 'favourites') {
        VENYO_PROFILE.loadFavourites();
    } else if (tabName === 'rewards') {
        VENYO_PROFILE.loadRewards();
    }
};

window.openPicturePopup = function() { $('#picturePopup').addClass('show'); };
window.closePicturePopup = function() { $('#picturePopup').removeClass('show'); };
window.selectPicture = function() { $('#fileInput').click(); };
window.removePicture = function() { VENYO_PROFILE.removeAvatar(); };

$(document).ready(function() {
    $('#fileInput').on('change', function(e) { VENYO_PROFILE.handleAvatarUpload(e); });
});
