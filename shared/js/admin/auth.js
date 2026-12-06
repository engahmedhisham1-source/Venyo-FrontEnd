/**
 * Venyo Admin Authentication
 */
const ADMIN_AUTH = {
    /**
     * Check if user is authenticated
     */
    isAuthenticated: function() {
        return !!localStorage.getItem(ADMIN_CONFIG.STORAGE_KEYS.TOKEN);
    },

    /**
     * Get current user
     */
    getUser: function() {
        const user = localStorage.getItem(ADMIN_CONFIG.STORAGE_KEYS.USER);
        return user ? JSON.parse(user) : null;
    },

    /**
     * Save session after login
     */
    saveSession: function(token, user) {
        localStorage.setItem(ADMIN_CONFIG.STORAGE_KEYS.TOKEN, token);
        localStorage.setItem(ADMIN_CONFIG.STORAGE_KEYS.USER, JSON.stringify(user));
    },

    /**
     * Clear session on logout
     */
    clearSession: function() {
        localStorage.removeItem(ADMIN_CONFIG.STORAGE_KEYS.TOKEN);
        localStorage.removeItem(ADMIN_CONFIG.STORAGE_KEYS.USER);
    },

    /**
     * Login
     */
    login: function(email, password) {
        return ADMIN_API.post('/login', { email, password });
    },

    /**
     * Logout
     */
    logout: function() {
        return ADMIN_API.post('/logout', {})
            .always(() => {
                this.clearSession();
                window.location.href = ADMIN_CONFIG.PAGES.LOGIN;
            });
    },

    /**
     * Require authentication - redirect to login if not authenticated
     */
    requireAuth: function() {
        if (!this.isAuthenticated()) {
            window.location.href = ADMIN_CONFIG.PAGES.LOGIN;
            return false;
        }
        return true;
    },

    /**
     * Redirect if already authenticated (for login page)
     */
    redirectIfAuthenticated: function() {
        if (this.isAuthenticated()) {
            window.location.href = ADMIN_CONFIG.PAGES.DASHBOARD;
            return true;
        }
        return false;
    }
};
