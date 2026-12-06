/**
 * AdvancedSelect — searchable custom dropdown for Venyo customer filters.
 * Vanilla JS, no framework. Escape / outside-click close. Mobile-friendly panel.
 */
(function (global) {
    'use strict';

    var openInstance = null;
    var docBound = false;

    function esc(str) {
        var d = document.createElement('div');
        d.textContent = str == null ? '' : String(str);
        return d.innerHTML;
    }

    function AdvancedSelect(opts) {
        opts = opts || {};
        this.mountEl = typeof opts.mount === 'string'
            ? document.querySelector(opts.mount)
            : opts.mount;
        if (!this.mountEl) {
            throw new Error('AdvancedSelect: mount element not found');
        }

        this.placeholder = opts.placeholder || 'Select';
        this.searchable = opts.searchable !== false;
        this.clearLabel = opts.clearLabel || 'Clear';
        this.options = opts.options || [];
        this.value = opts.value != null && opts.value !== '' ? String(opts.value) : '';
        this.onChange = typeof opts.onChange === 'function' ? opts.onChange : function () {};
        this.disabled = !!opts.disabled;
        this._open = false;
        this._search = '';
        this._uid = 'adv-' + Math.random().toString(36).slice(2, 9);

        this._build();
        this._ensureDocListeners();
    }

    AdvancedSelect.create = function (opts) {
        return new AdvancedSelect(opts);
    };

    AdvancedSelect.closeAll = function () {
        if (openInstance) openInstance.close();
    };

    AdvancedSelect.prototype._ensureDocListeners = function () {
        if (docBound) return;
        docBound = true;

        document.addEventListener('mousedown', function (e) {
            if (!openInstance) return;
            if (openInstance.root.contains(e.target)) return;
            openInstance.close();
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' || e.keyCode === 27) {
                AdvancedSelect.closeAll();
            }
        });
    };

    AdvancedSelect.prototype._build = function () {
        var wrap = document.createElement('div');
        wrap.className = 'adv-select' + (this.disabled ? ' is-disabled' : '');
        wrap.setAttribute('data-adv-id', this._uid);

        wrap.innerHTML =
            '<button type="button" class="adv-select-trigger" aria-haspopup="listbox" aria-expanded="false">' +
            '  <span class="adv-select-label"></span>' +
            '  <i class="fa fa-chevron-down adv-select-caret" aria-hidden="true"></i>' +
            '</button>' +
            '<div class="adv-select-panel" role="listbox" hidden>' +
            (this.searchable
                ? '<div class="adv-select-search-wrap">' +
                  '  <i class="fa fa-search" aria-hidden="true"></i>' +
                  '  <input type="text" class="adv-select-search" placeholder="Search…" autocomplete="off" />' +
                  '</div>'
                : '') +
            '  <div class="adv-select-options"></div>' +
            '</div>';

        this.mountEl.innerHTML = '';
        this.mountEl.appendChild(wrap);
        this.root = wrap;
        this.trigger = wrap.querySelector('.adv-select-trigger');
        this.labelEl = wrap.querySelector('.adv-select-label');
        this.panel = wrap.querySelector('.adv-select-panel');
        this.optionsEl = wrap.querySelector('.adv-select-options');
        this.searchInput = wrap.querySelector('.adv-select-search');

        var self = this;
        this.trigger.addEventListener('click', function (e) {
            e.preventDefault();
            if (self.disabled) return;
            if (self._open) self.close();
            else self.open();
        });

        if (this.searchInput) {
            this.searchInput.addEventListener('input', function () {
                self._search = self.searchInput.value || '';
                self._renderOptions();
            });
            this.searchInput.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' || e.keyCode === 27) {
                    e.stopPropagation();
                    self.close();
                }
            });
        }

        this._syncLabel();
        this._renderOptions();
    };

    AdvancedSelect.prototype._selectedOption = function () {
        if (this.value === '' || this.value == null) return null;
        for (var i = 0; i < this.options.length; i++) {
            if (String(this.options[i].value) === String(this.value)) {
                return this.options[i];
            }
        }
        return null;
    };

    AdvancedSelect.prototype._syncLabel = function () {
        var sel = this._selectedOption();
        if (sel) {
            this.labelEl.textContent = sel.label;
            this.root.classList.add('has-value');
        } else {
            this.labelEl.textContent = this.placeholder;
            this.root.classList.remove('has-value');
        }
    };

    AdvancedSelect.prototype._filtered = function () {
        var q = (this._search || '').trim().toLowerCase();
        if (!q) return this.options.slice();
        return this.options.filter(function (o) {
            return String(o.label).toLowerCase().indexOf(q) !== -1;
        });
    };

    AdvancedSelect.prototype._renderOptions = function () {
        var self = this;
        var html = '';

        html +=
            '<button type="button" class="adv-select-option adv-select-clear' +
            (this.value === '' ? ' is-selected' : '') +
            '" data-value="" role="option">' +
            '<span>' + esc(this.clearLabel) + '</span>' +
            (this.value === '' ? '<i class="fa fa-check" aria-hidden="true"></i>' : '') +
            '</button>';

        var list = this._filtered();
        if (!list.length) {
            html += '<div class="adv-select-empty">No matches</div>';
        } else {
            list.forEach(function (o) {
                var selected = String(o.value) === String(self.value);
                html +=
                    '<button type="button" class="adv-select-option' +
                    (selected ? ' is-selected' : '') +
                    '" data-value="' + esc(o.value) + '" role="option">' +
                    '<span>' + esc(o.label) + '</span>' +
                    (selected ? '<i class="fa fa-check" aria-hidden="true"></i>' : '') +
                    '</button>';
            });
        }

        this.optionsEl.innerHTML = html;

        var buttons = this.optionsEl.querySelectorAll('.adv-select-option');
        for (var i = 0; i < buttons.length; i++) {
            buttons[i].addEventListener('click', function (e) {
                e.preventDefault();
                var val = this.getAttribute('data-value');
                self.setValue(val, true);
                self.close();
            });
        }
    };

    AdvancedSelect.prototype.open = function () {
        if (this.disabled || this._open) return;
        if (openInstance && openInstance !== this) openInstance.close();

        this._open = true;
        openInstance = this;
        this.root.classList.add('is-open');
        this.panel.hidden = false;
        this.trigger.setAttribute('aria-expanded', 'true');
        this._search = '';
        if (this.searchInput) {
            this.searchInput.value = '';
            this._renderOptions();
            setTimeout(function () {
                if (openInstance && openInstance.searchInput) {
                    openInstance.searchInput.focus();
                }
            }, 0);
        } else {
            this._renderOptions();
        }
    };

    AdvancedSelect.prototype.close = function () {
        if (!this._open) return;
        this._open = false;
        if (openInstance === this) openInstance = null;
        this.root.classList.remove('is-open');
        this.panel.hidden = true;
        this.trigger.setAttribute('aria-expanded', 'false');
    };

    AdvancedSelect.prototype.setOptions = function (options, keepValue) {
        this.options = options || [];
        if (!keepValue) {
            var still = this._selectedOption();
            if (!still) this.value = '';
        }
        this._syncLabel();
        if (this._open) this._renderOptions();
    };

    AdvancedSelect.prototype.setValue = function (value, fireChange) {
        var next = value != null && value !== '' ? String(value) : '';
        var prev = this.value;
        this.value = next;
        this._syncLabel();
        if (this._open) this._renderOptions();
        if (fireChange && prev !== next) {
            this.onChange(this.value, this._selectedOption());
        }
    };

    AdvancedSelect.prototype.getValue = function () {
        return this.value;
    };

    AdvancedSelect.prototype.getSelectedOption = function () {
        return this._selectedOption();
    };

    AdvancedSelect.prototype.setDisabled = function (disabled) {
        this.disabled = !!disabled;
        this.root.classList.toggle('is-disabled', this.disabled);
        this.trigger.disabled = this.disabled;
        if (this.disabled) this.close();
    };

    AdvancedSelect.prototype.destroy = function () {
        this.close();
        if (this.root && this.root.parentNode) {
            this.root.parentNode.removeChild(this.root);
        }
    };

    global.AdvancedSelect = AdvancedSelect;
})(typeof window !== 'undefined' ? window : this);
