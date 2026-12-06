const BUSINESS_REGISTER = {
    currentStep: 1,
    allAreas: [],
    email: '',
    resendTimer: null,
    PAYOUT_WALLETS: ['vodafone', 'etisalat', 'orange', 'bank_wallet'],
    PAYOUT_BANKS: ['bank_card', 'instant_bank'],

    togglePayoutFields: function() {
        const issuer = $('#payout_issuer').val();
        $('#payout-wallet-fields').toggleClass('d-none', !this.PAYOUT_WALLETS.includes(issuer));
        $('#payout-bank-fields').toggleClass('d-none', !this.PAYOUT_BANKS.includes(issuer));
    },

    init: function() {
        this.loadAreas();
        this.loadTypes();
        this.setupEventListeners();
    },

    setupEventListeners: function() {
        $('#venyoRegisterForm').on('submit', (e) => {
            e.preventDefault();
            this.submitRegistration();
        });

        // Handle enter key on verification code
        $('#verification_code').on('keypress', (e) => {
            if (e.which == 13) {
                this.verifyEmail();
            }
        });
    },

    loadAreas: function() {
        VENYO_API.get('/customer/areas').done((response) => {
            if (response.success) {
                this.allAreas = response.data;
                const areaSelect = $('#area_id');
                areaSelect.empty().append('<option value="">Select Area</option>');
                this.allAreas.forEach(area => {
                    areaSelect.append(`<option value="${area.id}">${area.name_en}</option>`);
                });
            }
        });
    },

    loadTypes: function() {
        VENYO_API.get('/customer/types').done((response) => {
            if (response.success) {
                const typeSelect = $('#restaurant_type_id');
                typeSelect.empty().append('<option value="">Establishment Type</option>');
                response.data.forEach(type => {
                    typeSelect.append(`<option value="${type.id}">${type.name_en}</option>`);
                });
            }
        });
    },

    loadSubAreas: function(areaId) {
        const subAreaSelect = $('#sub_area_id');
        subAreaSelect.empty().append('<option value="">Select Sub-Area</option>');
        if (!areaId) return;

        const selectedArea = this.allAreas.find(a => a.id == areaId);
        if (selectedArea && selectedArea.sub_areas) {
            selectedArea.sub_areas.forEach(sub => {
                subAreaSelect.append(`<option value="${sub.id}">${sub.name_en}</option>`);
            });
        }
    },

    goToStep: function(step) {
        if (step > this.currentStep && !this.validateCurrentStep()) {
            return;
        }

        this.currentStep = step;
        
        // Update visibility of form steps
        $('.step-content').addClass('d-none');
        $(`#step${step}-content`).removeClass('d-none').addClass('fadeIn');

        // Update progress bar
        $('.progress-step').removeClass('active');
        $(`.progress-step[data-step="${step}"]`).addClass('active');
        
        // Update progress fill
        const progressPercent = ((step - 1) / 3) * 100;
        $('#progress-fill').css('width', progressPercent + '%');

        // Update visual info panes (left side)
        $('.visual-step-info').addClass('d-none');
        $(`#visual-info-${step}`).removeClass('d-none').addClass('fadeIn');

        // Update header texts
        const titles = {
            1: 'Account Creation',
            2: 'Restaurant Profile',
            3: 'Payout Account',
            4: 'Verify Ownership'
        };
        const subtitles = {
            1: 'Please provide your professional details',
            2: 'Showcase your restaurant to our VIP guests',
            3: 'Add where you receive your earnings',
            4: 'Confirm your email to activate account'
        };

        $('#step-title').text(titles[step] || titles[1]);
        $('#step-subtitle').text(subtitles[step] || subtitles[1]);

        // Hide auth links on the final (verify) step
        if (step === 4) {
            $('#auth-links').addClass('d-none');
        } else {
            $('#auth-links').removeClass('d-none');
        }

        // Scroll to top of card on mobile
        if ($(window).width() < 991) {
            $('html, body').animate({
                scrollTop: $(".register-glass-card").offset().top - 20
            }, 500);
        }
    },

    validateCurrentStep: function() {
        if (this.currentStep === 1) {
            const name = $('#owner_name').val();
            const email = $('#owner_email').val();
            const phone = $('#owner_phone').val();
            const password = $('#owner_password').val();
            const confirm = $('#owner_password_confirmation').val();

            if (!name || !email || !phone || !password) {
                VENYO_UI.showToast('Please fill in all required fields.', 'warning');
                return false;
            }

            if (!this.validateEgyptianPhone(phone)) {
                VENYO_UI.showToast('Please enter a valid Egyptian phone number.', 'warning');
                $('#owner_phone').addClass('input-shake').focus();
                setTimeout(() => $('#owner_phone').removeClass('input-shake'), 800);
                return false;
            }

            if (password !== confirm) {
                VENYO_UI.showToast('Passwords do not match.', 'danger');
                return false;
            }

            if (password.length < 8) {
                VENYO_UI.showToast('Password must be at least 8 characters.', 'warning');
                return false;
            }

            localStorage.setItem('temp_owner_email', email);
            this.email = email; // Store for verification step
            return true;
        }
        if (this.currentStep === 2) {
            return this.validateStep2();
        }
        if (this.currentStep === 3) {
            return this.validatePayout();
        }
        return true;
    },

    // Removed updateVisualPane as it's handled by ID toggling now
    

    /**
     * The Partner Agreement has to be accepted before an account is created —
     * it is the only place the restaurant is asked to agree to it.
     */
    validateTerms: function() {
        const $box = $('#partner_terms_box');
        const accepted = $('#partner_terms').is(':checked');

        $box.toggleClass('is-invalid', !accepted);

        if (!accepted) {
            VENYO_UI.showToast('Please accept the Restaurant Partner Agreement to continue.', 'warning');
            $('html, body').animate({ scrollTop: $box.offset().top - 120 }, 300);
        }

        return accepted;
    },

    submitRegistration: function() {
        if (!this.validateStep2() || !this.validatePayout() || !this.validateTerms()) {
            return;
        }

        const data = {
            name: $('#owner_name').val(),
            email: $('#owner_email').val(),
            phone: $('#owner_phone').val(),
            password: $('#owner_password').val(),
            password_confirmation: $('#owner_password_confirmation').val(),
            restaurant_name: $('#restaurant_name').val(),
            restaurant_name_ar: $('#restaurant_name_ar').val(),
            restaurant_type_id: $('#restaurant_type_id').val(),
            area_id: $('#area_id').val(),
            sub_area_id: $('#sub_area_id').val(),
            restaurant_phone: $('#restaurant_phone').val(),
            menu_link: $('#menu_link').val(),
            payout_issuer: $('#payout_issuer').val(),
            payout_national_id: $('#payout_national_id').val().trim()
        };

        // Attach issuer-specific payout details
        const issuer = data.payout_issuer;
        if (this.PAYOUT_WALLETS.includes(issuer)) {
            data.payout_msisdn = $('#payout_msisdn').val().trim();
        } else if (this.PAYOUT_BANKS.includes(issuer)) {
            data.payout_full_name = $('#payout_full_name').val().trim();
            data.payout_bank_account_number = $('#payout_bank_account_number').val().trim();
            data.payout_bank_code = $('#payout_bank_code').val().trim();
        }

        const btn = $('#step3-content button:not(.secondary)');
        VENYO_UI.setLoading(btn, true);

        VENYO_API.post('/restaurant/register', data)
            .done((response) => {
                if (response.success) {
                    $('#display-email').text(this.email);
                    this.goToStep(4);
                    this.startResendTimer();
                    VENYO_UI.showToast('Account initialized. Authorization code sent.', 'success');
                } else {
                    VENYO_UI.showToast(response.message || 'Registration failure.', 'danger');
                }
            })
            .fail((xhr) => {
                if (xhr.status === 422) {
                    const errors = xhr.responseJSON.errors;
                    
                    // Check for duplicate email error
                    if (errors.email) {
                        VENYO_UI.showToast('This email is already registered. Please use another or log in.', 'error');
                        this.goToStep(1);
                        $('#owner_email').addClass('input-shake').focus();
                        setTimeout(() => $('#owner_email').removeClass('input-shake'), 800);
                        return;
                    }

                    const firstError = Object.values(errors)[0][0];
                    VENYO_UI.showToast(firstError, 'danger');
                } else {
                    VENYO_UI.showToast('Registration failed. Please try again.', 'danger');
                }
            })
            .always(() => VENYO_UI.setLoading(btn, false));
    },

    validateStep2: function() {
        const name = $('#restaurant_name').val();
        const nameAr = $('#restaurant_name_ar').val();
        const type = $('#restaurant_type_id').val();
        const area = $('#area_id').val();
        const subArea = $('#sub_area_id').val();
        const phone = $('#restaurant_phone').val();

        if (!name || !nameAr || !type || !area || !subArea || !phone) {
            VENYO_UI.showToast('All restaurant details are mandatory.', 'warning');
            return false;
        }
        return true;
    },

    validatePayout: function() {
        const issuer = $('#payout_issuer').val();
        const nationalId = $('#payout_national_id').val().trim();

        if (!issuer) {
            VENYO_UI.showToast('Please choose how you want to receive your payouts.', 'warning');
            $('#payout_issuer').addClass('input-shake').focus();
            setTimeout(() => $('#payout_issuer').removeClass('input-shake'), 800);
            return false;
        }
        if (!/^\d{14}$/.test(nationalId)) {
            VENYO_UI.showToast('National ID must be exactly 14 digits.', 'warning');
            $('#payout_national_id').addClass('input-shake').focus();
            setTimeout(() => $('#payout_national_id').removeClass('input-shake'), 800);
            return false;
        }
        if (this.PAYOUT_WALLETS.includes(issuer)) {
            const msisdn = $('#payout_msisdn').val().trim();
            if (!/^01\d{9}$/.test(msisdn)) {
                VENYO_UI.showToast('Enter a valid wallet phone number (01XXXXXXXXX).', 'warning');
                $('#payout_msisdn').addClass('input-shake').focus();
                setTimeout(() => $('#payout_msisdn').removeClass('input-shake'), 800);
                return false;
            }
        } else if (this.PAYOUT_BANKS.includes(issuer)) {
            const fullName = $('#payout_full_name').val().trim();
            const account = $('#payout_bank_account_number').val().trim();
            const bankCode = $('#payout_bank_code').val().trim();
            if (!fullName || !account || !bankCode) {
                VENYO_UI.showToast('Fill full name, account/IBAN and bank code for bank payouts.', 'warning');
                return false;
            }
        }
        return true;
    },

    verifyEmail: function() {
        const code = $('#verification_code').val();
        if (!code || code.length !== 6) {
            VENYO_UI.showToast('Please enter a valid 6-digit code.', 'warning');
            return;
        }

        const btn = $('#step3-content .btn-register-fancy');
        VENYO_UI.setLoading(btn, true);

        VENYO_API.post('/restaurant/verify-email', {
            email: this.email,
            code: code
        })
        .done((response) => {
            if (response.success) {                
                VENYO_UI.showToast('Email verified successfully! Opening your dashboard...', 'success');
                
                // Save session using centralized logic
                REST_AUTH.saveSession(response.data);

                setTimeout(() => {
                    window.location.href = 'plans.html';
                }, 2000);
            }
        })
        .fail((xhr) => {
            const msg = xhr.responseJSON?.message || 'Verification failed.';
            VENYO_UI.showToast(msg, 'danger');
        })
        .always(() => VENYO_UI.setLoading(btn, false));
    },

    resendCode: function() {
        if (this.resendTimer) return;
        REST_AUTH.resendCode();
        // Since original logic had its own timer, we can either let REST_AUTH handle it or sync
        // Actually REST_AUTH handles its own timer UI if the selectors match
        // Let's just use it directly.
    },

    startResendTimer: function() {
        let seconds = 60;
        $('#timer-sec').text(seconds);
        $('#resend-link').addClass('d-none');
        $('#resend-timer').removeClass('d-none');

        this.resendTimer = setInterval(() => {
            seconds--;
            $('#timer-sec').text(seconds);
            if (seconds <= 0) {
                this.resetResendLink();
            }
        }, 1000);
    },

    resetResendLink: function() {
        clearInterval(this.resendTimer);
        this.resendTimer = null;
        $('#resend-link').removeClass('d-none');
        $('#resend-timer').addClass('d-none');
    },

    validateEgyptianPhone: function(phone) {
        const regex = /^01[0125][0-9]{8}$/;
        return regex.test(phone);
    }
};

$(document).ready(function() {
    BUSINESS_REGISTER.init();
});
