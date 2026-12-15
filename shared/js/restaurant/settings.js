$(document).ready(function () {
    REST_AUTH.checkAccess();

    // Global lookups data
    let lookupsData = null;

    // Initialize
    initSettings();

    async function initSettings() {
        initSelect2();
        await loadLookups();
        loadProfileData();
        initTabSwitching();
        initFormHandlers();
        initSidebarToggle();
        initPhoneFormatter();
    }

    function initSelect2() {
        if ($.fn.select2) {
            $('.select2-multi').select2({
                placeholder: "Select one or more options",
                allowClear: true,
                width: '100%',
                maximumSelectionLength: 3
            });
        }
    }

    /**
     * Load Lookups (Areas, Types, Cuisines, Facilities)
     */
    function loadLookups() {
        return VENYO_API.get('/restaurant/lookups', null, true)
            .done(function (response) {
                if (response.success) {
                    lookupsData = response.data;
                    populateLookups(lookupsData);
                }
            });
    }

    function populateLookups(data) {
        // Populate Areas
        const $areaSelect = $('#area_id');
        $areaSelect.html('<option value="">Select Area</option>');
        data.areas.forEach(area => {
            $areaSelect.append(`<option value="${area.id}">${area.name_en} / ${area.name_ar}</option>`);
        });

        // Handle Area Change for Sub-Areas
        $areaSelect.off('change').on('change', function(e, initialValue) {
            const areaId = $(this).val();
            const $subAreaSelect = $('#sub_area_id');
            $subAreaSelect.html('<option value="">Select Sub-Area</option>');
            
            if (areaId) {
                const area = data.areas.find(a => a.id == areaId);
                if (area && area.sub_areas) {
                    area.sub_areas.forEach(sub => {
                        $subAreaSelect.append(`<option value="${sub.id}">${sub.name_en} / ${sub.name_ar}</option>`);
                    });
                }
            }

            if (initialValue) {
                $subAreaSelect.val(initialValue);
            }
        });

        // Populate Types
        const $typeSelect = $('#restaurant_type_id');
        $typeSelect.html('<option value="">Select Type</option>');
        data.types.forEach(type => {
            $typeSelect.append(`<option value="${type.id}">${type.name_en} / ${type.name_ar}</option>`);
        });

        // Populate Cuisines
        const $cuisineSelect = $('#cuisine_ids');
        $cuisineSelect.empty();
        data.cuisines.forEach(c => {
            $cuisineSelect.append(`<option value="${c.id}">${c.name_en} / ${c.name_ar}</option>`);
        });
        if ($.fn.select2) $cuisineSelect.trigger('change');

        // Populate Facilities
        const $facList = $('#facilities-list');
        $facList.empty();
        data.facilities.forEach(fac => {
            $facList.append(`
                <label class="facility-checkbox" data-fac-id="${fac.id}">
                    <input type="checkbox" name="facilities" value="${fac.id}">
                    <div class="fac-content">
                        <i class="fa ${fac.icon || 'fa-star'}"></i>
                        <span>${fac.name_en}</span>
                    </div>
                </label>
            `);
        });
    }

    /**
     * Load current profile data
     */
    function loadProfileData() {
        VENYO_UI.showLoader();
        VENYO_API.get('/restaurant/profile', null, true)
            .done(function (response) {
                if (response.success) {
                    const data = response.data;
                    
                    // Basic Info
                    $('#name_en').val(data.name_en);
                    $('#name_ar').val(data.name_ar);
                    $('#description_en').val(data.description_en || '');
                    $('#description_ar').val(data.description_ar || '');
                    
                    if (data.phone) {
                        $('#phone').val(data.phone);
                        $('#placeholder-phone').val(data.phone);
                    }
                    
                    $('#address').val(data.address || '');
                    $('#google_maps_link').val(data.google_maps_link || '');
                    $('#main_chef').val(data.main_chef || '');
                    $('#bank_name').val(data.bank_name || '');
                    $('#account_number').val(data.account_number || '');
                    $('#iban').val(data.iban || '');
                    $('#ops_director_name').val(data.ops_director_name || '');
                    $('#ops_director_phone').val(data.ops_director_phone || '');
                    $('#ops_director_consent').prop('checked', !!data.ops_director_consent);
                    if (data.ops_director_consent_text) {
                        $('#ops-director-consent-copy').text(data.ops_director_consent_text);
                    }

                    // Selects - Use trigger with extra param to set sub-area value
                    if (data.area_id) {
                        $('#area_id').val(data.area_id);
                        // Trigger change manually to populate sub-areas
                        const $areaSelect = $('#area_id');
                        const areaId = data.area_id;
                        const areasData = lookupsData.areas;
                        const area = areasData.find(a => a.id == areaId);
                        const $subAreaSelect = $('#sub_area_id');
                        $subAreaSelect.html('<option value="">Select Sub-Area</option>');
                        if (area && area.sub_areas) {
                            area.sub_areas.forEach(sub => {
                                $subAreaSelect.append(`<option value="${sub.id}">${sub.name_en} / ${sub.name_ar}</option>`);
                            });
                        }
                        if (data.sub_area_id) {
                            $subAreaSelect.val(data.sub_area_id);
                        }
                    }
                    
                    $('#restaurant_type_id').val(data.restaurant_type_id || '');
                    
                    if (data.cuisine_ids) {
                        $('#cuisine_ids').val(data.cuisine_ids).trigger('change');
                    }
                    $('#dress_code').val(data.dress_code || '');
                    $('#seating_options').val(data.seating_options || 'both');
                    // Release E2: per-guest table deposit amount (empty = off/null).
                    $('#table_deposit_amount').val(data.table_deposit_amount === null || data.table_deposit_amount === undefined ? '' : String(data.table_deposit_amount));

                    // Facilities - ensure they are checked
                    if (data.facilities) {
                        data.facilities.forEach(f => {
                            $(`input[name="facilities"][value="${f.id}"]`).prop('checked', true);
                        });
                    }

                    // Owner Info
                    if (data.owner) {
                        $('#owner_name').val(data.owner.name);
                        $('#owner_email').val(data.owner.email);
                        $('#owner_phone').val(data.owner.phone || '');
                    }

                    // Status & Policies
                    $('#is_active').prop('checked', !!data.is_active);
                    $('#is_reservable').prop('checked', !!data.is_reservable);
                    $('#auto_accept').prop('checked', !!data.auto_accept);
                    $('#opening_time').val(data.opening_time);
                    $('#closing_time').val(data.closing_time);

                    // Photos
                    if (data.logo_url) {
                        $('#logo-preview').html(`<img src="${data.logo_url}" alt="Logo">`).addClass('has-image');
                    }
                    if (data.cover_photo_url) {
                        $('#cover-preview').html(`<img src="${data.cover_photo_url}" alt="Cover">`).addClass('has-image');
                    }

                    // Gallery
                    if (data.photos) renderGallery(data.photos);

                    // Re-render subscription alert if present
                    if (window.VENYO_UI && data.subscription_status) {
                        VENYO_UI.renderSubscriptionAlert(data.subscription_status);
                    }
                }
            });
    }

    function renderGallery(photos) {
        const $gallery = $('#restaurant-gallery');
        $gallery.find('.gallery-item').remove();
        photos.forEach(photo => {
            $gallery.append(`
                <div class="gallery-item" data-id="${photo.id}">
                    <img src="${photo.url}" alt="Gallery Photo">
                    <div class="gallery-item-actions">
                        <button class="gallery-action-btn btn-delete-gallery" data-id="${photo.id}">
                            <i class="fa fa-trash"></i>
                        </button>
                    </div>
                </div>
            `);
        });
    }




    /**
     * JS Validation with Shake Effect
     */
    function validateRestaurantForm() {
        let isValid = true;
        const fields = [
            { id: '#name_en', name: 'Restaurant Name (English)' },
            { id: '#name_ar', name: 'Restaurant Name (Arabic)' },
            { id: '#address', name: 'Address' },
            { id: '#area_id', name: 'City / Area' },
            { id: '#restaurant_type_id', name: 'Restaurant Type' },
            { id: '#cuisine_ids', name: 'Cuisine Type' }
        ];

        // Reset all
        fields.forEach(f => $(f.id).removeClass('shake-error'));

        fields.forEach(f => {
            const val = $(f.id).val();
            if (!val) {
                $(f.id).addClass('shake-error');
                isValid = false;
            }
        });

        // Cuisine limit check
        const selectedCuisines = $('#cuisine_ids').val();
        if (selectedCuisines && selectedCuisines.length > 3) {
            $('#cuisine_ids').next('.select2-container').addClass('shake-error');
            VENYO_UI.showToast('You can select a maximum of 3 cuisines', 'error');
            isValid = false;
        }

        if (!isValid) {
            VENYO_UI.showToast('Please fill all required fields', 'warning');
            // Remove shake class after animation
            setTimeout(() => $('.shake-error').removeClass('shake-error'), 600);
        }
        return isValid;
    }

    function initFormHandlers() {
        $('#ops-director-form').on('submit', function (e) {
            e.preventDefault();

            const phone = $('#ops_director_phone').val().trim();
            const consent = $('#ops_director_consent').is(':checked');
            if (phone && !consent) {
                VENYO_UI.showToast('Consent is required when an Operations Director phone number is provided', 'warning');
                return;
            }

            const $btn = $(this).find('button[type="submit"]');
            VENYO_UI.setLoading($btn, true);
            VENYO_API.put('/restaurant/profile', {
                name_en: $('#name_en').val(),
                name_ar: $('#name_ar').val(),
                address: $('#address').val(),
                ops_director_name: $('#ops_director_name').val().trim(),
                ops_director_phone: phone,
                ops_director_consent: consent,
                ops_director_consent_text: consent ? $('#ops-director-consent-copy').text().trim() : null
            }, true)
                .done(() => VENYO_UI.showToast('Operations Director settings saved', 'success'))
                .fail(xhr => {
                    const message = xhr.responseJSON?.message || 'Failed to save Operations Director settings';
                    const errors = xhr.responseJSON?.errors;
                    VENYO_UI.showToast(errors ? `${message}: ${Object.values(errors).flat().join(' ')}` : message, 'danger');
                })
                .always(() => VENYO_UI.setLoading($btn, false));
        });

        // Main Form (Combines Basic Info + Type + Cuisine + Facilities)
        $('#restaurant-form').on('submit', function (e) {
            e.preventDefault();
            if (!validateRestaurantForm()) return;

            const $btn = $(this).find('button[type="submit"]');
            VENYO_UI.setLoading($btn, true);

            const selectedFacs = [];
            $('input[name="facilities"]:checked').each(function() {
                selectedFacs.push($(this).val());
            });

            const data = {
                name_en: $('#name_en').val(),
                name_ar: $('#name_ar').val(),
                description_en: $('#description_en').val(),
                description_ar: $('#description_ar').val(),
                phone: $('#phone').val(),
                address: $('#address').val(),
                area_id: $('#area_id').val(),
                sub_area_id: $('#sub_area_id').val(),
                restaurant_type_id: $('#restaurant_type_id').val(),
                cuisines: $('#cuisine_ids').val(),
                google_maps_link: $('#google_maps_link').val(),
                dress_code: $('#dress_code').val(),
                seating_options: $('#seating_options').val(),
                // Release E2: empty dropdown sends null (off); otherwise send the integer amount.
                table_deposit_amount: $('#table_deposit_amount').val() === '' ? null : parseInt($('#table_deposit_amount').val(), 10),
                main_chef: $('#main_chef').val(),
                bank_name: $('#bank_name').val(),
                account_number: $('#account_number').val(),
                iban: $('#iban').val(),
                facilities: selectedFacs
            };

            VENYO_API.put('/restaurant/profile', data, true)
                .done(() => {
                    VENYO_UI.showToast('Restaurant details saved!', 'success');
                    if (window.VENYO_PROGRESS) VENYO_PROGRESS.load();
                })
                .fail(xhr => {
                    const message = xhr.responseJSON?.message || 'Update failed';
                    const errors = xhr.responseJSON?.errors;
                    
                    let errorHtml = message;
                    if (errors) {
                        errorHtml += '<br><small>' + Object.values(errors).flat().join('<br>') + '</small>';
                    }

                    Swal.fire({
                        title: 'Update Failed',
                        html: errorHtml,
                        icon: 'error',
                        confirmButtonColor: '#ff4757',
                        customClass: { popup: 'venyo-premium-modal' }
                    });
                })
                .always(() => VENYO_UI.setLoading($btn, false));
        });

        // Save Facilities using dedicated API
        $('#btn-save-facilities').on('click', function() {
            const $btn = $(this);
            VENYO_UI.setLoading($btn, true);

            const selectedFacs = [];
            $('input[name="facilities"]:checked').each(function() {
                selectedFacs.push(parseInt($(this).val()));
            });

            VENYO_API.post('/restaurant/facilities/sync', { facility_ids: selectedFacs }, true)
                .done(() => {
                    VENYO_UI.showToast('Facilities updated!', 'success');
                    if (window.VENYO_PROGRESS) VENYO_PROGRESS.load();
                })
                .fail(xhr => VENYO_UI.showToast(xhr.responseJSON?.message || 'Failed to save facilities', 'danger'))
                .always(() => VENYO_UI.setLoading($btn, false));
        });

        // Policies Form using dedicated API
        $('#policies-form').on('submit', function (e) {
            e.preventDefault();
            const $btn = $(this).find('button[type="submit"]');
            VENYO_UI.setLoading($btn, true);

            const data = {
                is_reservable: $('#is_reservable').is(':checked'),
                auto_accept: $('#auto_accept').is(':checked'),
                opening_time: $('#opening_time').val(),
                closing_time: $('#closing_time').val()
            };

            VENYO_API.put('/restaurant/profile/policies', data, true)
                .done(() => VENYO_UI.showToast('Policies updated!', 'success'))
                .fail(xhr => VENYO_UI.showToast(xhr.responseJSON?.message || 'Update failed', 'danger'))
                .always(() => VENYO_UI.setLoading($btn, false));
        });

        // Other handlers remain similar...
        $('#owner-form').on('submit', function (e) {
            e.preventDefault();
            const $btn = $(this).find('button[type="submit"]');
            VENYO_UI.setLoading($btn, true);
            VENYO_API.put('/restaurant/profile/owner', { name: $('#owner_name').val(), phone: $('#owner_phone').val() }, true)
                .done(() => VENYO_UI.showToast('Owner profile updated!', 'success'))
                .fail(xhr => VENYO_UI.showToast(xhr.responseJSON?.message || 'Update failed', 'danger'))
                .always(() => VENYO_UI.setLoading($btn, false));
        });

        $('#password-form').on('submit', function (e) {
            e.preventDefault();
            const $btn = $(this).find('button[type="submit"]');
            const data = { current_password: $('#current_password').val(), new_password: $('#new_password').val(), new_password_confirmation: $('#new_password_confirmation').val() };
            if (data.new_password !== data.new_password_confirmation) return VENYO_UI.showToast('Passwords do not match', 'warning');
            VENYO_UI.setLoading($btn, true);
            VENYO_API.put('/restaurant/profile/password', data, true)
                .done(() => { 
                    VENYO_UI.showToast('Your password has been updated globally!', 'success'); 
                    $('#password-form')[0].reset(); 
                })
                .fail(xhr => {
                    const message = xhr.responseJSON?.message || 'Failed to update password';
                    const errors = xhr.responseJSON?.errors;
                    
                    let errorHtml = `<strong>${message}</strong>`;
                    if (errors) {
                        errorHtml += '<ul class="text-left mt-2 mb-0" style="font-size: 0.9em; list-style: inside;">';
                        Object.values(errors).flat().forEach(err => {
                            errorHtml += `<li>${err}</li>`;
                        });
                        errorHtml += '</ul>';
                    }

                    Swal.fire({
                        title: 'Password Validation Failed',
                        html: errorHtml,
                        icon: 'error',
                        confirmButtonColor: '#ff4757',
                        customClass: { popup: 'venyo-premium-modal' }
                    });
                })
                .always(() => VENYO_UI.setLoading($btn, false));
        });

        $('#is_active').on('change', function() { saveStatusChange({ is_active: $(this).is(':checked') }); });
        
        // Media Uploads
        $('#logo-input').on('change', function() { uploadPhoto(this.files[0], 'logo'); });
        $('#cover-input').on('change', function() { uploadPhoto(this.files[0], 'cover'); });
        $('#gallery-input').on('change', function() { uploadGalleryPhoto(this.files[0]); });
        $('#btn-add-gallery-photo').on('click', () => $('#gallery-input').click());
        $(document).on('click', '.btn-delete-gallery', function() { deleteGalleryPhoto($(this).data('id')); });

        // Bank Form Handler
        $('#bank-form').on('submit', function(e) {
            e.preventDefault();

            // Validation
            const bankName = $('#bank_name').val();
            const accNum = $('#account_number').val();
            const iban = $('#iban').val();

            if (!bankName || !accNum || !iban) {
                VENYO_UI.showToast('Please fill all bank details', 'warning');
                return;
            }

            const $btn = $(this).find('button[type="submit"]');
            VENYO_UI.setLoading($btn, true);

            const data = {
                bank_name: $('#bank_name').val(),
                account_number: $('#account_number').val(),
                iban: $('#iban').val(),
                // Support partial update by sending required fields or just these
                name_en: $('#name_en').val(), // Controller currently requires these for validation
                name_ar: $('#name_ar').val(),
                address: $('#address').val()
            };

            VENYO_API.put('/restaurant/profile', data, true)
                .done(() => {
                    VENYO_UI.showToast('Bank details saved!', 'success');
                    if (window.VENYO_PROGRESS) VENYO_PROGRESS.load();
                })
                .fail(xhr => VENYO_UI.showToast(xhr.responseJSON?.message || 'Failed to save bank details', 'danger'))
                .always(() => VENYO_UI.setLoading($btn, false));
        });

        // ===== Payout Account =====
        const PAYOUT_WALLETS = ['vodafone', 'etisalat', 'orange', 'bank_wallet'];
        const PAYOUT_BANKS = ['bank_card', 'instant_bank'];

        function togglePayoutFields() {
            const issuer = $('#payout_issuer').val();
            $('#payout-wallet-fields').toggle(PAYOUT_WALLETS.includes(issuer));
            $('#payout-bank-fields').toggle(PAYOUT_BANKS.includes(issuer));
        }

        function loadPayoutAccount() {
            VENYO_API.get('/restaurant/profile/payout', null, true).done(function (res) {
                if (!res.success) return;
                const d = res.data || {};
                $('#payout_issuer').val(d.payout_issuer || '');
                $('#payout_national_id').val(d.payout_national_id || '');
                $('#payout_msisdn').val(d.payout_msisdn || '');
                $('#payout_full_name').val(d.payout_full_name || '');
                $('#payout_bank_account_number').val(d.payout_bank_account_number || '');
                $('#payout_bank_code').val(d.payout_bank_code || '');
                togglePayoutFields();

                const $badge = $('#payout-status-badge');
                if (d.payout_verified) {
                    $badge.text('Verified').css({ background: '#1e7e34', color: '#fff' }).show();
                } else if (d.is_complete) {
                    $badge.text('Pending verification').css({ background: '#b8860b', color: '#fff' }).show();
                } else {
                    $badge.hide();
                }
            });
        }

        loadPayoutAccount();
        $('#payout_issuer').on('change', togglePayoutFields);

        $('#payout-form').on('submit', function (e) {
            e.preventDefault();
            const issuer = $('#payout_issuer').val();
            const nationalId = $('#payout_national_id').val().trim();

            if (!issuer) return VENYO_UI.showToast('Please choose a payout method', 'warning');
            if (!/^\d{14}$/.test(nationalId)) return VENYO_UI.showToast('National ID must be 14 digits', 'warning');

            const data = { payout_issuer: issuer, payout_national_id: nationalId };
            if (PAYOUT_WALLETS.includes(issuer)) {
                const msisdn = $('#payout_msisdn').val().trim();
                if (!/^01\d{9}$/.test(msisdn)) return VENYO_UI.showToast('Enter a valid wallet phone (01XXXXXXXXX)', 'warning');
                data.payout_msisdn = msisdn;
            } else {
                data.payout_full_name = $('#payout_full_name').val().trim();
                data.payout_bank_account_number = $('#payout_bank_account_number').val().trim();
                data.payout_bank_code = $('#payout_bank_code').val().trim();
                if (!data.payout_full_name || !data.payout_bank_account_number || !data.payout_bank_code) {
                    return VENYO_UI.showToast('Fill full name, account/IBAN and bank code', 'warning');
                }
            }

            const $btn = $(this).find('button[type="submit"]');
            VENYO_UI.setLoading($btn, true);
            VENYO_API.put('/restaurant/profile/payout', data, true)
                .done(() => {
                    VENYO_UI.showToast('Payout account saved!', 'success');
                    loadPayoutAccount();
                })
                .fail(xhr => VENYO_UI.showToast(xhr.responseJSON?.message || 'Failed to save payout account', 'danger'))
                .always(() => VENYO_UI.setLoading($btn, false));
        });
    }

    function saveStatusChange(data) {
        VENYO_API.put('/restaurant/profile/status', data, true)
            .done(response => {
                VENYO_UI.showToast(response.message || (data.is_active ? 'Restaurant is ACTIVE!' : 'Restaurant is offline.'), 'success');
            })
            .fail(xhr => {
                const msg = xhr.responseJSON?.message || 'Activation failed';
                Swal.fire({
                    title: 'Activation Refused',
                    text: msg,
                    icon: 'error',
                    confirmButtonColor: '#ff4757',
                    customClass: { popup: 'venyo-premium-modal' }
                });
                $('#is_active').prop('checked', !data.is_active);
            });
    }

    function uploadPhoto(file, type) {
        if (!file) return;
        const formData = new FormData();
        formData.append('image', file);
        formData.append('type', type); // 'logo' or 'cover'
        const $preview = type === 'logo' ? $('#logo-preview') : $('#cover-preview');
        $preview.addClass('loading').find('i, span').hide();
        $preview.append('<i class="fa fa-spinner fa-spin loading-spinner"></i>');

        $.ajax({
            url: VENYO_CONFIG.API_BASE_URL + '/restaurant/photos',
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            headers: { 'Authorization': 'Bearer ' + localStorage.getItem(VENYO_CONFIG.STORAGE_KEYS.OWNER_TOKEN) }
        }).done(response => {
            if (response.success && response.data.url) {
                VENYO_UI.showToast(`${type === 'logo' ? 'Logo' : 'Cover'} photo updated!`, 'success');
                $preview.removeClass('loading').find('.loading-spinner').remove();
                $preview.html(`<img src="${response.data.url}" alt="Photo">`).addClass('has-image');
                if (window.VENYO_PROGRESS) VENYO_PROGRESS.load();
            } else {
                VENYO_UI.showToast('Upload failed - no URL returned', 'danger');
                $preview.removeClass('loading').find('.loading-spinner').remove();
                $preview.find('i, span').show();
            }
        }).fail(() => {
            VENYO_UI.showToast('Upload failed', 'danger');
            $preview.removeClass('loading').find('.loading-spinner').remove();
            $preview.find('i, span').show();
        });
    }

    function uploadGalleryPhoto(file) {
        if (!file) return;
        const formData = new FormData();
        formData.append('image', file);
        formData.append('is_cover', false);
        VENYO_UI.showToast('Uploading to gallery...', 'info');
        $.ajax({
            url: VENYO_CONFIG.API_BASE_URL + '/restaurant/photos',
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            headers: { 'Authorization': 'Bearer ' + localStorage.getItem(VENYO_CONFIG.STORAGE_KEYS.OWNER_TOKEN) }
        }).done(() => {
            VENYO_UI.showToast('Gallery updated!', 'success');
            loadProfileData();
            if (window.VENYO_PROGRESS) VENYO_PROGRESS.load();
        }).fail(() => VENYO_UI.showToast('Upload failed', 'danger'));
    }

    function deleteGalleryPhoto(id) {
        Swal.fire({
            title: 'Delete Photo?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#ff4757',
            customClass: { popup: 'venyo-premium-modal' }
        }).then(res => {
            if (res.isConfirmed) {
                VENYO_API.delete(`/restaurant/photos/${id}`, {}, true).done(() => {
                    $(`.gallery-item[data-id="${id}"]`).remove();
                    VENYO_UI.showToast('Deleted', 'success');
                    if (window.VENYO_PROGRESS) VENYO_PROGRESS.load();
                });
            }
        });
    }

    function initPhoneFormatter() {
        $('#placeholder-phone').on('input', function() {
            let val = $(this).val().replace(/\D/g, '');
            if (val.startsWith('01')) val = '2' + val;
            if (val.startsWith('1')) val = '20' + val;
            if (val.length > 0 && !val.startsWith('+')) val = '+' + val;
            $('#phone').val(val);
        });
    }

    function initTabSwitching() {
        $('.tab-btn').on('click', function() {
            const tabId = $(this).data('tab');
            $('.tab-btn').removeClass('active');
            $(this).addClass('active');
            $('.tab-content').removeClass('active');
            $(`#${tabId}-tab`).addClass('active');
        });
    }

    function initSidebarToggle() {
        $('#sidebar-toggle').on('click', () => $('#sidebar').toggleClass('open'));
    }
});
