const VENYO_API = {
    request: function(endpoint, method = 'GET', data = null, needsAuth = false) {
        const url = VENYO_CONFIG.API_BASE_URL + endpoint;
        const headers = {
            'Accept': 'application/json'
        };

        // Don't set Content-Type for GET requests with data as jQuery handles query strings
        if (method !== 'GET') {
            headers['Content-Type'] = 'application/json';
        }

        if (needsAuth) {
            // More robust detection for restaurant context (handles both / and \ slashes, and ignores case)
            const path = window.location.pathname.toLowerCase();
            const isRestaurant = path.includes('/restaurant/') || path.includes('\\restaurant\\') || path.endsWith('restaurant');
            
            const tokenKey = isRestaurant ? 
                VENYO_CONFIG.STORAGE_KEYS.OWNER_TOKEN : 
                VENYO_CONFIG.STORAGE_KEYS.CUSTOMER_TOKEN;
            
            const token = localStorage.getItem(tokenKey);
            if (token) {
                headers['Authorization'] = 'Bearer ' + token;
            }
        }

        const ajaxOptions = {
            url: url,
            method: method,
            headers: headers,
            dataType: 'json'
        };

        if (data) {
            if (method === 'GET') {
                ajaxOptions.data = data; // jQuery will append this as query string
            } else {
                ajaxOptions.data = JSON.stringify(data);
            }
        }

        return $.ajax(ajaxOptions).fail(function(xhr) {
            if (xhr.status === 401) {
                VENYO_API.handleUnauthorized();
            } else if (xhr.status === 422) {
                // Validation errors handled by calling script
            } else if (xhr.status === 404) {
                VENYO_UI.showToast('The requested resource was not found.', 'warning');
            } else if (xhr.status === 405 || xhr.status === 500) {
                VENYO_UI.showToast('Something went wrong on our end. Please try again later.', 'danger');
            } else if (xhr.status === 0) {
                VENYO_UI.showToast('Unable to connect to the server. Please check your internet connection.', 'danger');
            } else {
                VENYO_UI.showToast('Action could not be completed. Please try again later.', 'danger');
            }
        });
    },

    get: function(endpoint, data = null, needsAuth = false) {
        return this.request(endpoint, 'GET', data, needsAuth);
    },

    post: function(endpoint, data, needsAuth = false) {
        return this.request(endpoint, 'POST', data, needsAuth);
    },

    put: function(endpoint, data, needsAuth = false) {
        return this.request(endpoint, 'PUT', data, needsAuth);
    },

    delete: function(endpoint, data = null, needsAuth = false) {
        return this.request(endpoint, 'DELETE', data, needsAuth);
    },

    handleUnauthorized: function() {
        // More robust detection for restaurant context
        const path = window.location.pathname.toLowerCase();
        const isRestaurant = path.includes('/restaurant/') || path.includes('\\restaurant\\') || path.endsWith('restaurant');
        
        const tokenKey = isRestaurant ? 
            VENYO_CONFIG.STORAGE_KEYS.OWNER_TOKEN : 
            VENYO_CONFIG.STORAGE_KEYS.CUSTOMER_TOKEN;
        const dataKey = isRestaurant ? 
            VENYO_CONFIG.STORAGE_KEYS.OWNER_DATA : 
            VENYO_CONFIG.STORAGE_KEYS.CUSTOMER_DATA;
        const loginPage = isRestaurant ? 'login.html' : 'log-in.html';

        localStorage.removeItem(tokenKey);
        localStorage.removeItem(dataKey);
        localStorage.removeItem('email_verified');

        // If we are already on a login page, don't redirect again (prevents loops)
        if (window.location.pathname.includes('login.html') || window.location.pathname.includes('log-in.html')) {
            return;
        }

        const currentUrl = encodeURIComponent(window.location.href);
        window.location.href = `${loginPage}?redirect=${currentUrl}`;
    }
};
