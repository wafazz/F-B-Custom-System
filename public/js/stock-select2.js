/*
 * Star Coffee — select2 for native <select data-stock-select2> fields in Filament.
 *
 * Filament's native selects are plain <select> elements bound with wire:model,
 * so select2 can wrap them directly. Livewire re-renders option lists and can
 * morph the select (dropping select2's sibling container), so every change is
 * re-synced here: a MutationObserver re-runs enhance() on DOM changes.
 */
(function () {
    'use strict';

    var SELECTOR = 'select[data-stock-select2]';
    var BRIDGE_NS = 'stockSelect2Bridge';
    var signatures = new WeakMap();
    var scheduled = false;

    function jq() {
        return window.jQuery;
    }

    /** Options + disabled state; a change here means select2 must be rebuilt. */
    function signature(el) {
        var options = Array.prototype.map.call(el.options, function (o) {
            return o.value + '\u0001' + o.text + '\u0001' + (o.disabled ? 1 : 0);
        }).join('\u0002');

        return options + '|' + (el.disabled ? 1 : 0);
    }

    function hasContainer(el) {
        var next = el.nextElementSibling;

        return !!next && next.classList.contains('select2-container');
    }

    /** Render inside the Filament modal: its focus trap would block a dropdown on <body>. */
    function dropdownParent($el) {
        var modal = $el.closest('[data-fi-modal-id]');

        return modal.length ? modal : jq()(document.body);
    }

    function enhance(el) {
        // The browser cannot focus select2's hidden <select>, so its built-in
        // "required" check would block submit silently. Filament's server-side
        // rules still enforce the field, and Livewire re-adds the attribute on morph.
        el.removeAttribute('required');

        var $ = jq();
        var $el = $(el);
        var sig = signature(el);
        var instance = $el.data('select2');

        if (instance) {
            if (signatures.get(el) === sig && hasContainer(el)) {
                // Same options and still wrapped: only keep the shown value in step.
                var current = $el.val() || '';

                if (current !== el.value) {
                    $el.val(el.value).trigger('change.select2');
                }

                return;
            }

            $el.select2('destroy');
        }

        signatures.set(el, sig);

        $el.select2({
            width: '100%',
            minimumResultsForSearch: 0,
            dropdownParent: dropdownParent($el),
            dropdownCssClass: 'stock-select2-dropdown',
        });

        // select2 changes the <select> value, then fires select2:select.
        // Re-dispatch a native change so Livewire's wire:model listener sees it.
        // Native events do not re-trigger select2:* events, so this cannot loop.
        $el.off('.' + BRIDGE_NS).on(
            'select2:select.' + BRIDGE_NS + ' select2:clear.' + BRIDGE_NS,
            function () {
                el.dispatchEvent(new Event('change', { bubbles: true }));
            },
        );
    }

    function sync() {
        scheduled = false;

        if (!jq()) {
            return;
        }

        document.querySelectorAll(SELECTOR).forEach(function (el) {
            // One broken field must not stop the others from being enhanced.
            try {
                enhance(el);
            } catch (e) {
                if (window.console) {
                    console.error('stock-select2: could not enhance', el.id, e);
                }
            }
        });
    }

    function schedule() {
        if (scheduled) {
            return;
        }

        scheduled = true;
        window.requestAnimationFrame(sync);
    }

    function start() {
        // Livewire navigation can re-run body scripts; only observe the body once.
        if (window.stockSelect2Booted || !jq() || !jq().fn || !jq().fn.select2) {
            return;
        }

        window.stockSelect2Booted = true;
        sync();

        new MutationObserver(schedule).observe(document.body, {
            childList: true,
            subtree: true,
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
