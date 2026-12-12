$(document).ready(function() {
    VENYO_HOME.init();
});

const VENYO_HOME = {
    allAreas: [],
    allCuisines: [],
    allTypes: [],
    filters: {
        type: null,
        area: null,
        subArea: null,
        cuisine: null
    },

    init: function() {
        // Initial data loading with skeletons
        this.renderSkeletons('#featured-restaurants-container', 8);
        this.renderSkeletons('#restaurants-container', 8);

        this.loadBanners();
        this.loadFaqs();
        this.setupAdvancedFilters();
        this.loadLookups();
        this.loadHomeData();

        this.setupFilters();

        this.lastSearchTerm = null;
        this.lastQueryKey = null;

        $('#restaurantSearchBtn').on('click', () => this.submitSearch());
        // Release C2 (B165): the sort choice on the restaurants page.
        $('#sortOrder').on('change', () => this.scheduleLoadRestaurants());
        $('#restaurantSearch').on('keydown', (e) => {
            if (e.which === 13 || e.key === 'Enter') {
                e.preventDefault();
                this.submitSearch();
            }
        });
    },

    /**
     * Search / Enter: only hit the API when the term is non-empty and
     * different from the last executed search (or when clearing a previous search).
     */
    submitSearch: function() {
        const term = String($('#restaurantSearch').val() || '').trim();

        // Empty Enter/Search with nothing previously searched → no request
        if (!term && !this.lastSearchTerm) {
            return;
        }

        // Same non-empty term as last search, filters unchanged → no request
        if (term && term === this.lastSearchTerm) {
            const key = this.buildQueryKey();
            if (key === this.lastQueryKey) {
                return;
            }
        }

        this.loadRestaurants();
    },

    buildQueryKey: function() {
        return JSON.stringify({
            name: String($('#restaurantSearch').val() || '').trim(),
            area: this.filterVal('area') || '',
            subArea: this.filterVal('subArea') || '',
            cuisine: this.filterVal('cuisine') || '',
            type: this.filterVal('type') || '',
            date: $('#filterDate').val() || '',
            order: $('#sortOrder').val() || ''
        });
    },

    /**
     * Debounced filter reload — avoids spamming the API while the user
     * clicks through dropdowns quickly. Search button / Enter still fire immediately.
     */
    scheduleLoadRestaurants: function() {
        clearTimeout(this._filterTimer);
        this._filterTimer = setTimeout(() => this.loadRestaurants(), 350);
    },

    // ---------- Hero Banner Carousel (managed from Admin → Marketing) ----------
    defaultBanner: {
        brand: true,
        tag: 'Premium restaurants',
        title: 'Book the best tables in Cairo',
        subtitle: 'Instant confirmation • No fees',
        button_text: 'Explore Restaurants',
        button_link: 'restaurants.html'
    },

    loadBanners: function() {
        return VENYO_API.get('/customer/banners')
            .done((response) => {
                const banners = (response && response.success && response.data && response.data.length)
                    ? response.data
                    : [this.defaultBanner];
                this.renderBanners(banners);
            })
            .fail(() => {
                // API unreachable — still show a full hero, never an empty page
                this.renderBanners([this.defaultBanner]);
            });
    },

    escapeHtml: function(str) {
        return $('<div>').text(str == null ? '' : str).html();
    },

    // ---------- FAQ (managed from Admin → FAQs) ----------
    loadFaqs: function() {
        return VENYO_API.get('/customer/faqs')
            .done((response) => {
                const faqs = (response && response.success && response.data) ? response.data : [];
                // Only replace the built-in FAQ if the API returned questions;
                // otherwise keep the static markup already on the page as a fallback.
                if (faqs.length) this.renderFaqs(faqs);
            })
            .fail(() => { /* keep static FAQ markup as fallback */ });
    },

    renderFaqs: function(faqs) {
        const $accordion = $('#faqAccordion');
        if (!$accordion.length) return;

        const html = faqs.map((f, i) => {
            const pid = 'faq-' + (f.id != null ? f.id : i);
            const expanded = i === 0;
            return `
                <div class="panel panel-default">
                    <div class="panel-heading" role="tab" id="${pid}-h">
                        <h4 class="panel-title"><a class="${expanded ? '' : 'collapsed'}" data-toggle="collapse"
                            data-parent="#faqAccordion" href="#${pid}" aria-expanded="${expanded}"
                            aria-controls="${pid}">${this.escapeHtml(f.question)}</a></h4>
                    </div>
                    <div id="${pid}" class="panel-collapse collapse${expanded ? ' in' : ''}" role="tabpanel"
                        aria-labelledby="${pid}-h">
                        <div class="panel-body">${this.escapeHtml(f.answer)}</div>
                    </div>
                </div>`;
        }).join('');

        $accordion.html(html);
    },

    renderBanners: function(banners) {
        const $carousel = $('#hero-carousel');
        if (!$carousel.length) return;

        // Tear down any previous slick instance before re-render
        if ($carousel.hasClass('slick-initialized')) {
            $carousel.slick('unslick');
        }
        $carousel.empty();

        banners.forEach((b) => {
            const tag = b.tag ? `<span class="hero-tag">${this.escapeHtml(b.tag)}</span>` : '';
            const subtitle = b.subtitle ? `<p class="hero-subtitle">${this.escapeHtml(b.subtitle)}</p>` : '';
            const btn = (b.button_text)
                ? `<a href="${this.escapeHtml(b.button_link || 'restaurants.html')}" class="hero-btn">
                       ${this.escapeHtml(b.button_text)} <i class="fa fa-arrow-right"></i>
                   </a>`
                : '';

            // Branded default slide (brand-color design, no photo) vs. image slide from admin
            const bg = (b.brand || !b.image_url)
                ? `<span class="hero-brand-bg"></span>`
                : `<img class="hero-bg" src="${b.image_url}" alt="${this.escapeHtml(b.title)}">`;

            $carousel.append(`
                <div class="hero-slide ${(b.brand || !b.image_url) ? 'brand' : ''}">
                    ${bg}
                    <div class="hero-content">
                        ${tag}
                        <h2 class="hero-title">${this.escapeHtml(b.title)}</h2>
                        ${subtitle}
                        ${btn}
                    </div>
                </div>
            `);
        });

        $('#venyo-hero').removeClass('is-loading');

        $carousel.slick({
            dots: banners.length > 1,
            arrows: false,
            infinite: banners.length > 1,
            autoplay: banners.length > 1,
            autoplaySpeed: 5500,
            speed: 700,
            fade: true,
            cssEase: 'ease',
            pauseOnHover: true
        });
    },

    setupAdvancedFilters: function() {
        if (typeof AdvancedSelect === 'undefined') {
            console.error('AdvancedSelect is required for home filters');
            return;
        }

        this.filters.type = AdvancedSelect.create({
            mount: '#filterType',
            placeholder: 'Type',
            clearLabel: 'All Types',
            searchable: true,
            onChange: () => {
                this.handleTypeChange();
                this.scheduleLoadRestaurants();
            }
        });

        this.filters.area = AdvancedSelect.create({
            mount: '#filterArea',
            placeholder: 'City',
            clearLabel: 'All Cities',
            searchable: true,
            onChange: () => {
                this.updateSubAreas();
                this.scheduleLoadRestaurants();
            }
        });

        this.filters.subArea = AdvancedSelect.create({
            mount: '#filterSubArea',
            placeholder: 'Area',
            clearLabel: 'All Areas',
            searchable: true,
            onChange: () => this.scheduleLoadRestaurants()
        });

        this.filters.cuisine = AdvancedSelect.create({
            mount: '#filterCuisine',
            placeholder: 'Cuisine',
            clearLabel: 'All Cuisines',
            searchable: true,
            onChange: () => this.scheduleLoadRestaurants()
        });
    },

    filterVal: function(key) {
        const f = this.filters[key];
        return f ? f.getValue() : '';
    },

    handleTypeChange: function() {
        const selected = this.filters.type ? this.filters.type.getSelectedOption() : null;
        const label = (selected && selected.label ? selected.label : '').toLowerCase();
        const cuisine = this.filters.cuisine;
        if (!cuisine) return;

        // If type is Cafe, disable cuisine
        if (label.includes('cafe')) {
            cuisine.setValue('', false);
            cuisine.setDisabled(true);
        } else {
            cuisine.setDisabled(false);
        }
    },

    setupFilters: function() {
        const dateInput = $('#filterDate');
        if (!dateInput.length) return;

        // 1. Disable past dates using local time
        const now = new Date();
        const year = now.getFullYear();
        const month = String(now.getMonth() + 1).padStart(2, '0');
        const day = String(now.getDate()).padStart(2, '0');
        const todayStr = `${year}-${month}-${day}`;
        dateInput.attr('min', todayStr);
    },

    loadLookups: function() {
        const areas = VENYO_API.get('/customer/areas');
        const cuisines = VENYO_API.get('/customer/cuisines');
        const types = VENYO_API.get('/customer/types');

        return $.when(areas, cuisines, types).done((a, c, t) => {
            if (a[0].success) this.allAreas = a[0].data;
            if (c[0].success) this.allCuisines = c[0].data;
            if (t[0].success) this.allTypes = t[0].data;
            
            this.populateAll();
        });
    },

    populateAll: function() {
        this.populateAreas();
        this.populateCuisines();
        this.populateTypes();
        this.updateSubAreas();
    },

    loadHomeData: function() {
        const needsAuth = VENYO_AUTH.isLoggedIn();
        return VENYO_API.get('/customer/restaurants/home', null, needsAuth).done((response) => {
            if (response.success) {
                // Hero Section (Top)
                this.renderRestaurants(response.data.hero, '#restaurants-container');
                // Latest Section (Bottom)
                this.renderRestaurants(response.data.latest, '#featured-restaurants-container');
            }
        });
    },

    populateAreas: function() {
        if (!this.filters.area) return;
        const options = this.allAreas.map(area => ({
            value: String(area.id),
            label: `${area.name_en} (${area.restaurants_count || 0})`
        }));
        this.filters.area.setOptions(options);
    },

    populateCuisines: function() {
        if (!this.filters.cuisine) return;
        const options = this.allCuisines.map(cuisine => ({
            value: String(cuisine.id),
            label: `${cuisine.name_en} (${cuisine.restaurants_count || 0})`
        }));
        this.filters.cuisine.setOptions(options);
    },

    populateTypes: function() {
        if (!this.filters.type) return;
        const options = this.allTypes.map(type => ({
            value: String(type.id),
            label: `${type.name_en} (${type.restaurants_count || 0})`
        }));
        this.filters.type.setOptions(options);
    },

    updateSubAreas: function() {
        if (!this.filters.subArea) return;
        const areaId = this.filterVal('area');
        let options = [];

        if (areaId) {
            const selectedArea = this.allAreas.find(a => String(a.id) === String(areaId));
            if (selectedArea && selectedArea.sub_areas) {
                options = selectedArea.sub_areas.map(sub => ({
                    value: String(sub.id),
                    label: `${sub.name_en} (${sub.restaurants_count || 0})`
                }));
            }
        }

        this.filters.subArea.setOptions(options);
        this.filters.subArea.setValue('', false);
    },

    loadRestaurants: function() {
        const query = {
            'filter[name]': String($('#restaurantSearch').val() || '').trim(),
            'filter[area_id]': this.filterVal('area'),
            'filter[sub_area_id]': this.filterVal('subArea'),
            'filter[cuisine_type_id]': this.filterVal('cuisine'),
            'filter[restaurant_type_id]': this.filterVal('type'),
            'date': $('#filterDate').val(),
            // Release C2 (B165): Relevance by default; the diner can pick Most booked, Top rated or Newest.
            'order': $('#sortOrder').val(),
            'limit': 15
        };

        // Clean empty filters
        Object.keys(query).forEach(key => !query[key] && delete query[key]);

        const queryKey = this.buildQueryKey();
        if (queryKey === this.lastQueryKey) {
            return $.Deferred().resolve().promise();
        }

        const btn = $('#restaurantSearchBtn');
        this.renderSkeletons('#restaurants-container', 8);
        
        VENYO_UI.setLoading(btn, true);
        const needsAuth = VENYO_AUTH.isLoggedIn();

        return VENYO_API.get('/customer/restaurants', query, needsAuth)
            .done((response) => {
                if (response.success) {
                    this.lastQueryKey = queryKey;
                    this.lastSearchTerm = String($('#restaurantSearch').val() || '').trim();
                    this.renderRestaurants(response.data.data || response.data, '#restaurants-container');
                    // Hide featured section when searching to focus on results
                    if (query['filter[name]'] || query['filter[area_id]'] || query['filter[cuisine_type_id]']) {
                        $('#featured-section').fadeOut();
                    } else {
                        $('#featured-section').fadeIn();
                    }
                }
            })
            .always(() => {
                VENYO_UI.setLoading(btn, false);
            });
    },

    renderSkeletons: function(containerId, count) {
        const container = $(containerId);
        container.empty();
        
        const skeletonHtml = `
            <div class="col-md-3 col-sm-6 col-xs-12 mb-4">
                <div class="skeleton-card">
                    <div class="skeleton-img"><div class="shimmer"></div></div>
                    <div class="skeleton-body">
                        <div class="skeleton-title skeleton-item"></div>
                        <div class="skeleton-text skeleton-item"></div>
                        <div class="skeleton-badges">
                            <div class="skeleton-badge skeleton-item"></div>
                            <div class="skeleton-badge skeleton-item"></div>
                        </div>
                        <div class="skeleton-footer">
                            <div class="skeleton-btn skeleton-item"></div>
                            <div class="skeleton-btn skeleton-item"></div>
                        </div>
                    </div>
                </div>
            </div>
        `;
        
        for (let i = 0; i < count; i++) {
            container.append(skeletonHtml);
        }
    },


    renderRestaurants: function(restaurants, targetContainer = '#restaurants-container') {
        const container = $(targetContainer);
        container.empty();

        if (restaurants.length === 0) {
            container.append(`
                <div class="col-xs-12 text-center" style="padding: 100px;">
                    <div style="background: #f8f9fa; padding: 40px; border-radius: 20px; border: 2px dashed #dee2e6;">
                        <i class="fas fa-utensils fa-3x mb-3" style="color: #dee2e6;"></i>
                        <h4 style="color: #6c757d; font-weight: 600;">No restaurants found</h4>
                        <p style="color: #adb5bd;">Try adjusting your filters or search terms.</p>
                    </div>
                </div>
            `);
            return;
        }

        restaurants.forEach(res => {
            const isPromoted = res.is_promoted;
            
            let badgeHtml = '';
            let highlightClass = '';
            
            // Release C2 (B174): each paid level shows its own mark (Premier, Promoted, Featured).
            if (res.boost_level) {
                badgeHtml = `<div class="promoted-badge boost-${res.boost_level}"><i class="fas fa-crown"></i> ${res.boost_mark}</div>`;
                highlightClass = 'promoted boost-' + res.boost_level;
            } else if (isPromoted) {
                badgeHtml = '<div class="promoted-badge boost-featured"><i class="fas fa-crown"></i> Featured</div>';
                highlightClass = 'promoted boost-featured';
            }

            const cardHtml = `
                <div class="col-md-3 col-sm-6 col-xs-12 mb-4">
                    <div class="card-modern ${highlightClass}" data-id="${res.id}">
                        <div class="card-image-wrap">
                            ${badgeHtml}
                            <img src="${res.cover_photo_url || '../assets/images/background/bg1.jpg'}" alt="${res.name_en}">
                            <div class="card-rating">
                                <i class="fa fa-star"></i>
                                <span>${(res.rating && res.rating > 0) ? res.rating : 'New'}</span>
                            </div>
                            <button class="card-fav ${res.is_favorite ? 'active' : ''}" onclick="VENYO_HOME.toggleFavorite('${res.id}', this)">
                                <i class="fa ${res.is_favorite ? 'fa-heart' : 'fa-heart-o'}"></i>
                            </button>
                        </div>
                        <div class="card-body">
                            <a href="restaurant-details.html?slug=${res.slug}" class="card-title">${res.name_en}</a>
                            ${res.badge_friendly ? '<div style="margin:2px 0 4px;"><span title="Venyo badge holders get a welcome here on their first visit" style="display:inline-block;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:700;background:#F6EFFB;color:#5f2265;border:1px solid #E3D2F0;"><i class="fas fa-medal"></i> Badge-friendly</span></div>' : ''}
                            <div class="card-location">
                                <i class="fa fa-map-marker"></i>
                                <span>${res.area?.name_en || 'Cairo'}${(res.sub_area?.name_en) ? ', ' + res.sub_area.name_en : ''}</span>
                            </div>
                            <div class="card-badges">
                                <span class="tag-badge type">${res.type?.name_en || 'Casual'}</span>
                                ${(res.cuisines && res.cuisines.length > 0) 
                                    ? res.cuisines.map(c => `<span class="tag-badge cuisine">${c.name_en}</span>`).join('') 
                                    : `<span class="tag-badge cuisine">${res.cuisine?.name_en || 'International'}</span>`}
                            </div>
                            <div class="card-footer">
                                <a href="restaurant-details.html?slug=${res.slug}" class="btn-modern outline">View Restaurant</a>
                                <a href="restaurant-details.html?slug=${res.slug}#book" class="btn-modern primary">Book Now</a>
                            </div>
                        </div>
                    </div>
                </div>
            `;
            container.append(cardHtml);
        });
    },

    toggleFavorite: function(restaurantId, btn) {
        if (!VENYO_AUTH.isLoggedIn()) {
            VENYO_UI.showToast('Please login to save favorites', 'info');
            return;
        }

        const $btn = $(btn);
        const icon = $btn.find('i');
        const cardModern = $btn.closest('.card-modern');
        const restaurantName = cardModern.find('.card-title').text();
        const isActive = $btn.hasClass('active');

        // Optimistic UI update
        $btn.toggleClass('active');
        icon.toggleClass('fa-heart fa-heart-o');

        VENYO_API.post('/customer/favorites/toggle', { restaurant_id: restaurantId }, true)
            .done((response) => {
                // Success - kept silent as requested
            })
            .fail(() => {
                // Revert on fail
                $btn.toggleClass('active');
                icon.toggleClass('fa-heart fa-heart-o');
            });
    }
};
