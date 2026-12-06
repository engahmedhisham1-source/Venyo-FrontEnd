const VENYO_IS_LOCAL = ['localhost', '127.0.0.1'].includes(window.location.hostname);

const VENYO_CONFIG = {
    API_BASE_URL: VENYO_IS_LOCAL ? 'http://localhost:8000/api/v1' : 'https://venyo.site/api/v1',
    STORAGE_KEYS: {
        CUSTOMER_TOKEN: 'venyo_customer_token',
        OWNER_TOKEN: 'venyo_owner_token',
        ADMIN_TOKEN: 'venyo_admin_token',
        CUSTOMER_DATA: 'venyo_customer_data',
        OWNER_DATA: 'venyo_owner_data'
    },
    PUSHER_KEY: 'ffaa5db2a9cc841efcce',
    PUSHER_CLUSTER: 'mt1',
    // "Sign in with Google" OAuth client id (Google Cloud Console → Credentials →
    // Web application, with https://venyo.site as an authorized JavaScript origin).
    // Leave empty to hide the Google button until it is configured.
    GOOGLE_CLIENT_ID: '530924378698-01fskkkg20mn4cqg8ccnud9qlk46o7c8.apps.googleusercontent.com'
};

// Export for use in other scripts
if (typeof module !== 'undefined' && module.exports) {
    module.exports = VENYO_CONFIG;
}
