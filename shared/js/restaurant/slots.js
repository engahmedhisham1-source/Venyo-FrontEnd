/**
 * Venyo Restaurant Time Slots Management
 * Handles date-specific slot management and automated template generation
 */

$(document).ready(function () {
    REST_AUTH.checkAccess();

    // Default current date to today
    let selectedDate = new Date().toISOString().split('T')[0];

    // Initialize
    initDatePicker();
    loadSlots();
    initEventHandlers();
    initSidebarToggle();

    /**
     * Initialize Date Picker
     */
    function initDatePicker() {
        const $picker = $('#slot-date-picker');
        $picker.val(selectedDate);
        
        // Set min date to today for better UX (can manage future slots)
        $picker.attr('min', selectedDate);
        
        $picker.on('change', function() {
            selectedDate = $(this).val();
            updateDisplayDate();
            loadSlots();
        });

        updateDisplayDate();
    }

    function updateDisplayDate() {
        const date = new Date(selectedDate);
        const options = { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' };
        $('#current-display-date').text(date.toLocaleDateString(undefined, options));
    }

    /**
     * Load time slots for the selected date
     */
    function loadSlots() {
        const $grid = $('#slots-grid');
        $grid.html('<div class="loading-state"><i class="fa fa-spinner fa-spin"></i> Loading slots for ' + selectedDate + '...</div>');
        
        VENYO_API.get('/restaurant/slots', { date: selectedDate }, true)
            .done(function (response) {
                if (response.success) {
                    $('#template-slots-count').text(response.data.slots.length);
                    if (response.data.capacity && document.activeElement !== document.getElementById('slot-capacity-input')) {
                        $('#slot-capacity-input').val(response.data.capacity);
                    }
                    renderSlotsGrid(response.data.slots);
                }
            })
            .fail(function () {
                $grid.html('<div class="empty-state">Failed to load slots</div>');
            });
    }

    /**
     * Render slots in a premium grid
     */
    function renderSlotsGrid(slots) {
        const $grid = $('#slots-grid');
        $grid.empty();

        if (!slots || slots.length === 0) {
            $grid.append(`
                <div class="empty-state w-100 py-5 wow fadeIn">
                    <i class="fa fa-clock-o fa-3x mb-3" style="color: var(--venyo-gold)"></i>
                    <h4 style="color: var(--venyo-purple); font-weight: 800;">No time slots available</h4>
                    <p>It seems no template slots are generated yet. Use the button above to generate them based on your opening hours.</p>
                </div>
            `);
            return;
        }

        // Release B: each slot has three choices for the selected date, and its own number of bookings.
        const accessText = { open: 'Open to everyone', closed: 'Closed', regulars: 'Regulars & VIP only' };
        const capacityOptions = (slot) => {
            let html = `<option value="" ${slot.own_capacity ? '' : 'selected'}>Restaurant number</option>`;
            for (let n = 1; n <= 20; n++) {
                html += `<option value="${n}" ${slot.own_capacity === n ? 'selected' : ''}>${n}</option>`;
            }
            return html;
        };

        const slotsHtml = slots.map((slot, index) => {
            const access = slot.access || (slot.is_active ? 'open' : 'closed');
            return `
            <div class="slot-card-premium ${access === 'closed' ? 'disabled' : ''} wow fadeInUp" data-wow-delay="${index * 0.05}s" data-id="${slot.id}">
                <div class="slot-header">
                    <div class="slot-time-box">
                        <span class="label">Time Slot</span>
                        <span class="time">${formatTime(slot.start_time)}</span>
                    </div>
                    <div class="slot-status-badge ${access === 'closed' ? 'disabled' : 'active'}" ${access === 'regulars' ? 'style="background:rgba(212,175,55,.2);color:#8a6410;"' : ''}>
                        ${access === 'open' ? 'Available' : (access === 'closed' ? 'Closed' : 'Regulars & VIP')}
                    </div>
                    ${slot.beyond_last_slot ? '<div class="slot-status-badge disabled" title="Later than one hour before closing: not offered to diners. Use Regenerate Template to remove it.">After last slot</div>' : ''}
                </div>

                <div class="slot-stats-row">
                    <div class="res-icon-circle">
                        <i class="fa fa-users"></i>
                    </div>
                    <div class="res-info">
                        <span class="res-count">${slot.reservation_count}/${slot.max_bookings || 3}</span>
                        <span class="res-label">${slot.is_full ? 'Full' : 'Reservations'}</span>
                    </div>
                </div>

                <div style="display:grid; gap:8px; margin-top:10px;">
                    <label style="font-size:11px; color:#8a7d8f; margin:0;">On this date
                        <select class="venyo-standard-input slot-access-select" data-id="${slot.id}" style="width:100%; padding:6px 8px; margin-top:3px;">
                            ${Object.keys(accessText).map(k => `<option value="${k}" ${access === k ? 'selected' : ''}>${accessText[k]}</option>`).join('')}
                        </select>
                    </label>
                    <label style="font-size:11px; color:#8a7d8f; margin:0;">Bookings for this slot (every day)
                        <select class="venyo-standard-input slot-capacity-select" data-id="${slot.id}" style="width:100%; padding:6px 8px; margin-top:3px;">
                            ${capacityOptions(slot)}
                        </select>
                    </label>
                    <div class="slot-deposit-toggle" style="display:flex; align-items:center; gap:8px;">
                        <label class="toggle-switch" style="margin:0;">
                            <input type="checkbox" class="slot-deposit-recurring" data-id="${slot.id}" ${slot.slot_table_deposit_required ? 'checked' : ''}>
                            <span class="toggle-slider"></span>
                        </label>
                        <span style="font-size:11px; color:#8a7d8f;">Table Deposit (every day)</span>
                    </div>
                    <div class="slot-deposit-toggle" style="display:flex; align-items:center; gap:8px;">
                        <label class="toggle-switch" style="margin:0;">
                            <input type="checkbox" class="slot-deposit-date" data-id="${slot.id}" ${slot.table_deposit_required ? 'checked' : ''}>
                            <span class="toggle-slider"></span>
                        </label>
                        <span style="font-size:11px; color:#8a7d8f;">Table Deposit (this date only)</span>
                    </div>
                </div>

                <div class="slot-footer-actions" style="justify-content:flex-end;">
                    <button class="action-btn-mini reject btn-delete-slot" data-id="${slot.id}" title="Delete Template Slot">
                        <i class="fa fa-trash-o"></i>
                    </button>
                </div>
            </div>`;
        }).join('');

        $grid.html(slotsHtml);
    }

    /**
     * Format time for display (e.g., 17:00:00 -> 17:00)
     */
    function formatTime(time) {
        if (!time) return '';
        // Return first 5 characters (HH:mm) for consistent 24h display as requested (e.g. 5pm -> 17)
        return time.substring(0, 5);
    }

    /**
     * Initialize event handlers
     */
    function initEventHandlers() {
        // Bookings per time slot (Release 3): each restaurant sets its own number
        $('#btn-save-capacity').on('click', function () {
            const $btn = $(this);
            const value = parseInt($('#slot-capacity-input').val(), 10);
            if (!value || value < 1 || value > 50) {
                VENYO_UI.showToast('Please enter a number between 1 and 50.', 'danger');
                return;
            }
            VENYO_UI.setLoading($btn, true);
            VENYO_API.put('/restaurant/slots/capacity', { capacity: value }, true)
                .done(function (response) {
                    if (response.success) {
                        VENYO_UI.showToast('Bookings per time slot updated to ' + value, 'success');
                        loadSlots();
                    }
                })
                .fail(function (xhr) {
                    VENYO_UI.showToast(xhr.responseJSON?.message || 'Failed to update.', 'danger');
                })
                .always(() => VENYO_UI.setLoading($btn, false));
        });

        // Regenerate Template Slots
        $('#btn-regenerate-slots').on('click', function () {
            Swal.fire({
                title: 'Regenerate Template?',
                text: 'This rebuilds your time slots from your opening hours and interval. Slots that are still in your hours stay as they are. Slots outside your new hours are removed from booking; if they already have reservations, those reservations are kept safely.',
                icon: 'info',
                showCancelButton: true,
                confirmButtonColor: '#5f2265',
                confirmButtonText: 'Regenerate Now',
                customClass: { popup: 'venyo-premium-modal' }
            }).then((result) => {
                if (result.isConfirmed) {
                    const $btn = $(this);
                    VENYO_UI.setLoading($btn, true);

                    VENYO_API.post('/restaurant/slots/regenerate', {}, true)
                        .done(function (response) {
                            if (response.success) {
                                VENYO_UI.showToast('Time slots regenerated successfully!', 'success');
                                loadSlots();
                            }
                        })
                        .fail(function (xhr) {
                            VENYO_UI.showToast(xhr.responseJSON?.message || 'Failed to regenerate slots. Check your profile settings.', 'danger');
                        })
                        .always(() => VENYO_UI.setLoading($btn, false));
                }
            });
        });

        // Release B: the three choices for the SELECTED date
        $(document).on('change', '.slot-access-select', function () {
            const slotId = $(this).data('id');
            const access = $(this).val();
            const names = { open: 'Open to everyone', closed: 'Closed', regulars: 'Regulars & VIP only' };

            VENYO_API.post('/restaurant/slots/toggle-availability', {
                slot_id: slotId,
                date: selectedDate,
                access: access
            }, true)
                .done(function () {
                    VENYO_UI.showToast(names[access] + ' on ' + selectedDate, 'success');
                    loadSlots();
                })
                .fail(function () {
                    VENYO_UI.showToast('Failed to update this slot', 'danger');
                    loadSlots();
                });
        });

        // Release B: one slot's own number of bookings (empty = the restaurant's number)
        $(document).on('change', '.slot-capacity-select', function () {
            const slotId = $(this).data('id');
            const value = $(this).val();

            VENYO_API.put('/restaurant/slots/' + slotId + '/capacity', { capacity: value === '' ? null : parseInt(value, 10) }, true)
                .done(function () {
                    VENYO_UI.showToast('Bookings for this slot saved', 'success');
                    loadSlots();
                })
                .fail(function (xhr) {
                    VENYO_UI.showToast((xhr.responseJSON && xhr.responseJSON.message) || 'Failed to save', 'danger');
                    loadSlots();
                });
        });

        // Release E2: table deposit required — every day (slot default, no date)
        // and for the selected date only (per-date exception override).
        $(document).on('change', '.slot-deposit-recurring, .slot-deposit-date', function () {
            const slotId = $(this).data('id');
            const required = $(this).is(':checked');
            const perDate = $(this).hasClass('slot-deposit-date');
            const payload = { slot_id: slotId, table_deposit_required: required };
            if (perDate) payload.date = selectedDate;

            VENYO_API.post('/restaurant/slots/table-deposit-required', payload, true)
                .done(function () {
                    VENYO_UI.showToast(perDate
                        ? ('Table deposit ' + (required ? 'required' : 'not required') + ' on ' + selectedDate)
                        : ('Table deposit ' + (required ? 'required every day for this slot' : 'not required any more for this slot')), 'success');
                    loadSlots();
                })
                .fail(function (xhr) {
                    VENYO_UI.showToast((xhr.responseJSON && xhr.responseJSON.message) || 'Failed to update the table deposit setting', 'danger');
                    loadSlots();
                });
        });

        $(document).on('click', '.btn-delete-slot', function () {
            const id = $(this).data('id');

            Swal.fire({
                title: 'Delete Template Slot?',
                text: 'This will remove this specific time from the global template. It will disappear for all dates.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#ff4757',
                confirmButtonText: 'Delete Template',
                cancelButtonText: 'Keep it',
                customClass: { popup: 'venyo-premium-modal' }
            }).then((result) => {
                if (result.isConfirmed) {
                    VENYO_API.delete(`/restaurant/slots/${id}`, {}, true)
                        .done(function (response) {
                            VENYO_UI.showToast((response && response.message) || 'Template slot removed', 'success');
                            loadSlots();
                        })
                        .fail(function () {
                            VENYO_UI.showToast('Failed to delete template slot', 'danger');
                        });
                }
            });
        });
    }

    /**
     * Sidebar toggle for mobile
     */
    function initSidebarToggle() {
        $('#sidebar-toggle').on('click', function () {
            $('#sidebar').toggleClass('open');
        });
    }
});
