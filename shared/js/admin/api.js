/**
 * Venyo Admin API Utility
 * Centralized API calls for admin dashboard
 */
const ADMIN_API = {
    /**
     * Get auth headers
     */
    getHeaders: function() {
        const token = localStorage.getItem(ADMIN_CONFIG.STORAGE_KEYS.TOKEN);
        return {
            'Authorization': token ? `Bearer ${token}` : '',
            'Content-Type': 'application/json',
            'Accept': 'application/json'
        };
    },

    /**
     * Generic request handler
     */
    request: function(method, endpoint, data = null) {
        const options = {
            url: ADMIN_CONFIG.API_BASE_URL + endpoint,
            method: method,
            headers: this.getHeaders(),
            dataType: 'json'
        };

        if (data && (method === 'POST' || method === 'PUT' || method === 'PATCH')) {
            options.data = JSON.stringify(data);
        }

        return $.ajax(options).fail(function(xhr) {
            if (xhr.status === 401) {
                // Unauthorized - clear session and redirect to login
                localStorage.removeItem(ADMIN_CONFIG.STORAGE_KEYS.TOKEN);
                localStorage.removeItem(ADMIN_CONFIG.STORAGE_KEYS.USER);
                // Don't redirect if already on login page
                if (!window.location.pathname.includes('login.html')) {
                    window.location.href = ADMIN_CONFIG.PAGES.LOGIN;
                }
            }
        });
    },

    /**
     * GET request
     */
    get: function(endpoint, params = {}) {
        let url = endpoint;
        if (Object.keys(params).length > 0) {
            url += '?' + $.param(params);
        }
        return this.request('GET', url);
    },

    /**
     * POST request
     */
    post: function(endpoint, data) {
        return this.request('POST', endpoint, data);
    },

    /**
     * PUT request
     */
    put: function(endpoint, data) {
        return this.request('PUT', endpoint, data);
    },

    /**
     * PATCH request
     */
    patch: function(endpoint, data) {
        return this.request('PATCH', endpoint, data);
    },

    /**
     * DELETE request
     */
    delete: function(endpoint) {
        return this.request('DELETE', endpoint);
    }
};
