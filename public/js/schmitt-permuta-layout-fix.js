(function (window, document, $) {
    'use strict';

    var FIELD_NAMES = [
        'permuta_tipo_bem',
        'permuta_descricao',
        'permuta_identificacao',
        'permuta_cartorio',
        'permuta_data_entrega',
        'permuta_situacao'
    ];

    function byName(name) {
        return document.querySelector('[name="' + name + '"]');
    }

    function closestField(el) {
        if (!el) return null;
        return el.closest('.form-group, [class*="col-"], .campo, .field, .schmitt-permuta-field');
    }

    function findCommonContainer(fields) {
        if (!fields.length) return null;
        var node = closestField(fields[0]) || fields[0].parentElement;
        while (node && node !== document.body) {
            var containsAll = fields.every(function (field) { return node.contains(field); });
            if (containsAll) return node;
            node = node.parentElement;
        }
        return null;
    }

    function normalizeBootstrapSelect(select) {
        if (!select) return;
        var wrapper = select.closest('.bootstrap-select');

        if (wrapper) {
            select.setAttribute('data-schmitt-original-select', '1');
            wrapper.style.width = '100%';
            wrapper.style.maxWidth = '100%';
        }

        /* Havendo wrappers duplicados para o mesmo select, preserva somente o funcional. */
        var field = closestField(select);
        if (field) {
            var wrappers = Array.prototype.slice.call(field.querySelectorAll('.bootstrap-select'));
            if (wrappers.length > 1) {
                var keep = wrapper || wrappers[wrappers.length - 1];
                wrappers.forEach(function (item) {
                    if (item !== keep && !item.contains(select)) item.remove();
                });
            }
        }

        if ($ && $.fn && $.fn.selectpicker && select.classList.contains('selectpicker')) {
            try { $(select).selectpicker('refresh'); } catch (ignore) {}
        }
    }

    function applyFix() {
        var fields = FIELD_NAMES.map(byName).filter(Boolean);
        if (!fields.length) return;

        var container = findCommonContainer(fields);
        if (!container) return;
        container.classList.add('schmitt-permuta-layout-fix');

        fields.forEach(function (field) {
            var box = closestField(field);
            if (box) box.classList.add('schmitt-permuta-field');
            if (field.tagName === 'SELECT') normalizeBootstrapSelect(field);
        });

        var firstSixBoxes = fields.slice(0, 6).map(closestField).filter(Boolean);
        if (firstSixBoxes.length === 6) {
            var candidate = firstSixBoxes[0].parentElement;
            if (candidate && firstSixBoxes.every(function (box) { return box.parentElement === candidate; })) {
                candidate.classList.add('schmitt-permuta-main-row');
            }
        }

        var situacao = byName('permuta_situacao');
        var situacaoBox = closestField(situacao);
        if (situacaoBox) {
            situacaoBox.classList.add('schmitt-permuta-situacao', 'schmitt-permuta-right-edge');
        }

        ['permuta_referencia_venda', 'permuta_observacoes'].forEach(function (name) {
            var box = closestField(byName(name));
            if (box) box.classList.add('schmitt-permuta-right-edge');
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', applyFix);
    } else {
        applyFix();
    }

    window.setTimeout(applyFix, 250);
    window.setTimeout(applyFix, 900);
})(window, document, window.jQuery);
