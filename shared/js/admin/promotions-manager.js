/**
 * Venyo Promotions Manager
 * Handles Templates and Subscriptions for the Admin Panel
 */
const PromotionsManager = {
    templatesTable: null,
    subsTable: null,

    init: function() {
        if (!ADMIN_AUTH.requireAuth()) return;
        ADMIN_UI.setActiveNav('promotions.html');

        this.initEventListeners();
        this.initTemplatesTable();
        this.initSubsTable();
        this.initEventListeners();
        
        // Initial stats load
        setTimeout(() => this.updateStats(), 1000);
    },

    initTemplatesTable: function() {
        this.templatesTable = ADMIN_UI.initDataTable('#templates-table', {
            ajax: {
                url: ADMIN_CONFIG.API_BASE_URL + '/promotion-templates',
                headers: { 'Authorization': 'Bearer ' + localStorage.getItem(ADMIN_CONFIG.STORAGE_KEYS.TOKEN) },
                dataSrc: json => json.data || []
            },
            columns: [
                {
                    data: null,
                    render: d => `
                        <div class="entity-cell">
                            <div class="entity-info">
                                <div class="name">${d.name_en}</div>
                                <div class="sub">${d.name_ar}</div>
                            </div>
                        </div>
                    `
                },
                {
                    // Release C2 (B174): Premier (home carousel, first in search), Promoted (second), Featured (third).
                    data: 'level',
                    render: d => {
                        const lv = d || 'featured';
                        const styles = {
                            premier: 'background:linear-gradient(135deg,#B8922A 0%,#F3DE8A 45%,#C9A227 62%,#EED58A 100%);color:#1D1428;',
                            promoted: 'background:#642097;color:#fff;',
                            featured: 'background:#fff;color:#5B1D8C;border:1px solid #5B1D8C;'
                        };
                        const names = { premier: 'Premier', promoted: 'Promoted', featured: 'Featured' };
                        const where = { premier: 'Home carousel, 1st in search', promoted: '2nd in search', featured: '3rd in search' };
                        return `<span style="padding:3px 10px;border-radius:999px;font-size:12px;font-weight:800;${styles[lv] || ''}">${names[lv] || lv}</span><div class="text-muted" style="font-size:12px;margin-top:4px;">${where[lv] || ''}</div>`;
                    }
                },
                { 
                    data: 'price_per_day', 
                    render: d => `<span class="fw-bold text-primary">${ADMIN_UI.formatCurrency(d)}</span> / day` 
                },
                {
                    data: 'active_subscriptions',
                    render: (d, t, row) => `
                        <div class="d-flex flex-column">
                            <span class="badge badge-info mb-1">${d || 0} Active</span>
                            <small class="text-muted">${row.total_subscriptions || 0} Total</small>
                        </div>
                    `
                },
                {
                    data: 'is_active',
                    render: d => d 
                        ? '<span class="badge badge-success"><i class="fa fa-check-circle me-1"></i> Active</span>' 
                        : '<span class="badge badge-secondary">Offline</span>'
                },
                {
                    data: null,
                    orderable: false,
                    className: 'text-end',
                    render: d => `
                        <div class="action-btns">
                            <button class="action-btn edit btn-edit-template" data-id="${d.id}" title="Edit">
                                <i class="fa fa-edit"></i>
                            </button>
                            <button class="action-btn delete btn-delete-template" data-id="${d.id}" title="Delete">
                                <i class="fa fa-trash"></i>
                            </button>
                        </div>
                    `
                }
            ]
        });
    },

    initSubsTable: function() {
        this.subsTable = ADMIN_UI.initDataTable('#subs-table', {
            ajax: {
                url: ADMIN_CONFIG.API_BASE_URL + '/promotions',
                headers: { 'Authorization': 'Bearer ' + localStorage.getItem(ADMIN_CONFIG.STORAGE_KEYS.TOKEN) },
                dataSrc: json => json.data || []
            },
            order: [[2, 'desc']], // Default sort by start date
            columns: [
                {
                    data: 'restaurant',
                    render: d => d ? `
                        <div class="entity-cell">
                            <div class="entity-info">
                                <div class="name">${d.name_en}</div>
                                <div class="sub">ID: #${d.id}</div>
                            </div>
                        </div>
                    ` : '<span class="text-muted">N/A</span>'
                },
                {
                    data: 'template',
                    render: (d, t, row) => {
                        const name = d ? `<span class="badge badge-info">${d.name_en}</span>` : '<span class="badge badge-secondary">Manual</span>';
                        let invoiceInfo = '<div class="mt-1 opacity-50 small">No Invoice</div>';
                        
                        if (row.invoice) {
                            const invStatus = ADMIN_UI.statusBadge(row.invoice.status);
                            invoiceInfo = `
                                <div class="mt-1 d-flex align-items-center gap-2">
                                    <small class="text-muted"><i class="fa fa-file-invoice"></i> #${row.invoice.invoice_number}</small>
                                    ${invStatus}
                                </div>
                            `;
                        }
                        return `<div>${name}${invoiceInfo}</div>`;
                    }
                },
                { 
                    data: 'start_date', 
                    render: d => `
                        <div class="d-flex flex-column">
                            <span>${ADMIN_UI.formatDate(d)}</span>
                            <small class="text-muted">Starts</small>
                        </div>
                    ` 
                },
                { 
                    data: 'end_date', 
                    render: d => `
                        <div class="d-flex flex-column">
                            <span>${ADMIN_UI.formatDate(d)}</span>
                            <small class="text-muted">Ends</small>
                        </div>
                    ` 
                },
                {
                    data: 'total_price',
                    render: d => `<div class="fw-bold">${ADMIN_UI.formatCurrency(d)}</div>`
                },
                { 
                    data: 'status', 
                    render: d => d === 'pending' ? ADMIN_UI.statusBadge('scheduled') : ADMIN_UI.statusBadge(d) 
                },
                {
                    data: null,
                    orderable: false,
                    className: 'text-end',
                    render: d => {
                        let btns = '';
                        if (d.status === 'pending_payment') {
                            btns = `
                                <button class="action-btn toggle btn-approve-promo" data-id="${d.id}" title="Approve Payment">
                                    <i class="fa fa-check"></i>
                                </button>
                                <button class="action-btn delete btn-reject-promo" data-id="${d.id}" title="Reject">
                                    <i class="fa fa-ban"></i>
                                </button>
                            `;
                        } else if (d.status === 'active' || d.status === 'pending') {
                            btns = `
                                <button class="action-btn delete btn-suspend-sub" data-id="${d.id}" title="Suspend">
                                    <i class="fa fa-pause"></i>
                                </button>
                            `;
                        } else if (d.status === 'suspended' || d.status === 'rejected' || d.status === 'canceled') {
                            btns = `
                                <button class="action-btn toggle btn-reactivate-promo" data-id="${d.id}" title="Resume / Reactivate">
                                    <i class="fa fa-play"></i>
                                </button>
                            `;
                        }
                        return `<div class="action-btns">${btns}</div>`;
                    }
                }
            ],
            drawCallback: () => {
                if (this.subsTable) {
                    this.updateStats();
                }
            }
        });

        // Trigger stats once after initial load completes
        this.subsTable.one('draw', () => this.updateStats());
    },

    initEventListeners: function() {
        const self = this;

        // Tabs
        $('.promo-tab-btn').on('click', function() {
            const tab = $(this).data('tab');
            $('.promo-tab-btn').removeClass('active');
            $(this).addClass('active');
            $('.tab-content').removeClass('active');
            $('#' + tab).addClass('active');
            $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
        });

        // Template Actions
        $('#btn-create-template').off('click').on('click', () => this.showTemplateForm());
        $(document).off('click', '.btn-edit-template').on('click', '.btn-edit-template', function() {
            const row = self.templatesTable.row($(this).parents('tr'));
            self.showTemplateForm(row.data());
        });
        $(document).on('click', '.btn-delete-template', function() {
            self.deleteTemplate($(this).data('id'));
        });

        // Subscription Actions
        $(document).on('click', '.btn-approve-promo', function() {
            const rowData = self.subsTable.row($(this).parents('tr')).data();
            self.approvePromotion(rowData);
        });
        $(document).on('click', '.btn-reject-promo', function() {
            const rowData = self.subsTable.row($(this).parents('tr')).data();
            self.rejectPromotion(rowData);
        });
        $(document).on('click', '.btn-suspend-sub', function() {
            self.suspendSubscription($(this).data('id'));
        });
        $(document).on('click', '.btn-reactivate-promo', function() {
            self.reactivatePromotion($(this).data('id'));
        });

        // Filter by Status
        $('#filter-status').on('change', function() {
            const status = $(this).val();
            if (status) {
                self.subsTable.column(5).search(status).draw();
            } else {
                self.subsTable.column(5).search('').draw();
            }
        });

        // Refresh Button
        $('#btn-refresh-subs').on('click', function() {
            $(this).find('i').addClass('fa-spin');
            self.subsTable.ajax.reload(() => {
                $(this).find('i').removeClass('fa-spin');
                ADMIN_UI.showToast('Data refreshed', 'success');
            });
        });
    },

    updateStats: function() {
        if (!this.subsTable) return;
        const data = this.subsTable.ajax.json();
        if (!data) return;

        const active = data.data?.filter(p => p.status === 'active').length || 0;
        const pending = data.data?.filter(p => p.status === 'pending' || p.status === 'pending_payment').length || 0;
        const revenue = data.data?.filter(p => p.status === 'active' || p.status === 'completed' || p.status === 'expired')
            .reduce((sum, p) => sum + parseFloat(p.total_price || 0), 0);
        
        // Also include revenue from suspended ones if they were paid
        const suspendedPaidRevenue = data.data?.filter(p => p.status === 'suspended' && p.total_price > 0)
            .reduce((sum, p) => sum + parseFloat(p.total_price || 0), 0) || 0;
        
        const totalRevenue = revenue + suspendedPaidRevenue;

        $('#active-promo-count').text(active);
        $('#pending-promo-count').text(pending);
        $('#total-promo-revenue').text(ADMIN_UI.formatCurrency(totalRevenue || 0));
    },

    showTemplateForm: function(item = null) {
        const self = this;
        Swal.fire({
            title: item ? 'Edit Promotion Template' : 'Create New Template',
            html: `
                <div class="admin-swal-body">
                    <div class="form-section-title">Identity</div>
                    <div class="admin-form-group">
                        <label>Template Name (EN)</label>
                        <input id="t-name-en" class="admin-form-control" placeholder="e.g. Weekend Special" value="${item?.name_en || ''}">
                    </div>
                    <div class="admin-form-group">
                        <label>Template Name (AR)</label>
                        <input id="t-name-ar" class="admin-form-control text-end" dir="rtl" placeholder="e.g. عرض عطلة نهاية الأسبوع" value="${item?.name_ar || ''}">
                    </div>

                    <div class="form-section-title">Pricing & Rules</div>
                    <div class="admin-form-group">
                        <label>Level (sets the mark on the card and the place in search)</label>
                        <select id="t-level" class="admin-form-control">
                            <option value="premier" ${item?.level === 'premier' ? 'selected' : ''}>Premier: home page carousel and first in search</option>
                            <option value="promoted" ${item?.level === 'promoted' ? 'selected' : ''}>Promoted: second in search</option>
                            <option value="featured" ${(!item || !item.level || item.level === 'featured') ? 'selected' : ''}>Featured: third in search</option>
                        </select>
                    </div>
                    <div class="admin-form-group">
                        <label>Price Per Day (EGP)</label>
                        <input id="t-price" type="number" step="0.01" class="admin-form-control" placeholder="0.00" value="${item?.price_per_day || ''}">
                    </div>

                    <div class="form-section-title">Marketing Copy</div>
                    <div class="admin-form-group mb-0">
                        <label>Package Description</label>
                        <textarea id="t-desc" class="admin-form-control" rows="4" placeholder="Describe the benefits of this package...">${item?.description_en || ''}</textarea>
                    </div>
                </div>
            `,
            showCancelButton: true,
            confirmButtonText: item ? 'Save Changes' : 'Launch Template',
            customClass: {
                popup: 'admin-swal-popup admin-swal-show',
                header: 'admin-swal-header',
                title: 'admin-swal-title',
                confirmButton: 'admin-swal-btn admin-swal-confirm',
                cancelButton: 'admin-swal-btn admin-swal-cancel',
                actions: 'admin-swal-footer',
                htmlContainer: 'p-0'
            },
            buttonsStyling: false,
            width: '520px',
            preConfirm: () => {
                const name_en = $('#t-name-en').val();
                const price = $('#t-price').val();
                if (!name_en || !price) return Swal.showValidationMessage('Name and Price are required');
                return {
                    name_en: name_en,
                    name_ar: $('#t-name-ar').val(),
                    price_per_day: parseFloat(price),
                    level: $('#t-level').val(),
                    description_en: $('#t-desc').val(),
                    is_active: true
                };
            }
        }).then(result => {
            if (result.isConfirmed) {
                const req = item 
                    ? ADMIN_API.put(`/promotion-templates/${item.id}`, result.value)
                    : ADMIN_API.post('/promotion-templates', result.value);
                
                req.done(() => {
                    ADMIN_UI.showToast('Template saved!', 'success');
                    self.templatesTable.ajax.reload();
                }).fail(err => {
                    ADMIN_UI.showToast(err.responseJSON?.message || 'Action failed', 'danger');
                });
            }
        });
    },

    deleteTemplate: function(id) {
        ADMIN_UI.confirm('Delete Template', 'Are you sure? This will not affect existing subscriptions.')
            .then(res => {
                if (res.isConfirmed) {
                    ADMIN_API.delete(`/promotion-templates/${id}`).done(() => {
                        ADMIN_UI.showToast('Template removed', 'success');
                        this.templatesTable.ajax.reload();
                    }).fail(err => {
                        ADMIN_UI.showToast(err.responseJSON?.message || 'Action failed', 'danger');
                    });
                }
            });
    },

    approvePromotion: function(row) {
        const invoiceId = row.invoice?.id;
        if (!invoiceId) {
            ADMIN_UI.showToast('No linked invoice found', 'warning');
            return;
        }

        ADMIN_UI.confirm('Activate Promotion', 'Confirm that you have received payment for this campaign.')
            .then(res => {
                if (res.isConfirmed) {
                    Swal.fire({
                        title: 'Activating...',
                        html: '<div class="spinner-border text-primary" role="status"></div>',
                        allowOutsideClick: false,
                        showConfirmButton: false,
                        customClass: { popup: 'admin-swal-popup' }
                    });
                    
                    ADMIN_API.post(`/invoices/${invoiceId}/approve`).done(() => {
                        ADMIN_UI.showToast('Promotion Activated!', 'success');
                        this.subsTable.ajax.reload();
                        this.templatesTable.ajax.reload();
                        Swal.close();
                    }).fail(err => {
                        ADMIN_UI.showToast(err.responseJSON?.message || 'Approval failed', 'danger');
                        Swal.close();
                    });
                }
            });
    },

    rejectPromotion: function(row) {
        const invoiceId = row.invoice?.id;
        if (!invoiceId) return;

        Swal.fire({
            title: 'Reject Campaign',
            html: `
                <div class="admin-swal-body">
                    <p class="text-muted mb-4" style="line-height: 1.5; font-size: 0.95rem;">Please provide a professional reason for rejecting this campaign. This will be sent directly to the restaurant owner.</p>
                    <div class="admin-form-group mb-0">
                        <label>Rejection Reason</label>
                        <textarea id="swal-reject-reason" class="admin-form-control" rows="4" placeholder="e.g. Insufficient payment details / Date conflict..."></textarea>
                    </div>
                </div>
            `,
            showCancelButton: true,
            confirmButtonText: 'Confirm Rejection',
            customClass: {
                popup: 'admin-swal-popup admin-swal-show',
                header: 'admin-swal-header bg-danger',
                title: 'admin-swal-title',
                confirmButton: 'admin-swal-btn btn-danger',
                cancelButton: 'admin-swal-btn admin-swal-cancel',
                actions: 'admin-swal-footer',
                htmlContainer: 'p-0'
            },
            buttonsStyling: false,
            width: '480px',
            preConfirm: () => {
                const reason = $('#swal-reject-reason').val();
                if (!reason) return Swal.showValidationMessage('Reason is required');
                return reason;
            }
        }).then(res => {
            if (res.isConfirmed) {
                Swal.fire({
                    title: 'Processing...',
                    html: '<div class="spinner-border text-danger" role="status"></div>',
                    allowOutsideClick: false,
                    showConfirmButton: false,
                    customClass: { popup: 'admin-swal-popup' }
                });

                ADMIN_API.post(`/invoices/${invoiceId}/reject`, { reason: res.value }).done(() => {
                    ADMIN_UI.showToast('Promotion Rejected', 'info');
                    this.subsTable.ajax.reload();
                    Swal.close();
                }).fail(err => {
                    ADMIN_UI.showToast(err.responseJSON?.message || 'Rejection failed', 'danger');
                    Swal.close();
                });
            }
        });
    },

    suspendSubscription: function(id) {
        ADMIN_UI.confirm('Suspend Promotion', 'This will hide the promotion immediately without deleting the record.')
            .then(res => {
                if (res.isConfirmed) {
                    ADMIN_API.put(`/promotions/${id}`, { status: 'suspended' }).done(() => {
                        ADMIN_UI.showToast('Promotion suspended', 'info');
                        this.subsTable.ajax.reload();
                    }).fail(err => {
                        ADMIN_UI.showToast(err.responseJSON?.message || 'Suspension failed', 'danger');
                    });
                }
            });
    },

    reactivatePromotion: function(id) {
        ADMIN_UI.confirm('Reactivate Promotion', 'This will restore the promotion based on its original dates.')
            .then(res => {
                if (res.isConfirmed) {
                    ADMIN_API.post(`/promotions/${id}/reactivate`).done(response => {
                        ADMIN_UI.showToast('Promotion Restored!', 'success');
                        this.subsTable.ajax.reload();
                    }).fail(err => {
                        ADMIN_UI.showToast(err.responseJSON?.message || 'Reactivation failed', 'danger');
                    });
                }
            });
    }
};

$(document).ready(() => PromotionsManager.init());
