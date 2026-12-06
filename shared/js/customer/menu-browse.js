/* =============================================================
   Browse-only menu (customer/menu.html)

   Renders the same menu content as the pre-order page, but read
   only: no cart, no quantity steppers, no submit. Public — a guest
   can browse before booking. Ordering still happens exclusively on
   customer/pre-order.html after a reservation is confirmed.
   ============================================================= */

const VENYO_MENU_BROWSE = {
    slug: null,
    restaurant: null,
    menu: [],
    activeCategoryId: null,
    fallbackImage: '../assets/images/background/bg1.jpg',

    init: function () {
        const params = new URLSearchParams(window.location.search);
        this.slug = params.get('slug') || params.get('restaurant');

        if (!this.slug) {
            window.location.href = 'restaurants.html';
            return;
        }

        const reservationUrl = 'restaurant-details.html?slug=' + encodeURIComponent(this.slug);
        $('#bottomReservationBtn, #headerReservationBtn, #headerBackBtn').attr('href', reservationUrl);

        this.loadMenu();
    },

    loadMenu: function () {
        this.showSkeletons();

        VENYO_API.get('/customer/restaurants/' + encodeURIComponent(this.slug) + '/menu')
            .done((response) => {
                if (!response || !response.success) {
                    this.showEmpty('Menu Unavailable', 'We could not load this menu right now.');
                    return;
                }

                const payload = response.data || {};
                this.restaurant = payload.restaurant || null;
                this.menu = this.extractCategories(payload);

                this.renderHeader();

                if (this.menu.length === 0) {
                    $('#floatingCategoryNav').hide();
                    this.showEmpty('Menu Coming Soon', 'This restaurant is still preparing their menu.');
                    return;
                }

                this.activeCategoryId = this.menu[0].id;
                this.renderCategoryNav();
                this.renderActiveCategory();
            })
            .fail((xhr) => {
                const msg = (xhr.responseJSON && xhr.responseJSON.message) || 'Unable to load menu.';
                this.showEmpty('Menu Unavailable', msg);
            });
    },

    /* The API nests a resource collection, which Laravel may or may not
       wrap in its own `data` key — accept both shapes. */
    extractCategories: function (payload) {
        let cats = payload.categories || payload.data || payload;
        if (cats && !Array.isArray(cats) && cats.data) cats = cats.data;
        if (!Array.isArray(cats)) return [];

        return cats.map((cat) => {
            const items = cat.items || cat.menu_items || [];
            return Object.assign({}, cat, { items: Array.isArray(items) ? items : [] });
        });
    },

    renderHeader: function () {
        if (!this.restaurant) return;

        const name = this.restaurant.name_en || this.restaurant.name_ar || 'Menu';
        $('#resName').text(name);
        document.title = name + ' - Menu | Venyo';

        if (this.restaurant.logo_url) {
            $('#resImage').attr('src', this.restaurant.logo_url);
        }
    },

    renderCategoryNav: function () {
        const nav = $('#categoryNav');
        nav.empty();

        this.menu.forEach((cat) => {
            const active = cat.id === this.activeCategoryId ? 'active' : '';
            const $link = $('<a href="javascript:void(0)" class="nav-item-advanced ' + active + '"></a>')
                .attr('data-cat-id', cat.id)
                .append('<i class="fas fa-utensils"></i>')
                .append(document.createTextNode(' ' + (cat.name_en || cat.name_ar || 'Category')));

            $link.on('click', () => this.switchCategory(cat.id));
            nav.append($link);
        });
    },

    switchCategory: function (catId) {
        if (this.activeCategoryId == catId) return;

        this.activeCategoryId = catId;
        $('.nav-item-advanced').removeClass('active');
        $('.nav-item-advanced[data-cat-id="' + catId + '"]').addClass('active');

        this.renderActiveCategory();

        $('html, body').animate({
            scrollTop: $('#menuCategoriesContainer').offset().top - 120
        }, 300);
    },

    renderActiveCategory: function () {
        const cat = this.menu.find((c) => c.id == this.activeCategoryId);
        if (!cat) return;

        const container = $('#menuCategoriesContainer');
        let itemsHtml = '';

        cat.items.forEach((item, index) => {
            const name = this.escape(item.name_en || item.name_ar || 'Item');
            const desc = this.escape(item.description_en || item.description_ar || 'Delicious item prepared with care');
            const image = item.image_url || this.fallbackImage;
            const price = parseFloat(item.price || 0).toFixed(2);

            itemsHtml += `
                <div class="menu-item-advanced" style="animation-delay: ${index * 0.05}s">
                    <div class="item-image-container">
                        <img src="${this.escape(image)}" alt="${name}" onerror="this.src='${this.fallbackImage}'">
                    </div>
                    <div class="item-content">
                        <h4 class="item-title">${name}</h4>
                        <p class="item-description-advanced">${desc}</p>
                        <div class="item-footer-advanced">
                            <span class="item-price-advanced">EGP ${price}</span>
                        </div>
                    </div>
                </div>`;
        });

        const catName = this.escape(cat.name_en || cat.name_ar || 'Category');
        const count = cat.items.length;

        container.html(`
            <section class="category-section-active">
                <div class="category-header-advanced">
                    <h2>${catName}</h2>
                    <p>${count} ${count === 1 ? 'dish' : 'dishes'} on the menu</p>
                </div>
                <div class="enhanced-menu-grid">
                    ${itemsHtml}
                </div>
            </section>
        `);

        setTimeout(() => container.find('.menu-item-advanced').addClass('show'), 50);
    },

    showSkeletons: function () {
        let skeletons = '';
        for (let i = 0; i < 6; i++) {
            skeletons += `
                <div class="menu-item-skeleton">
                    <div class="skeleton-image"></div>
                    <div class="skeleton-content">
                        <div class="skeleton-line title"></div>
                        <div class="skeleton-line desc"></div>
                        <div class="skeleton-line desc-short"></div>
                        <div class="skeleton-footer">
                            <div class="skeleton-line price"></div>
                        </div>
                    </div>
                </div>`;
        }

        $('#menuCategoriesContainer').html(`
            <section class="category-section-ready">
                <div class="skeleton-category-header">
                    <div class="skeleton-line category-title"></div>
                    <div class="skeleton-line category-desc"></div>
                </div>
                <div class="enhanced-menu-grid">
                    ${skeletons}
                </div>
            </section>
        `);
    },

    showEmpty: function (title, message) {
        $('#menuCategoriesContainer').html(`
            <div class="empty-menu-state">
                <i class="fas fa-utensils"></i>
                <h4>${this.escape(title)}</h4>
                <p>${this.escape(message)}</p>
            </div>
        `);
    },

    escape: function (value) {
        return $('<div>').text(value == null ? '' : String(value)).html();
    }
};

$(function () {
    VENYO_UI.loadComponent('#footer-placeholder', '../shared/components/footer.html');
    VENYO_MENU_BROWSE.init();
});
