/**
 * "Sign in with Google" for customers (Google Identity Services).
 *
 * Renders a Google button into any element with id="google-signin-btn" and,
 * on success, posts the returned credential (ID token) to the API. The backend
 * verifies it, creates/links the account and returns a customer session.
 *
 * The button only appears when VENYO_CONFIG.GOOGLE_CLIENT_ID is set, so nothing
 * breaks before the client id is configured.
 */
const VENYO_GOOGLE = {
    init: function () {
        const clientId = (typeof VENYO_CONFIG !== 'undefined') ? VENYO_CONFIG.GOOGLE_CLIENT_ID : '';
        const container = document.getElementById('google-signin-btn');
        const wrapper = document.getElementById('google-signin-wrapper');

        // No client id configured yet → keep the whole block hidden.
        if (!clientId || !container) {
            if (wrapper) wrapper.style.display = 'none';
            return;
        }

        const start = () => {
            if (!window.google || !google.accounts || !google.accounts.id) {
                // GIS script not ready yet — retry shortly.
                return setTimeout(start, 300);
            }
            google.accounts.id.initialize({
                client_id: clientId,
                callback: (resp) => VENYO_GOOGLE.handleCredential(resp),
                ux_mode: 'popup'
            });
            google.accounts.id.renderButton(container, {
                theme: 'outline',
                size: 'large',
                width: container.offsetWidth || 320,
                text: 'continue_with',
                shape: 'pill',
                logo_alignment: 'center'
            });
            if (wrapper) wrapper.style.display = '';
        };
        start();
    },

    handleCredential: function (response) {
        if (!response || !response.credential) {
            VENYO_UI.showToast('Google sign-in was cancelled.', 'warning');
            return;
        }

        VENYO_API.post('/customer/auth/google', { credential: response.credential })
            .done(function (res) {
                if (res.success && res.data && res.data.token) {
                    localStorage.setItem(VENYO_CONFIG.STORAGE_KEYS.CUSTOMER_TOKEN, res.data.token);
                    localStorage.setItem(VENYO_CONFIG.STORAGE_KEYS.CUSTOMER_DATA, JSON.stringify(res.data.user));
                    localStorage.setItem('email_verified', res.data.email_verified ? 'true' : 'false');
                    VENYO_UI.showToast(res.message || 'Signed in with Google!', 'success');
                    // Same destination as the normal email login (auth.js): the page the guest came
                    // from (?redirect=...), otherwise the home page. Only relative addresses are accepted.
                    const redirectUrl = new URLSearchParams(window.location.search).get('redirect');
                    const safeRedirect = (redirectUrl && /^[\w\-./?=&%#]+$/.test(redirectUrl) && !redirectUrl.startsWith('//')) ? redirectUrl : null;
                    setTimeout(function () { window.location.href = safeRedirect || 'index.html'; }, 900);
                } else {
                    VENYO_UI.showToast(res.message || 'Google sign-in failed.', 'danger');
                }
            })
            .fail(function (xhr) {
                const msg = (xhr.responseJSON && xhr.responseJSON.message) ? xhr.responseJSON.message : 'Google sign-in failed. Please try again.';
                VENYO_UI.showToast(msg, 'danger');
            });
    }
};

$(document).ready(function () {
    VENYO_GOOGLE.init();
});
