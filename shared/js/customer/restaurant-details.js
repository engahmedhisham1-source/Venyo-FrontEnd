const VENYO_RESTAURANT_DETAILS = {
    slug: null,
    restaurant: null,
    selectedSlotId: null,
    // Release E2: the slot object the diner picked, so the deposit notice can
    // use its effective table_deposit_required flag for the chosen date.
    selectedSlot: null,
    heroSwiper: null,
    dishesSwiper: null,
    lightboxSwiper: null,

    init: function() {
        const urlParams = new URLSearchParams(window.location.search);
        this.slug = urlParams.get('slug');

        if (!this.slug) {
            window.location.href = 'restaurants.html';
            return;
        }

        // Release B: the diner's personal campaign link ("Book with this offer" in the e-mail)
        this.offerToken = urlParams.get('offer') || null;
        this.offer = null;
        if (this.offerToken) this.loadOffer();

        this.loadComponents();
        this.initDefaultDate();
        this.initBrowseMenuLinks();
        this.loadData();
        this.setupEventListeners();
        this.initJumpNav();
    },

    // "Browse The Menu" opens the read-only menu page (customer/menu.html).
    // Ordering stays on pre-order.html, which is only reachable after booking.
    initBrowseMenuLinks: function() {
        const browseUrl = `menu.html?slug=${encodeURIComponent(this.slug)}`;
        $('.browse-menu-tab').attr('href', browseUrl);
        $('.jump-nav-list a[href="#menu"]').attr('href', browseUrl).text('Menu');
    },

    loadComponents: function() {
        VENYO_UI.loadComponent('header', '../shared/components/header.html');
        VENYO_UI.loadComponent('footer', '../shared/components/footer.html');
    },

    initDefaultDate: function() {
        const dateInput = document.getElementById('reservationDate');
        if (dateInput) {
            const now = new Date();
            const year = now.getFullYear();
            const month = String(now.getMonth() + 1).padStart(2, '0');
            const day = String(now.getDate()).padStart(2, '0');
            const localToday = `${year}-${month}-${day}`;
            dateInput.value = localToday;
            dateInput.min = localToday;
        }
    },

    /**
     * Release 4 (I20): give this page its own title and description for Google
     * and for link previews, using the restaurant's own name and text.
     */
    applySeo: function() {
        try {
            const r = this.restaurant || {};
            const name = r.name_en || r.name_ar;
            if (!name) return;

            const title = name + ' | Venyo';
            let desc = String(r.description_en || '').replace(/\s+/g, ' ').trim();
            if (desc.length > 155) desc = desc.substring(0, 152).trim() + '...';
            if (!desc) desc = 'See photos, menu, reviews and available times, and reserve a table at ' + name + ' on Venyo.';
            const url = window.location.origin + '/customer/restaurant-details.html?slug=' + encodeURIComponent(this.slug);

            document.title = title;
            const setMeta = (selector, attr, value, create) => {
                let el = document.querySelector(selector);
                if (!el && create) {
                    el = document.createElement(create.tag);
                    Object.keys(create.attrs).forEach((k) => el.setAttribute(k, create.attrs[k]));
                    document.head.appendChild(el);
                }
                if (el) el.setAttribute(attr, value);
            };
            setMeta('meta[name="description"]', 'content', desc, { tag: 'meta', attrs: { name: 'description' } });
            setMeta('meta[property="og:title"]', 'content', title, { tag: 'meta', attrs: { property: 'og:title' } });
            setMeta('meta[property="og:description"]', 'content', desc, { tag: 'meta', attrs: { property: 'og:description' } });
            setMeta('meta[property="og:url"]', 'content', url, { tag: 'meta', attrs: { property: 'og:url' } });
            setMeta('link[rel="canonical"]', 'href', url, { tag: 'link', attrs: { rel: 'canonical' } });
        } catch (e) { /* never block the page because of search tags */ }
    },

    loadData: function() {
        VENYO_API.get(`/customer/restaurants/${this.slug}`).done((response) => {
            if (response.success) {
                this.restaurant = response.data;
                this.applySeo();
                this.renderInfo();
                this.renderGallery();
                this.initSliders();
                this.hidePageLoader();
                
                // Track visit (async, silent)
                VENYO_API.post(`/customer/restaurants/${this.slug}/visit`);

                if (this.restaurant.is_reservable) {
                    this.updateAvailableSlots();
                } else {
                    this.handleNonReservable();
                }
            } else {
                VENYO_UI.showToast('Restaurant not found', 'error');
                setTimeout(() => window.location.href = 'restaurants.html', 2000);
            }
        }).fail(() => {
            window.location.href = 'restaurants.html';
        });
    },

    setupEventListeners: function() {
        $('#reservationDate').on('change', () => {
            this.updateAvailableSlots();
        });

        $('#reserveBtn').on('click', () => {
            this.handleReservation();
        });

        // Release E2: the deposit total depends on the party size.
        $('#partySize').on('change', () => {
            this.updateTableDepositNotice();
        });

        // Smooth scroll for jump nav (in-page anchors only — "Menu" now
        // navigates to the browse page, so let that one follow its href)
        $('.jump-nav-list a').on('click', function(e) {
            const target = $(this).attr('href');
            if (!target || target.charAt(0) !== '#') return;

            const $target = $(target);
            if (!$target.length) return;

            e.preventDefault();
            $('html, body').animate({
                scrollTop: $target.offset().top - 150
            }, 600);
        });
    },

    initJumpNav: function() {
        const jumpNav = $('#jumpNav');
        const sections = $('section');
        const navLinks = $('.jump-nav-list a');

        $(window).on('scroll', () => {
            const scrollPos = $(window).scrollTop();
            
            // Show/Hide Nav
            if (scrollPos > 600) {
                jumpNav.addClass('visible');
            } else {
                jumpNav.removeClass('visible');
            }

            // Active State
            sections.each(function() {
                const top = $(this).offset().top - 200;
                const bottom = top + $(this).outerHeight();

                if (scrollPos >= top && scrollPos <= bottom) {
                    navLinks.removeClass('active');
                    jumpNav.find(`a[href="#${$(this).attr('id')}"]`).addClass('active');
                }
            });
        });
    },

    renderInfo: function() {
        const res = this.restaurant;
        $('.restaurant-title').text(res.name_en);
        // Content Updates
        $('#resTitle').text(res.name_en);
        $('#resTitleHeader').text(res.name_en);
        $('#heroCuisine').text(res.cuisine?.name_en || 'Exquisite');
        $('#heroType').text(res.type?.name_en || 'Dining');
        $('#resDescription').html(res.description_en || 'No description available.');
        
        // Main Chef Display
        if (res.main_chef) {
            $('#mainChefName').text(res.main_chef);
            $('#chefContainer').fadeIn();
        } else {
            $('#chefContainer').hide();
        }
        
        // Promoted Badge
    if (res.boost_mark || res.is_promoted) {
        // Release C2 (B174): the mark of the restaurant's paid level.
        $('.premium-badge').html('<i class="fas fa-crown"></i> ' + (res.boost_mark || 'Featured')).show();
    } else {
        $('.premium-badge').hide();
    }

    // Tags
        const tagsContainer = $('#resTags').empty();
        if (res.type) tagsContainer.append(`<span class="badge bg-purple-light p-2 px-3 rounded-pill me-2">${res.type.name_en}</span>`);
        if (res.cuisines && res.cuisines.length > 0) {
            res.cuisines.forEach(c => tagsContainer.append(`<span class="badge bg-gold-dark p-2 px-3 rounded-pill me-2">${c.name_en}</span>`));
        } else if (res.cuisine) {
            tagsContainer.append(`<span class="badge bg-gold-dark p-2 px-3 rounded-pill me-2">${res.cuisine.name_en}</span>`);
        }
        
        // Map & Info (Fancy Find Us - Data Driven)
        $('#detailLocation').text(res.address || 'Location information not available');
        const contactContainer = $('#contactChipsContainer').empty();
        
        // Phone Chip
        if (res.phone) {
            contactContainer.append(`
                <a href="tel:${res.phone}" class="contact-chip">
                    <i class="fas fa-phone"></i>
                    <span>${res.phone}</span>
                </a>
            `);
        }

        // Operating Hours Chip (Replaces Email)
        if (res.opening_time && res.closing_time) {
            const open = res.opening_time.substring(0, 5);
            const close = res.closing_time.substring(0, 5);
            contactContainer.append(`
                <div class="contact-chip hours-chip">
                    <i class="fas fa-clock"></i>
                    <span>Open: ${open} - ${close}</span>
                </div>
            `);
        }

        // Hide card if no contact info
        if (!res.phone && (!res.opening_time || !res.closing_time)) {
            $('.contact-card').parent().hide();
        } else {
            $('.contact-card').parent().show();
        }
        
        if (res.google_maps_link) {
            $('#mapsLink').attr('href', res.google_maps_link);
        } else {
            const searchUrl = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(res.name_en + ' ' + res.address)}`;
            $('#mapsLink').attr('href', searchUrl);
        }

        // Sidebar Menu Link
        if (res.menu_link) {
            $('#sidebarMenuLink').attr('href', res.menu_link);
            $('#sidebarQuickLinks').fadeIn();
        } else {
            $('#sidebarQuickLinks').hide();
        }

        // Pre-order Highlight
            if (res.is_reservable) {
                $('#preorderHeroBadge').show();
                $('#preorderCallout').show();
                $('#preorder-feature').show();
            } else {
                $('#preorderHeroBadge').hide();
                $('#preorderCallout').hide();
                $('#preorder-feature').hide();
            }
            // Menu CTA always visible (sidebar + in-card when reservable)
            $('#browseMenuSidebarWrap').show();

        // Experience Highlights (Dynamic)
        const highlightsGrid = $('#highlightsGrid').empty();
        
        // Add Facilities from API
        if (res.facilities && res.facilities.length > 0) {
            res.facilities.forEach(facility => {
                highlightsGrid.append(`
                    <div class="highlight-item">
                        <i class="${facility.icon || 'fas fa-check'}"></i>
                        <span>${facility.name_en}</span>
                    </div>
                `);
            });
        }

        // Seating Options Highlight
        if (res.seating_options) {
            let seatIcon = 'fas fa-chair';
            let seatLabel = res.seating_options.charAt(0).toUpperCase() + res.seating_options.slice(1) + ' Seating';
            
            if (res.seating_options === 'indoor') seatIcon = 'fas fa-door-open';
            else if (res.seating_options === 'outdoor') seatIcon = 'fas fa-tree';
            else if (res.seating_options === 'both') seatIcon = 'fas fa-arrows-alt-h';

            highlightsGrid.append(`
                <div class="highlight-item" title="Seating options">
                    <i class="${seatIcon}"></i>
                    <span>${seatLabel}</span>
                </div>
            `);
        }

        // Dress Code Highlight
        if (res.dress_code) {
            highlightsGrid.append(`
                <div class="highlight-item" title="Dress Code">
                    <i class="fas fa-user-tie"></i>
                    <span>Dress Code: ${res.dress_code}</span>
                </div>
            `);
        }

        if (!res.seating_options && (!res.facilities || res.facilities.length === 0)) {
            $('#highlights').hide();
        } else {
            $('#highlights').show();
        }

        // Rating
        const rating = (res.rating && res.rating > 0) ? res.rating : 0;
        $('#ratingNumber').text(rating > 0 ? rating : '0.0');
        $('#ratingStars').html(this.renderStars(rating));
        this.renderScoreBars();

        // Reviews List (Professional Minimalist Version)
        const reviewsContainer = $('#reviewsList').empty();
        const reviews = res.reviews || [];
        
        $('#reviewCountTotal').text(`Based on ${reviews.length} authentic guest experiences`);

        if (reviews.length > 0) {
            // Show only first 5 initially if many
            const initialCount = 6;
            this.renderPartialReviews(reviews.slice(0, initialCount));
            
            if (reviews.length > initialCount) {
                $('#loadMoreContainer').show();
                $('#loadMoreReviewsBtn').off('click').on('click', () => {
                    this.renderPartialReviews(reviews.slice(initialCount));
                    $('#loadMoreContainer').fadeOut();
                });
            } else {
                $('#loadMoreContainer').hide();
            }
        } else {
            reviewsContainer.append('<div class="alert alert-light text-center py-5 rounded-5 border-0">No reviews yet. Be the first to share your experience!</div>');
            $('#loadMoreContainer').hide();
        }
    },

    renderPartialReviews: function(reviewsChunk) {
        const container = $('#reviewsList');
        reviewsChunk.forEach(rev => {
            container.append(`
                <div class="professional-review-item">
                    <div class="review-meta-row">
                        <div class="review-user-info">
                            <img src="${rev.user_avatar || 'assets/images/avatar/default.png'}" class="review-avatar-circle">
                            <div>
                                <div class="review-user-name">${rev.user_name}</div>
                                <div class="review-date">${rev.date}</div>
                            </div>
                        </div>
                        <div class="review-stars-fancy">
                            ${this.renderStars(rev.rating)}
                        </div>
                    </div>
                    <div class="professional-review-content">
                        ${rev.comment || 'No comment provided.'}
                    </div>
                </div>
            `);
        });
    },

    renderStars: function(rating) {
        let starsHtml = '';
        const fullStars = Math.floor(rating);
        const hasHalfStar = rating % 1 >= 0.5;
        
        for (let i = 1; i <= 5; i++) {
            if (i <= fullStars) {
                starsHtml += '<i class="fas fa-star" style="color: var(--venyo-gold);"></i>';
            } else if (i === fullStars + 1 && hasHalfStar) {
                starsHtml += '<i class="fas fa-star-half-alt" style="color: var(--venyo-gold);"></i>';
            } else {
                starsHtml += '<i class="far fa-star" style="color: #ddd;"></i>';
            }
        }
        return starsHtml;
    },

    renderGallery: function() {
        const photos = this.restaurant.photos || [];
        const main = $('#mosaicMain').empty();
        const s1 = $('#mosaicSide1').empty();
        const s2 = $('#mosaicSide2').empty();
        const fullGallery = $('#fullGallery').empty();
        
        const placeholder = '../assets/images/background/bg1.jpg';
        
        // --- 1. Populate Header Mosaic (First 3 Photos) ---
        if (photos.length > 0) {
            main.append(`<img src="${photos[0].url}" class="w-100 h-100 object-fit-cover" onerror="this.src='${placeholder}'">`);
        } else {
            main.append(`<img src="${placeholder}" class="w-100 h-100 object-fit-cover">`);
        }

        if (photos.length > 1) {
            s1.css('background-image', `url('${photos[1].url}')`);
        } else {
            s1.css('background-image', `url('${placeholder}')`);
        }

        if (photos.length > 2) {
            s2.css('background-image', `url('${photos[2].url}')`);
        } else {
            s2.css('background-image', `url('${placeholder}')`);
        }

        // --- 2. Populate Full Gallery Grid (All Photos) ---
        if (photos.length > 0) {
            photos.forEach((photo, index) => {
                const item = $(`
                    <div class="gallery-item-full" data-index="${index}">
                        <img src="${photo.url}" alt="Restaurant Gallery Photo ${index + 1}" onerror="this.src='${placeholder}'">
                    </div>
                `);
                
                item.on('click', () => this.openLightbox(index));
                fullGallery.append(item);
            });
            $('#gallery').show();
            this.initLightbox();
        } else {
            $('#gallery').hide();
        }
    },

    initLightbox: function() {
        if (this.lightboxSwiper) this.lightboxSwiper.destroy();
        
        this.lightboxSwiper = new Swiper('.galleryLightboxSwiper', {
            loop: true,
            grabCursor: true,
            keyboard: { enabled: true },
            mousewheel: true,
            pagination: { el: '.swiper-pagination', clickable: true },
            navigation: {
                nextEl: '.swiper-button-next',
                prevEl: '.swiper-button-prev',
            },
            on: {
                init: (swiper) => {
                    const idx = swiper.realIndex || 0;
                    $('.current-index').text(String(idx + 1).padStart(2, '0'));
                },
                slideChange: (swiper) => {
                    const idx = swiper.realIndex;
                    if (!isNaN(idx)) {
                        $('.current-index').text(String(idx + 1).padStart(2, '0'));
                    }
                }
            }
        });

        // Keyboard Navigation
        $(document).off('keydown.galleryLightbox').on('keydown.galleryLightbox', (e) => {
            if (!$('#galleryLightbox').hasClass('show')) return;
            
            if (e.key === 'ArrowRight') this.lightboxSwiper.slideNext();
            if (e.key === 'ArrowLeft') this.lightboxSwiper.slidePrev();
            if (e.key === 'Escape') $('#galleryLightbox').modal('hide');
        });
    },

    openLightbox: function(index) {
        const photos = this.restaurant.photos || [];
        const wrapper = $('#lightboxSwiperWrapper').empty();
        $('.total-count').text(String(photos.length).padStart(2, '0'));

        photos.forEach(photo => {
            wrapper.append(`
                <div class="swiper-slide">
                    <img src="${photo.url}" class="img-fluid" alt="Gallery">
                </div>
            `);
        });

        const $modal = $('#galleryLightbox');
        $modal.modal('show');

        $modal.one('shown.bs.modal', () => {
            if (this.lightboxSwiper) {
                this.lightboxSwiper.update();
                this.lightboxSwiper.slideToLoop(index, 0);
                const idx = this.lightboxSwiper.realIndex;
                $('.current-index').text(String((isNaN(idx) ? index : idx) + 1).padStart(2, '0'));
            }
        });
    },

    initSliders: function() {
        // Dishes Slider remains
        this.dishesSwiper = new Swiper('#dishesSwiper', {
            slidesPerView: 1,
            spaceBetween: 20,
            pagination: { el: '.swiper-pagination', clickable: true },
            breakpoints: {
                640: { slidesPerView: 2 },
                1024: { slidesPerView: 3 }
            }
        });
    },

    renderScoreBars: function() {
        const container = $('#scoreBars').empty();
        const total = this.restaurant.reviews?.length || 0;
        
        // Distribution based on actual counts
        const scores = [
            { label: '5 Stars', count: 0, pct: 0 },
            { label: '4 Stars', count: 0, pct: 0 },
            { label: '3 Stars', count: 0, pct: 0 },
            { label: '2 Stars', count: 0, pct: 0 },
            { label: '1 Star', count: 0, pct: 0 }
        ];

        // If there are reviews, calculate actual distribution
        if (total > 0 && this.restaurant.reviews) {
            this.restaurant.reviews.forEach(r => {
                const floorRating = Math.floor(r.rating);
                if (floorRating === 5) scores[0].count++;
                else if (floorRating === 4) scores[1].count++;
                else if (floorRating === 3) scores[2].count++;
                else if (floorRating === 2) scores[3].count++;
                else if (floorRating === 1) scores[4].count++;
            });

            scores.forEach(s => {
                s.pct = Math.round((s.count / total) * 100);
            });
        }

        scores.forEach(s => {
            container.append(`
                <div class="score-bar-row">
                    <span class="score-bar-label">${s.label}</span>
                    <div class="score-bar-progress">
                        <div class="score-bar-fill" style="width: ${s.pct}%"></div>
                    </div>
                    <span class="score-bar-count">${s.count}</span>
                </div>
            `);
        });
    },

    // Release B: show the campaign offer above the time slots.
    loadOffer: function() {
        const esc = (v) => $('<div>').text(v == null ? '' : String(v)).html();
        VENYO_API.get('/customer/offers/' + encodeURIComponent(this.offerToken)).done((response) => {
            if (!response.success || !response.data) return;
            this.offer = response.data;
            const o = this.offer;
            let text;
            if (o.state === 'valid') {
                text = `<strong>Your offer: ${esc(o.offer)}</strong><br><span style="font-size:13px;">Valid ${esc(o.period)} &middot; ${esc(o.days_text)} &middot; ${esc(o.hours_text)}. Choose a date and time inside the offer, then reserve.</span>`;
            } else if (o.state === 'used') {
                text = '<strong>You have already used this offer.</strong> You can still book a table as usual.';
            } else {
                text = '<strong>This offer has ended.</strong> You can still book a table as usual.';
            }
            const box = $(`<div id="offerBanner" style="background:#f9f3e4;border:1px solid #ecd9a8;color:#5f2265;border-radius:12px;padding:12px 14px;margin-bottom:14px;line-height:1.5;">${text}<div id="offerMatch" style="font-size:13px;margin-top:6px;"></div></div>`);
            $('#offerBanner').remove();
            $('.time-slots-section').first().before(box);
        });
    },

    // Does the chosen date (and time, when given) fall inside the offer?
    offerMatches: function(date, rawTime) {
        const o = this.offer;
        if (!o || o.state !== 'valid' || !date) return null;
        if (date < o.start_date || date > o.end_date) return false;
        const day = new Date(date + 'T12:00:00').getDay();
        if (o.days && o.days.length && o.days.indexOf(day) === -1) return false;
        if (rawTime && o.time_from && o.time_to) {
            const t = String(rawTime).substring(0, 5);
            if (t < String(o.time_from).substring(0, 5) || t > String(o.time_to).substring(0, 5)) return false;
        }
        return true;
    },

    showOfferMatch: function(rawTime) {
        const match = this.offerMatches($('#reservationDate').val(), rawTime);
        if (match === null) return;
        $('#offerMatch').html(match
            ? '<span style="color:#1c7c3a;font-weight:600;">This booking is inside your offer.</span>'
            : '<span style="color:#b3261e;font-weight:600;">This date or time is outside your offer. You can still book, but without the offer.</span>');
    },

    updateAvailableSlots: function() {
        if (!this.restaurant?.is_reservable) return;

        this.selectedSlotId = null;
        this.selectedSlot = null;
        this.updateTableDepositNotice();
        $('#reserveBtn').prop('disabled', true);
        
        const date = $('#reservationDate').val();
        const container = $('#slotsGrid').empty();
        
        if (!date) return;

        $('#slotsLoading').show();
        $('#noSlotsMsg').hide();

        this.showOfferMatch(null);

        // Release B: a signed-in Regular or VIP diner also sees the slots kept for Regulars and VIPs.
        const signedIn = typeof VENYO_AUTH !== 'undefined' && VENYO_AUTH.isLoggedIn();
        VENYO_API.get(`/customer/restaurants/${this.slug}/available-slots`, { date }, signedIn).done((response) => {
            $('#slotsLoading').hide();

            if (response.success && response.data && response.data.length > 0) {
                response.data.forEach(slot => {
            const btn = $(`
                <button class="btn btn-outline-purple w-100 rounded-3 slot-btn-fancy ${!slot.is_available ? 'disabled-slot' : ''}" 
                        data-slot-id="${slot.id}"
                        ${!slot.is_available ? 'disabled' : ''}
                        ${slot.members_only ? 'title="Kept for Regular and VIP guests of this restaurant"' : ''}>
                    ${slot.time}${slot.members_only ? ' <i class="fa fa-star" style="color:#d4af37;"></i>' : ''}
                </button>
            `);
            
            if (slot.is_available) {
                btn.on('click', () => { this.selectSlot(slot, btn); this.showOfferMatch(slot.raw_time); });
            }
            container.append(btn);
        });
            } else {
                $('#noSlotsMsg').show();
            }
        }).fail(() => {
            $('#slotsLoading').hide();
            $('#noSlotsMsg').show();
        });
    },

    selectSlot: function(slot, btn) {
        this.selectedSlotId = slot.id;
        this.selectedSlot = slot;
        $('#slotsGrid .btn').removeClass('btn-primary text-white').addClass('btn-outline-primary');
        $(btn).removeClass('btn-outline-primary').addClass('btn-primary text-white');
        $('#reserveBtn').prop('disabled', false);
        this.updateTableDepositNotice();
    },

    // Release E2: table-deposit notice in the booking widget. Shown when the
    // picked slot/date effectively requires a deposit (per-date exception
    // overrides the slot default) and the restaurant set a per-guest amount.
    // VIP diners (5+ completed visits) see the waiver instead of a charge.
    updateTableDepositNotice: function() {
        const $notice = $('#tableDepositNotice');
        if (!$notice.length) return;
        const perGuest = parseInt((this.restaurant || {}).table_deposit_amount, 10) || 0;
        const slot = this.selectedSlot;
        if (!slot || !slot.table_deposit_required || perGuest <= 0) {
            $notice.hide().empty();
            return;
        }
        if (slot.table_deposit_waived_vip) {
            $notice.html('<i class="fas fa-crown me-1"></i> Table deposit waived - VIP perk');
            $notice.show();
            return;
        }
        const guests = parseInt($('#partySize').val(), 10) || 1;
        $notice.html(`<i class="fas fa-wallet me-1"></i> Table deposit required: EGP ${perGuest} per guest x ${guests} = EGP ${perGuest * guests}`);
        $notice.show();
    },

    handleReservation: function() {
        if (!VENYO_AUTH.isLoggedIn()) {
            VENYO_UI.showToast('Please login to reserve a table', 'info');
            setTimeout(() => window.location.href = 'log-in.html?redirect=' + encodeURIComponent(window.location.href), 1500);
            return;
        }

        if (!this.selectedSlotId) {
            VENYO_UI.showToast('Please select a time slot', 'warning');
            return;
        }

        const data = {
            restaurant_id: this.restaurant.id,
            time_slot_id: this.selectedSlotId,
            date: $('#reservationDate').val(),
            guests_count: $('#partySize').val() || 2
        };
        if (this.offerToken) data.offer = this.offerToken;

        VENYO_UI.setLoading('#reserveBtn', true);

        VENYO_API.post('/customer/reservations/lock-slot', data, true).done((response) => {
            if (response.success) {
                sessionStorage.setItem('pending_reservation_id', response.data.reservation_id);
                // Release B: tell the diner when the campaign offer could not be put on this booking.
                if (response.data.offer_note) {
                    VENYO_UI.showToast(response.data.offer_note, 'warning');
                    setTimeout(() => window.location.href = 'complete-reservation.html', 3500);
                } else {
                    if (response.data.offer_applied) VENYO_UI.showToast('Your offer is on this booking.', 'success');
                    window.location.href = 'complete-reservation.html';
                }
            }
        }).fail((xhr) => {
            const message = xhr.responseJSON?.message || 'Failed to lock slot. Try another time.';
            VENYO_UI.showToast(message, 'danger');
            this.updateAvailableSlots();
        }).always(() => {
            VENYO_UI.setLoading('#reserveBtn', false);
        });
    },

    handleNonReservable: function() {
        $('.time-slots-section, #reserveBtn').hide();
        $('#notReservableMsg').fadeIn();
    },

    hidePageLoader: function() {
        $('#pageLoader, #pageSkeleton').addClass('fade-out');
        setTimeout(() => $('#pageLoader, #pageSkeleton').hide(), 500);
    }
};

$(document).ready(function() {
    VENYO_RESTAURANT_DETAILS.init();
});
