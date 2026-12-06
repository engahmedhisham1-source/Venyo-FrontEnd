$(document).ready(function () {
    // === Login Handler ===
    $('#restaurantLoginForm').on('submit', function (e) {
        e.preventDefault();
        const btn = $(this).find('button[type="submit"]');
        const data = {
            email: $('#email').val().trim(),
            password: $('#password').val()
        };

        if (!data.email || !data.password) {
            VENYO_UI.showToast('Please fill in all fields.', 'warning');
            return;
        }

        VENYO_UI.setLoading(btn, true);
        VENYO_API.post('/restaurant/login', data)
            .done(function (response) {
                if (response.success) {
                    REST_AUTH.saveSession(response.data);
                    VENYO_UI.showToast('Login successful!', 'success');

                    // State-based redirect
                    setTimeout(() => {
                        if (!response.data.email_verified) {
                            window.location.href = 'verify-email.html';
                        } else if (!response.data.has_active_subscription) {
                            // If verified but no subscription, go to plans
                            window.location.href = 'plans.html';
                        } else {
                            // Full access, go to dashboard (will 404 per user)
                            window.location.href = 'dashboard.html';
                        }
                    }, 1500);
                }
            })
            .fail(function (xhr) {
                VENYO_UI.showToast(xhr.responseJSON?.message || 'Invalid credentials', 'danger');
            })
            .always(() => VENYO_UI.setLoading(btn, false));
    });

    // === Email Verification Handler ===
    $('#verifyEmailForm').on('submit', function (e) {
        e.preventDefault();
        const btn = $(this).find('button[type="submit"]');
        const code = $('#verification_code').val().trim();
        const email = REST_AUTH.getTempEmail() || REST_AUTH.getUser()?.email;

        if (!code || code.length !== 6) {
            VENYO_UI.showToast('Please enter the 6-digit code.', 'warning');
            return;
        }

        VENYO_UI.setLoading(btn, true);
        VENYO_API.post('/restaurant/verify-email', { email, code })
            .done(function (response) {
                if (response.success) {
                    REST_AUTH.saveSession(response.data); // Update token/user
                    VENYO_UI.showToast('Email verified successfully!', 'success');
                    // update the email_verified local storage
                    
                    setTimeout(() => {
                        window.location.href = 'plans.html';
                    }, 1500);
                }
            })
            .fail(function (xhr) {
                VENYO_UI.showToast(xhr.responseJSON?.message || 'Verification failed.', 'danger');
            })
            .always(() => VENYO_UI.setLoading(btn, false));
    });

    // === Forgot Password flow ===
    $('#forgotPasswordForm').on('submit', function (e) {
        e.preventDefault();
        const btn = $(this).find('button[type="submit"]');
        const email = $('#email').val().trim();

        if (!email) {
            VENYO_UI.showToast('Please enter your email.', 'warning');
            return;
        }

        VENYO_UI.setLoading(btn, true);
        VENYO_API.post('/restaurant/forgot-password', { email })
            .done(function (response) {
                localStorage.setItem('reset_email', email);
                VENYO_UI.showToast('Reset code sent to your email.', 'success');
                setTimeout(() => {
                    window.location.href = 'reset-password.html';
                }, 1500);
            })
            .fail(function (xhr) {
                VENYO_UI.showToast(xhr.responseJSON?.message || 'Failed to send reset code.', 'danger');
            })
            .always(() => VENYO_UI.setLoading(btn, false));
    });

    // === Reset Password Handler ===
    $('#resetPasswordForm').on('submit', function (e) {
        e.preventDefault();
        const btn = $(this).find('button[type="submit"]');
        const data = {
            email: localStorage.getItem('reset_email'),
            code: $('#reset_code').val().trim(),
            password: $('#password').val(),
            password_confirmation: $('#confirm_password').val()
        };

        if (!data.code || data.password.length < 8) {
            VENYO_UI.showToast('Please check all fields (password min 8 chars).', 'warning');
            return;
        }

        VENYO_UI.setLoading(btn, true);
        VENYO_API.post('/restaurant/reset-password', data)
            .done(function (response) {
                localStorage.removeItem('reset_email');
                VENYO_UI.showToast('Password reset successful!', 'success');
                setTimeout(() => {
                    window.location.href = 'login.html';
                }, 2000);
            })
            .fail(function (xhr) {
                VENYO_UI.showToast(xhr.responseJSON?.message || 'Failed to reset password.', 'danger');
            })
            .always(() => VENYO_UI.setLoading(btn, false));
    });

    // Initialization & Security Guard
    const publicPages = ['login.html', 'business-register.html', 'forgot-password.html', 'reset-password.html'];
    const isPublicPage = publicPages.some(page => window.location.pathname.includes(page));

    REST_AUTH.checkAccess(isPublicPage);
});

const REST_AUTH = {
    resendTimer: null,

    saveSession: function (data) {
        localStorage.setItem(VENYO_CONFIG.STORAGE_KEYS.OWNER_TOKEN, data.token);
        localStorage.setItem(VENYO_CONFIG.STORAGE_KEYS.OWNER_DATA, JSON.stringify(data.owner));
        // We no longer store email_verified as a separate key
    },

    isLoggedIn: function () {
        return !!localStorage.getItem(VENYO_CONFIG.STORAGE_KEYS.OWNER_TOKEN);
    },

    getUser: function () {
        const data = localStorage.getItem(VENYO_CONFIG.STORAGE_KEYS.OWNER_DATA);
        return data ? JSON.parse(data) : null;
    },

    isEmailVerified: function () {
        const owner = this.getUser();
        return !!(owner && owner.email_verified_at);
    },

    checkAccess: function (isPublicPage = false) {
        const loggedIn = this.isLoggedIn();
        const verified = this.isEmailVerified();
        const path = window.location.pathname;

        if (!loggedIn) {
            if (!isPublicPage) {
                window.location.href = 'login.html';
            }
            return;
        }

        // Handle logged-in redirection
        if (!verified) {
            if (!path.includes('verify-email.html')) {
                window.location.href = 'verify-email.html';
            }
        } else {
            // Verified
            if (path.includes('verify-email.html') || (isPublicPage && !path.includes('business-register.html'))) {
                // If on login or verify-email page but already verified, check subscription
                const owner = this.getUser();
                // Note: we might need to fetch the latest subscription status if not in owner object
                // For now, if just verified, we go to plans.
                window.location.href = 'plans.html';
            }
        }
    },

    getTempEmail: function () {
        return localStorage.getItem('temp_owner_email');
    },

    resendCode: function () {
        if (this.resendTimer) return;

        const email = this.getTempEmail() || this.getUser()?.email;
        if (!email) {
            VENYO_UI.showToast('Email not found. Please log in again.', 'warning');
            return;
        }

        $('#resend-link').addClass('d-none');
        $('#resend-timer').removeClass('d-none');

        VENYO_API.post('/restaurant/resend-verification', { email: email })
            .done(() => {
                VENYO_UI.showToast('A new code has been sent to your email.', 'info');
                this.startResendTimer();
            })
            .fail((xhr) => {
                const msg = xhr.responseJSON?.message || 'Unable to resend code.';
                VENYO_UI.showToast(msg, 'warning');
                this.resetResendLink();
            });
    },

    startResendTimer: function () {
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

    resetResendLink: function () {
        clearInterval(this.resendTimer);
        this.resendTimer = null;
        $('#resend-link').removeClass('d-none');
        $('#resend-timer').addClass('d-none');
    },

    logout: function () {
        localStorage.removeItem(VENYO_CONFIG.STORAGE_KEYS.OWNER_TOKEN);
        localStorage.removeItem(VENYO_CONFIG.STORAGE_KEYS.OWNER_DATA);
        localStorage.removeItem('venyo_restaurant_id');
        window.location.href = 'login.html';
    }
};
