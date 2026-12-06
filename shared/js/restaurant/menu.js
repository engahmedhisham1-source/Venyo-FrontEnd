/**
 * Venyo Restaurant Menu Management
 * Handles categories and items with full modal form
 */

$(document).ready(function () {
    REST_AUTH.checkAccess();

    let categories = [];
    let selectedImage = null;

    // Initialize
    loadCategories().done(() => {
        loadMenuItems();
    });
    initEventHandlers();
    initSidebarToggle();

    /**
     * Load categories and populate dropdown
     */
    function loadCategories() {
        return VENYO_API.get('/restaurant/menu/categories', null, true)
            .done(function (response) {
                if (response.success) {
                    categories = response.data;
                    populateCategoryDropdown();
                }
            });
    }

    /**
     * Populate category dropdown
     */
    function populateCategoryDropdown() {
        const $dropdown = $('#item-category');
        $dropdown.empty().append('<option value="">Select Category</option>');
        
        categories.forEach(cat => {
            $dropdown.append(`<option value="${cat.id}">${cat.name_en}</option>`);
        });
    }

    /**
     * Load all menu items grouped by category
     */
    function loadMenuItems() {
        VENYO_API.get('/restaurant/menu/items', null, true)
            .done(function (response) {
                if (response.success) {
                    const items = response.data.data || response.data;
                    renderMenuGrid(items);
                }
            })
            .fail(function () {
                $('#menu-grid').html('<div class="empty-state">Failed to load menu</div>');
            });
    }

    /**
     * Render menu items grouped by category
     */
    function renderMenuGrid(items) {
        const $grid = $('#menu-grid');
        $grid.empty();
        console.log('[Menu] Rendering items:', items);

        if (!categories.length) {
            $grid.html(`
                <div class="empty-state">
                    <i class="fa fa-folder-open-o"></i>
                    <p>No categories found. Add a category first!</p>
                </div>
            `);
            return;
        }

        // Group items by category
        const grouped = {};
        categories.forEach(cat => { grouped[cat.id] = []; });
        items.forEach(item => {
            const catId = item.menu_category_id || (item.category && item.category.id);
            if (grouped[catId]) {
                grouped[catId].push(item);
            }
        });

        categories.forEach(cat => {
            const catItems = grouped[cat.id] || [];
            
            const itemsHtml = catItems.map(item => `
                <div class="menu-item-card wow fadeInUp" data-id="${item.id}">
                    <div class="item-image-wrapper">
                        <img src="${item.image_url || '../assets/images/default-food.png'}" alt="${item.name_en}">
                        <div class="item-price-tag">${item.price} EGP</div>
                    </div>
                    <div class="item-content">
                        <span class="item-name">${item.name_en}</span>
                        ${item.name_ar ? `<span class="item-name-ar">${item.name_ar}</span>` : ''}
                        <p class="item-desc">${item.description_en || 'Savory dish prepared with fresh ingredients.'}</p>
                        <div class="item-footer">
                            <button class="action-btn-mini edit btn-edit-item" data-item='${JSON.stringify(item)}'>
                                <i class="fa fa-pencil"></i> Edit
                            </button>
                            <button class="action-btn-mini reject btn-delete-item" data-id="${item.id}">
                                <i class="fa fa-trash-o"></i> Delete
                            </button>
                        </div>
                    </div>
                </div>
            `).join('');

            $grid.append(`
                <div class="category-section" id="cat-${cat.id}">
                    <div class="category-header">
                        <h3>${cat.name_en} <span style="font-size: 16px; opacity: 0.7; font-weight: 400; margin-left: 10px;">${cat.name_ar || ''}</span></h3>
                        <div class="cat-actions" style="display:flex; gap:10px; align-items:center;">
                            <span class="badge" style="background: var(--venyo-purple); color: white; border-radius: 20px; padding: 5px 15px;">${catItems.length} Products</span>
                            <button class="action-btn-mini reject btn-delete-category" data-id="${cat.id}" title="Delete Category">
                                <i class="fa fa-trash"></i>
                            </button>
                        </div>
                    </div>
                    <div class="items-grid">
                        ${itemsHtml || '<div class="empty-state mini">No items yet</div>'}
                    </div>
                </div>
            `);
        });
    }

    /**
     * Initialize event handlers
     */
    function initEventHandlers() {
        // Open Add Item modal
        $('#btn-add-item').on('click', function () {
            openItemModal();
        });

        // Close modal
        $('#modal-close, #btn-cancel').on('click', function () {
            closeItemModal();
        });

        // Click outside to close
        $('#item-modal').on('click', function (e) {
            if (e.target === this) closeItemModal();
        });

        // Image upload preview
        $(document).on('click', '#image-preview', function (e) {
            e.preventDefault();
            $('#item-image').trigger('click');
        });

        // Prevent click loop if input is inside the trigger box
        $('#item-image').on('click', function(e) {
            e.stopPropagation();
        });

        $(document).on('change', '#item-image', function () {
            const file = this.files[0];
            if (file) {
                selectedImage = file;
                const reader = new FileReader();
                reader.onload = function (e) {
                    $('#image-preview').html(`<img src="${e.target.result}" alt="Preview" style="width: 100%; height: 100%; object-fit: contain; border-radius: 12px;">`);
                };
                reader.readAsDataURL(file);
            }
        });

        // Save item form
        $('#item-form').on('submit', function (e) {
            e.preventDefault();
            saveItem();
        });

        // Add category modal handlers
        $('#btn-add-category').on('click', function () {
            $('#cat-name-en').val('');
            $('#cat-name-ar').val('');
            $('#category-modal').fadeIn(200);
        });

        $('#cat-modal-close, #btn-cancel-cat').on('click', function () {
            $('#category-modal').fadeOut(200);
        });

        $('#category-modal').on('click', function (e) {
            if (e.target === this) $('#category-modal').fadeOut(200);
        });

        $('#category-form').on('submit', function (e) {
            e.preventDefault();
            const $btn = $('#btn-save-cat');
            VENYO_UI.setLoading($btn, true);

            const data = {
                name_en: $('#cat-name-en').val(),
                name_ar: $('#cat-name-ar').val()
            };

            VENYO_API.post('/restaurant/menu/categories', data, true)
                .done(function (response) {
                    if (response.success) {
                        VENYO_UI.showToast('Category created!', 'success');
                        $('#category-modal').fadeOut(200);
                        loadCategories().done(() => loadMenuItems());
                    }
                })
                .fail(function (xhr) {
                    VENYO_UI.showToast(xhr.responseJSON?.message || 'Failed to create category', 'danger');
                })
                .always(() => VENYO_UI.setLoading($btn, false));
        });

        // Delete category
        $(document).on('click', '.btn-delete-category', function () {
            const id = $(this).data('id');
            confirmDelete('Category', `/restaurant/menu/categories/${id}`);
        });

        // Delete item
        $(document).on('click', '.btn-delete-item', function () {
            const id = $(this).data('id');
            confirmDelete('Item', `/restaurant/menu/items/${id}`);
        });

        // Edit item
        $(document).on('click', '.btn-edit-item', function () {
            const item = $(this).data('item');
            openItemModal(item);
        });

        // Toggle availability
        $(document).on('change', '.toggle-availability', function () {
            const id = $(this).data('id');
            const isAvailable = $(this).is(':checked');

            VENYO_API.post(`/restaurant/menu/items/${id}`, { is_available: isAvailable }, true)
                .done(function () {
                    VENYO_UI.showToast(isAvailable ? 'Item visible' : 'Item hidden', 'success');
                })
                .fail(function () {
                    VENYO_UI.showToast('Failed to update', 'danger');
                });
        });
    }

    /**
     * Open item modal (add or edit)
     */
    function openItemModal(item = null) {
        selectedImage = null;
        $('#item-form')[0].reset();
        
        // Reset preview to default state
        $('#image-preview').html(`
            <i class="fa fa-cloud-upload"></i>
            <span>Select Product Image</span>
            <small>Recommended: 800x800px (JPG/PNG)</small>
        `);

        if (item) {
            $('#modal-title').text('Edit Menu Item');
            $('#item-id').val(item.id);
            $('#item-category').val(item.menu_category_id || item.category?.id);
            $('#item-price').val(item.price);
            $('#item-name-en').val(item.name_en);
            $('#item-name-ar').val(item.name_ar || '');
            $('#item-desc-en').val(item.description_en || '');
            $('#item-desc-ar').val(item.description_ar || '');
            if (item.image_url) {
                $('#image-preview').html(`<img src="${item.image_url}" alt="Preview" style="width: 100%; height: 100%; object-fit: cover;">`);
            }
        } else {
            $('#modal-title').text('Add Menu Item');
            $('#item-id').val('');
        }

        $('#item-modal').fadeIn(200);
    }

    /**
     * Close item modal
     */
    function closeItemModal() {
        $('#item-modal').fadeOut(200);
    }

    /**
     * Save item (create or update)
     */
    function saveItem() {
        const itemId = $('#item-id').val();
        const $btn = $('#btn-save-item');
        VENYO_UI.setLoading($btn, true);

        const formData = new FormData();
        formData.append('menu_category_id', $('#item-category').val());
        formData.append('name_en', $('#item-name-en').val());
        formData.append('name_ar', $('#item-name-ar').val());
        formData.append('description_en', $('#item-desc-en').val());
        formData.append('description_ar', $('#item-desc-ar').val());
        formData.append('price', $('#item-price').val());
        formData.append('is_available', 1);

        if (selectedImage) {
            formData.append('image', selectedImage);
        }

        const url = itemId 
            ? `/restaurant/menu/items/${itemId}`
            : '/restaurant/menu/items';
        
        const method = itemId ? 'POST' : 'POST';
        if (itemId) {
            formData.append('_method', 'POST');
        }

        const apiBase = window.VENYO_CONFIG?.API_BASE_URL || 'https://venyo.site/api/v1';
        const tokenKey = window.VENYO_CONFIG?.STORAGE_KEYS?.OWNER_TOKEN || 'venyo_owner_token';

        $.ajax({
            url: apiBase + url,
            method: method,
            data: formData,
            processData: false,
            contentType: false,
            headers: {
                'Authorization': 'Bearer ' + localStorage.getItem(tokenKey)
            }
        })
        .done(function (response) {
            if (response.success) {
                VENYO_UI.showToast(itemId ? 'Item updated!' : 'Item added!', 'success');
                
                if (!itemId) {
                    // For new items, reset form and keep modal open for next item
                    openItemModal(); 
                } else {
                    // For edits, close the modal
                    closeItemModal();
                }
                
                loadMenuItems();
            }
        })
        .fail(function (xhr) {
            VENYO_UI.showToast(xhr.responseJSON?.message || 'Failed to save item', 'danger');
        })
        .always(() => VENYO_UI.setLoading($btn, false));
    }

    /**
     * Confirm and execute delete
     */
    function confirmDelete(type, url) {
        Swal.fire({
            title: `Delete ${type}?`,
            text: 'This action cannot be undone.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            confirmButtonText: 'Delete',
            customClass: { popup: 'venyo-premium-modal' }
        }).then((result) => {
            if (result.isConfirmed) {
                VENYO_API.delete(url, {}, true)
                    .done(function () {
                        VENYO_UI.showToast(`${type} deleted`, 'success');
                        loadCategories();
                        loadMenuItems();
                    })
                    .fail(function (xhr) {
                        VENYO_UI.showToast(xhr.responseJSON?.message || 'Delete failed', 'danger');
                    });
            }
        });
    }

    /**
     * Sidebar toggle
     */
    function initSidebarToggle() {
        $('#sidebar-toggle').on('click', function () {
            $('#sidebar').toggleClass('open');
        });
    }
});
