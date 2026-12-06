/**
 * Venyo Admin Dashboard Configuration
 */
const ADMIN_IS_LOCAL = ['localhost', '127.0.0.1'].includes(window.location.hostname);

const ADMIN_CONFIG = {
    API_BASE_URL: ADMIN_IS_LOCAL ? 'http://localhost:8000/api/v1/admin' : 'https://venyo.site/api/v1/admin',
    
    STORAGE_KEYS: {
        TOKEN: 'venyo_admin_token',
        USER: 'venyo_admin_user'
    },
    
    PAGES: {
        LOGIN: 'login.html',
        DASHBOARD: 'index.html',
        USERS: 'users.html',
        RESTAURANTS: 'restaurant-management.html',
        RESTAURANT_DETAILS: 'restaurant-details.html',
        RESERVATIONS: 'reservations.html',
        BILLING: 'billing.html',
        ANALYTICS: 'analytics.html',
        CONTACT_MESSAGES: 'contact-messages.html',
        ACTIVITY_LOG: 'activity-log.html',
        REVIEWS: 'reviews.html',
        PLANS: 'plans.html'
    },
    
    LOOKUPS: {
        AREAS: 'lookups/areas.html',
        CUISINES: 'lookups/cuisines.html',
        TYPES: 'lookups/restaurant-types.html',
        FACILITIES: 'lookups/facilities.html'
    }
};

// Freeze to prevent modifications
Object.freeze(ADMIN_CONFIG);
Object.freeze(ADMIN_CONFIG.STORAGE_KEYS);
Object.freeze(ADMIN_CONFIG.PAGES);
Object.freeze(ADMIN_CONFIG.LOOKUPS);
