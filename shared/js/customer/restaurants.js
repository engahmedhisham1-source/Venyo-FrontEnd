$(document).ready(function() {
    VENYO_RESTAURANTS.init();
});

const VENYO_RESTAURANTS = {
    allAreas: [],
    allCuisines: [],
    allTypes: [],
    currentPage: 1,
    totalPages: 1,
    limit: 8,

    init: function() {
        this.renderSkeletons(8);
        this.loadLookups();
        this.loadRestaurants(1);

        $('#restaurantSearchBtn').on('click', () => this.loadRestaurants(1));
        $('#restaurantSearch').on('keypress', (e) => {
            if (e.which == 13) this.loadRestaurants(1);
        });
        
        $('#filterArea').on('change', () => {
            this.updateSubAreas();
            this.scheduleLoadRestaurants();
        });
        
        $('#filterType').on('change', () => {
            this.handleTypeChange();
            this.scheduleLoadRestaurants();
        });
        
        $('#filterSubArea, #filterCuisine').on('change', () => this.scheduleLoadRestaurants());
    },

    scheduleLoadRestaurants: function() {
        clearTimeout(this._filterTimer);
        this._filterTimer = setTimeout(() => this.loadRestaurants(1), 350);
    },

    handleTypeChange: function() {
        const selectedType = $('#filterType option:selected').text().toLowerCase();
        const cuisineSelect = $('#filterCuisine');
        if (selectedType.includes('cafe')) {
            cuisineSelect.val('').prop('disabled', true).addClass('disabled-field-fade');
        } else {
            cuisineSelect.prop('disabled', false).removeClass('disabled-field-fade');
        }
    },

    loadLookups: function() {
        const areas = VENYO_API.get('/customer/areas');
        const cuisines = VENYO_API.get('/customer/cuisines');
        const types = VENYO_API.get('/customer/types');

        $.when(areas, cuisines, types).done((a, c, t) => {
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
    },

    populateAreas: function() {
        const areaSelect = $('#filterArea');
        areaSelect.empty().append('<option value="">All Cities</option>');
        this.allAreas.forEach(area => {
            areaSelect.append(`<option value="${area.id}">${area.name_en} (${area.restaurants_count || 0})</option>`);
        });
    },

    populateCuisines: function() {
        const cuisineSelect = $('#filterCuisine');
        cuisineSelect.empty().append('<option value="">All Cuisines</option>');
        this.allCuisines.forEach(cuisine => {
            cuisineSelect.append(`<option value="${cuisine.id}">${cuisine.name_en} (${cuisine.restaurants_count || 0})</option>`);
        });
    },

    populateTypes: function() {
        const typeSelect = $('#filterType');
        typeSelect.empty().append('<option value="">All Types</option>');
        this.allTypes.forEach(type => {
            typeSelect.append(`<option value="${type.id}">${type.name_en} (${type.restaurants_count || 0})</option>`);
        });
    },

    updateSubAreas: function() {
        const areaId = $('#filterArea').val();
        const subAreaSelect = $('#filterSubArea');
        subAreaSelect.empty().append('<option value="">All Areas</option>');
        if (!areaId) return;
        const selectedArea = this.allAreas.find(a => a.id == areaId);
        if (selectedArea && selectedArea.sub_areas) {
            selectedArea.sub_areas.forEach(sub => {
                subAreaSelect.append(`<option value="${sub.id}">${sub.name_en} (${sub.restaurants_count || 0})</option>`);
            });
        }
    },

    loadRestaurants: function(page = 1) {
        this.currentPage = page;
        const query = {
            'filter[name]': $('#restaurantSearch').val(),
            'filter[area_id]': $('#filterArea').val(),
            'filter[sub_area_id]': $('#filterSubArea').val(),
            'filter[cuisine_type_id]': $('#filterCuisine').val(),
            'filter[restaurant_type_id]': $('#filterType').val(),
            'order': $('#sortOrder').val(),
            'page': page,
            'limit': this.limit
        };

        Object.keys(query).forEach(key => !query[key] && delete query[key]);

        const btn = $('#restaurantSearchBtn');
        this.renderSkeletons(8);
        VENYO_UI.setLoading(btn, true);

        return VENYO_API.get('/customer/restaurants', query, VENYO_AUTH.isLoggedIn())
            .done((response) => {
                if (response.success) {
                    this.renderRestaurants(response.data);
                    this.updatePagination(response.meta || response.data);
                }
            })
            .always(() => VENYO_UI.setLoading(btn, false));
    },

    renderSkeletons: function(count) {
        const container = $('#restaurants-container');
        container.empty();
        const skeletonHtml = `
            <div class="col-md-4 col-sm-6 col-xs-12 mb-4">
                <div class="skeleton-card">
                    <div class="skeleton-img"><div class="shimmer"></div></div>
                    <div class="skeleton-body">
                        <div class="skeleton-title skeleton-item"></div>
                        <div class="skeleton-text skeleton-item"></div>
                        <div class="skeleton-badges"><div class="skeleton-badge skeleton-item"></div><div class="skeleton-badge skeleton-item"></div></div>
                        <div class="skeleton-footer"><div class="skeleton-btn skeleton-item"></div><div class="skeleton-btn skeleton-item"></div></div>
                    </div>
                </div>
            </div>`;
        for (let i = 0; i < count; i++) container.append(skeletonHtml);
    },

    renderRestaurants: function(restaurants) {
        const container = $('#restaurants-container');
        container.empty();

        if (!restaurants || restaurants.length === 0) {
            container.append(`<div class="col-xs-12 text-center" style="padding: 100px;"><div style="background: #f8f9fa; padding: 40px; border-radius: 20px; border: 2px dashed #dee2e6;"><i class="fas fa-utensils fa-3x mb-3" style="color: #dee2e6;"></i><h4 style="color: #6c757d; font-weight: 600;">No restaurants found</h4></div></div>`);
            $('#pagination-container').hide();
            return;
        }

        restaurants.forEach(res => {
            let badgeHtml = '';
            let highlightClass = '';
            // Release C2 (B174): each paid level shows its own mark (Premier, Promoted, Featured).
            if (res.boost_level) {
                badgeHtml = `<div class="promoted-badge boost-${res.boost_level}"><i class="fas fa-crown"></i> ${res.boost_mark}</div>`;
                highlightClass = 'promoted boost-' + res.boost_level;
            } else if (res.is_promoted) {
                badgeHtml = '<div class="promoted-badge boost-featured"><i class="fas fa-crown"></i> Featured</div>';
                highlightClass = 'promoted boost-featured';
            }

            container.append(`
                <div class="col-md-4 col-sm-6 col-xs-12 mb-4">
                    <div class="card-modern ${highlightClass}">
                        <div class="card-image-wrap">
                            ${badgeHtml}
                            <img src="${res.cover_photo_url || '../assets/images/background/bg1.jpg'}" alt="${res.name_en}">
                            <div class="card-rating"><i class="fa fa-star"></i><span>${res.rating || 'New'}</span></div>
                            <button class="card-fav ${res.is_favorite ? 'active' : ''}" onclick="VENYO_RESTAURANTS.toggleFavorite('${res.id}', this)"><i class="fa ${res.is_favorite ? 'fa-heart' : 'fa-heart-o'}"></i></button>
                        </div>
                        <div class="card-body">
                            <a href="restaurant-details.html?slug=${res.slug}" class="card-title">${res.name_en}</a>
                            ${res.badge_friendly ? '<div style="margin:2px 0 4px;"><span title="Venyo badge holders get a welcome here on their first visit" style="display:inline-block;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:700;background:#F6EFFB;color:#5f2265;border:1px solid #E3D2F0;"><i class="fas fa-medal"></i> Badge-friendly</span></div>' : ''}
                            <div class="card-location"><i class="fa fa-map-marker"></i><span>${res.area?.name_en || 'All Cities'} - ${res.sub_area?.name_en || 'All Areas'}</span></div>
                            <div class="card-badges"><span class="tag-badge type">${res.type?.name_en || 'Casual'}</span>${(res.cuisines && res.cuisines.length > 0) ? res.cuisines.map(c => `<span class="tag-badge cuisine">${c.name_en}</span>`).join('') : `<span class="tag-badge cuisine">${res.cuisine?.name_en || 'International'}</span>`}</div>
                            <div class="card-footer">
                                <a href="restaurant-details.html?slug=${res.slug}" class="btn-modern outline">View</a>
                                <a href="restaurant-details.html?slug=${res.slug}#book" class="btn-modern primary">Book</a>
                            </div>
                        </div>
                    </div>
                </div>`);
        });
        $('#pagination-container').show();
    },

    updatePagination: function(meta) {
        if (!meta) { $('#pagination-container').hide(); return; }
        this.totalPages = meta.last_page || 1;
        this.currentPage = meta.current_page || 1;
        
        $('#currentPage').text(`Page ${this.currentPage} of ${this.totalPages}`);
        
        if (this.currentPage <= 1) $('#prevPage').addClass('disabled').find('button').prop('disabled', true).css('opacity', 0.5);
        else $('#prevPage').removeClass('disabled').find('button').prop('disabled', false).css('opacity', 1);
        
        if (this.currentPage >= this.totalPages) $('#nextPage').addClass('disabled').find('button').prop('disabled', true).css('opacity', 0.5);
        else $('#nextPage').removeClass('disabled').find('button').prop('disabled', false).css('opacity', 1);

        if (this.totalPages <= 1) $('#pagination-container').hide();
        else $('#pagination-container').show();
    },

    changePage: function(delta) {
        const newPage = this.currentPage + delta;
        if (newPage >= 1 && newPage <= this.totalPages) {
            this.loadRestaurants(newPage);
            $('html, body').animate({ scrollTop: $(".product-sesction-02").offset().top - 100 }, 500);
        }
    },

    toggleFavorite: function(restaurantId, btn) {
        if (!VENYO_AUTH.isLoggedIn()) { VENYO_UI.showToast('Please login to save favorites', 'info'); return; }
        const $btn = $(btn);
        $btn.toggleClass('active').find('i').toggleClass('fa-heart fa-heart-o');
        VENYO_API.post('/customer/favorites/toggle', { restaurant_id: restaurantId }, true).fail(() => {
            $btn.toggleClass('active').find('i').toggleClass('fa-heart fa-heart-o');
        });
    }
};
