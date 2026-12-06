$(document).ready(function() {
    // === Registration ===
    $('#signupForm').on('submit', function(e) {
        e.preventDefault();
        const $form = $(this);
        const btn = $form.find('button[type="submit"]');

        // Reset previous validation states
        $form.find('.form-control, .password-input-group, .terms-checkbox').removeClass('is-invalid error-highlight shake');
        $('#termsError').hide().attr('style', 'display: none !important;');

        const data = {
            firstName: $('#firstName').val().trim(),
            lastName: $('#lastName').val().trim(),
            email: $('#email').val().trim(),
            phone: $('#phone').val().trim(),
            password: $('#password').val(),
            password_confirmation: $('#confirmPassword').val(),
            terms: $('#terms').is(':checked')
        };

        // Release A (CRM): optional birthday (day and month only)
        if ($('#birthDay').val() && $('#birthMonth').val()) {
            data.birth_day = parseInt($('#birthDay').val(), 10);
            data.birth_month = parseInt($('#birthMonth').val(), 10);
        }

        // Manual validation for better UX
        let isValid = true;
        let firstInvalid = null;

        function markInvalid($el, message) {
            isValid = false;
            $el.addClass('is-invalid shake');
            if (!firstInvalid) firstInvalid = $el;
        }

        if (!data.firstName) markInvalid($('#firstName'));
        if (!data.lastName) markInvalid($('#lastName'));
        if (!data.email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(data.email)) markInvalid($('#email'));
        if (!data.phone) markInvalid($('#phone'));
        if (!data.password || data.password.length < 8) {
            isValid = false;
            $('#password').closest('.password-input-group').addClass('is-invalid shake');
            if (!firstInvalid) firstInvalid = $('#password');
        }
        if (data.password !== data.password_confirmation) {
            isValid = false;
            $('#confirmPassword').closest('.password-input-group').addClass('is-invalid shake');
            if (!firstInvalid) firstInvalid = $('#confirmPassword');
        }

        if (!data.terms) {
            isValid = false;
            $('.terms-checkbox').addClass('error-highlight shake');
            $('#termsError').show().removeAttr('style');
            if (!firstInvalid) firstInvalid = $('.terms-checkbox');
        }

        if (!isValid) {
            if (firstInvalid) {
                $('html, body').animate({
                    scrollTop: firstInvalid.offset().top - 100
                }, 500);
            }
            VENYO_UI.showToast('Please correct the highlighted fields.', 'warning');
            return;
        }

        data.name = data.firstName + ' ' + data.lastName;

        VENYO_UI.setLoading(btn, true);
        VENYO_API.post('/customer/register', data)
            .done(function(response) {
                if (response.success) {
                    localStorage.setItem(VENYO_CONFIG.STORAGE_KEYS.CUSTOMER_TOKEN, response.data.token);
                    localStorage.setItem(VENYO_CONFIG.STORAGE_KEYS.CUSTOMER_DATA, JSON.stringify(response.data.user));
                    localStorage.setItem('email_verified', response.data.email_verified ? 'true' : 'false');
                    
                    // Set flag for cross-page messaging
                    sessionStorage.setItem('registration_success', 'true');
                    window.location.href = 'verify-email.html';
                }
            })
            .fail(function(xhr) {
                if (xhr.status === 422) {
                    const error = xhr.responseJSON.message;
                    VENYO_UI.showToast(error, 'danger');
                } else {
                    VENYO_UI.showToast(xhr.responseJSON?.message || 'Registration failed.', 'danger');
                }
            })
            .always(() => VENYO_UI.setLoading(btn, false));
    });

    // === Login ===
    $('.login-container form').on('submit', function(e) {
        e.preventDefault();
        const btn = $(this).find('button[type="submit"]');
        const data = {
            email: $('#email').val(),
            password: $('#password').val()
        };

        VENYO_UI.setLoading(btn, true);
        VENYO_API.post('/customer/login', data)
            .done(function(response) {
                if (response.success) {
                    localStorage.setItem(VENYO_CONFIG.STORAGE_KEYS.CUSTOMER_TOKEN, response.data.token);
                    localStorage.setItem(VENYO_CONFIG.STORAGE_KEYS.CUSTOMER_DATA, JSON.stringify(response.data.user));
                    localStorage.setItem('email_verified', response.data.email_verified ? 'true' : 'false');
                    VENYO_UI.showToast('Login successful!', 'success');
                    
                    // Check for redirect parameter
                    const urlParams = new URLSearchParams(window.location.search);
                    const redirectUrl = urlParams.get('redirect');
                    
                    setTimeout(() => {
                        window.location.href = redirectUrl || 'index.html';
                    }, 1500);
                }
            })
            .fail(function(xhr) {
                if (xhr.status === 401 || xhr.status === 422) {
                    VENYO_UI.showToast(xhr.responseJSON?.message || 'Invalid email or password', 'danger');
                }
            })
            .always(() => VENYO_UI.setLoading(btn, false));
    });

    // === Logout ===
    $(document).on('click', '.logout-btn', function(e) {
        e.preventDefault();
        
        // Immediate local logout for better UX
        const token = localStorage.getItem(VENYO_CONFIG.STORAGE_KEYS.CUSTOMER_TOKEN);
        
        localStorage.removeItem(VENYO_CONFIG.STORAGE_KEYS.CUSTOMER_TOKEN);
        localStorage.removeItem(VENYO_CONFIG.STORAGE_KEYS.CUSTOMER_DATA);
        localStorage.removeItem('email_verified');
        
        // Redirect immediately
        window.location.href = 'index.html';
        
        // Silently notify backend if we had a token
        if (token) {
            $.ajax({
                url: VENYO_CONFIG.API_BASE_URL + '/customer/logout',
                method: 'POST',
                headers: {
                    'Authorization': 'Bearer ' + token,
                    'Accept': 'application/json'
                }
            });
        }
    });

    // === Session Check ===
    VENYO_AUTH.cleanupLegacyKeys();
    VENYO_AUTH.checkGuestAccess();
    VENYO_AUTH.updateNavbar();
});

const VENYO_AUTH = {
    isLoggedIn: function() {
        return !!localStorage.getItem(VENYO_CONFIG.STORAGE_KEYS.CUSTOMER_TOKEN);
    },

    /**
     * Sign the guest in from an "?auth=..." token we put in an email link, so a
     * link like "write your review" opens the page ready to use instead of
     * asking for a password.
     *
     * Resolves either way — a stale token just leaves the page as it was.
     * The token is stripped from the address bar so it is not left in history
     * or leaked through a Referer header.
     */
    signInFromEmailLink: function() {
        const params = new URLSearchParams(window.location.search);
        const token = params.get('auth');

        const cleanUrl = () => {
            params.delete('auth');
            const query = params.toString();
            window.history.replaceState(
                {}, '',
                window.location.pathname + (query ? '?' + query : '') + window.location.hash
            );
        };

        if (!token) {
            return $.Deferred().resolve(false).promise();
        }

        // Already signed in on this device — the link does not need to do anything.
        if (this.isLoggedIn()) {
            cleanUrl();
            return $.Deferred().resolve(false).promise();
        }

        return VENYO_API.post('/customer/auth/email-link', { token: token }, false)
            .then(function (response) {
                if (response && response.success && response.data && response.data.token) {
                    localStorage.setItem(VENYO_CONFIG.STORAGE_KEYS.CUSTOMER_TOKEN, response.data.token);
                    localStorage.setItem(VENYO_CONFIG.STORAGE_KEYS.CUSTOMER_DATA, JSON.stringify(response.data.user));
                    localStorage.setItem('email_verified', response.data.email_verified ? 'true' : 'false');
                    cleanUrl();
                    // The navbar already painted as signed-out; repaint it now.
                    if (VENYO_AUTH.updateNavbar) {
                        VENYO_AUTH.updateNavbar();
                    }
                    return true;
                }
                cleanUrl();
                return false;
            }, function () {
                cleanUrl();
                return $.Deferred().resolve(false).promise();
            });
    },
    
    getUser: function() {
        const data = localStorage.getItem(VENYO_CONFIG.STORAGE_KEYS.CUSTOMER_DATA);
        return data ? JSON.parse(data) : null;
    },

    isEmailVerified: function() {
        return localStorage.getItem('email_verified') === 'true';
    },

    resendVerification: function() {
        return VENYO_API.post('/customer/email/resend-code', {}, true);
    },

    checkGuestAccess: function() {
        if (this.isLoggedIn()) {
            const currentPath = window.location.pathname;
            if (currentPath.includes('log-in.html') || currentPath.includes('sign-up.html')) {
                window.location.href = 'index.html';
            }
        }
    },

    updateNavbar: function() {
        const user = this.getUser();
        const isLoggedIn = this.isLoggedIn();
        const $dropdown = $('#auth-dropdown-menu');
        
        if (isLoggedIn && user) {
            $dropdown.html(`
                <li><a href="my-profile.html"><i class="fa fa-user"></i> Profile</a></li>
                <li role="separator" class="divider"></li>
                <li><a href="#" class="logout-btn"><i class="fa fa-sign-out"></i> Logout</a></li>
            `);
        } else {
            // Extra safety: if we're not logged in, ensure data is cleared
            if (!isLoggedIn) {
                localStorage.removeItem(VENYO_CONFIG.STORAGE_KEYS.CUSTOMER_DATA);
                localStorage.removeItem('email_verified');
            }
            $dropdown.html(`
                <li><a href="log-in.html"><i class="fa fa-sign-in"></i> Login</a></li>
                <li><a href="sign-up.html"><i class="fa fa-user-plus"></i> Register</a></li>
            `);
        }
    },

    cleanupLegacyKeys: function() {
        // Clean up keys that were created due to 'undefined' or 'null' variables
        localStorage.removeItem('undefined');
        localStorage.removeItem('null');
        localStorage.removeItem('venyo_user_data');
        
        // If no token exists, but data does, it's a broken state
        if (!this.isLoggedIn()) {
            localStorage.removeItem(VENYO_CONFIG.STORAGE_KEYS.CUSTOMER_DATA);
            localStorage.removeItem('email_verified');
        }
    }
};
