import {productWizard} from './product-wizard';
import {initBoxPrice} from './box-price';
import {initLocationLevels, syncLocationLevels} from './location-levels';
import {formulationChoices} from './medicine-formulations';
import {initPackTemplates} from './pack-templates';
import Swal from 'sweetalert2';

export function productEditor(scope, initSelects) {
    const root = scope.querySelector('#product-editor');
    if (!root) return;
    const form = root.closest('form');
    initLocationLevels(root);
    const lockedLiname = root.dataset.linameLocked === '1';
    const lockedCommercial = root.dataset.commercialLocked === '1';
    const find = selector => root.querySelector(selector);
    const field = key => form.elements.namedItem('variant[' + key + ']');
    const extras = find('[data-extras]');
    if (extras) {
        const rows = extras.querySelector('[data-rows]');
        const template = extras.querySelector('template');
        const empty = extras.querySelector('[data-extras-empty]');
        function reindex() {
            [...rows.children].forEach((row, index) => row.querySelectorAll('[name]').forEach(input => {
                input.name = input.name.replace(/^extras\[[^\]]+\]/, 'extras[' + index + ']');
            }));
            empty.hidden = !!rows.children.length;
            extras.querySelector('[data-primary-row]').hidden = true;
        }
        function updateRow(row) {
            const name = row.querySelector('[data-extra-name]').value.trim();
            const barcode = row.querySelector('[data-extra-barcode]').value.trim();
            const price = row.querySelector('[data-extra-price]').value;
            row.querySelector('[data-extra-title]').textContent = name || 'Nueva variante';
            row.querySelector('[data-extra-description]').textContent = [barcode && 'Código: ' + barcode, price && 'Bs ' + Number(price).toFixed(2)].filter(Boolean).join(' · ');
            const purchase = row.querySelector('[data-extra-purchase]');
            const base = row.querySelector('[data-extra-base]');
            const factor = row.querySelector('[data-extra-factor]');
            const isBox = units[purchase.value] === 'cj';
            const toggle = row.querySelector('[data-extra-fraction-toggle]');
            const fractional = row.querySelector('[data-extra-fractional]');
            toggle.hidden = !isBox || !type().allows_fraction || !type().tracks_inventory;
            fractional.disabled = toggle.hidden;
            if (toggle.hidden) fractional.checked = false;
            const fraction = fractional.checked && !toggle.hidden;
            row.querySelectorAll('[data-extra-fraction-fields]').forEach(el => {
                el.hidden = !fraction;
                el.querySelector('input').disabled = !fraction;
            });
            factor.hidden = fraction || !purchase.value || !base.value || purchase.value === base.value;
            factor.querySelector('input').disabled = factor.hidden || !type().tracks_inventory || type().code === 'SERVICE';
        }
        function open(row, isNew = false) {
            const dialog = row.querySelector('[data-extra-dialog]');
            initBoxPrice(row, {unitPrice: '[data-extra-price]', boxUnits: '[name$="[box]"]', boxPrice: '[name$="[box_price]"]'});
            const controls = [...dialog.querySelectorAll('input, select')];
            const saved = controls.map(el => ({el, value: el.value, checked: el.checked, manual: el.dataset.manual}));
            dialog.querySelector('[data-extra-error]').hidden = true;
            dialog.returnValue = '';
            dialog.onclose = () => {
                if (dialog.returnValue !== 'saved') {
                    if (isNew) row.remove();
                    else saved.forEach(({el, value, checked, manual}) => { el.value = value; el.checked = checked; if (el.matches('[data-location-select]')) el.dispatchEvent(new Event('change')); if (manual === undefined) delete el.dataset.manual; else el.dataset.manual = manual; });
                }
                if (row.isConnected) updateRow(row);
                reindex();
                root.dispatchEvent(new Event('change', {bubbles: true}));
            };
            updateRow(row);
            dialog.showModal();
            row.querySelector('[data-extra-name]').focus();
        }
        extras.querySelector('[data-add-extra]').addEventListener('click', () => {
            rows.append(template.content.cloneNode(true));
            initLocationLevels(rows.lastElementChild);
            reindex();
            syncExtraInventory();
            open(rows.lastElementChild, true);
        });
        rows.addEventListener('change', event => {
            const row = event.target.closest('[data-extra]');
            if (row) updateRow(row);
        });
        rows.addEventListener('click', event => {
            const row = event.target.closest('[data-extra]');
            if (!row) return;
            const dialog = row.querySelector('[data-extra-dialog]');
            if (event.target.closest('[data-edit-extra]')) open(row);
            if (event.target.closest('[data-remove-extra]')) { row.remove(); reindex(); root.dispatchEvent(new Event('change', {bubbles: true})); }
            if (event.target.closest('[data-cancel-extra]')) dialog.close();
            if (event.target.closest('[data-save-extra]')) {
                const error = row.querySelector('[data-extra-error]');
                const inventory = type().tracks_inventory && type().code !== 'SERVICE';
                const name = row.querySelector('[data-extra-name]');
                const purchase = row.querySelector('[data-extra-purchase]');
                const base = row.querySelector('[data-extra-base]');
                const factor = row.querySelector('[data-extra-factor] input');
                const invalid = !name.value.trim() ? 'Indica el nombre comercial.'
                    : inventory && (!purchase.value || !base.value) ? 'Selecciona la unidad de compra y la unidad base.'
                    : row.querySelector('[data-extra-fractional]').checked && Number(row.querySelector('[name$="[box]"]').value) < 2 ? 'Indica las unidades por caja.'
                    : inventory && !factor.disabled && Number(factor.value) < 2 ? 'Indica cuántas unidades base contiene la compra.'
                    : [...dialog.querySelectorAll('[data-location-level]')].some(select => select.required && !select.value) ? 'Selecciona un nivel para la ubicación.'
                    : [...dialog.querySelectorAll('input[type="number"]')].some(input => !input.disabled && !input.checkValidity()) ? 'Revisa los valores numéricos.' : '';
                if (invalid) { error.textContent = invalid; error.hidden = false; return; }
                dialog.close('saved');
            }
        });
        function syncExtraInventory() {
            const inventory = type().tracks_inventory && type().code !== 'SERVICE';
            rows.querySelectorAll('[data-extra-inventory]').forEach(el => {
                el.hidden = !inventory;
                el.querySelectorAll('input, select').forEach(input => input.disabled = !inventory);
            });
            rows.querySelectorAll('[data-extra]').forEach(updateRow);
        }
        extras.syncInventory = syncExtraInventory;
        reindex();
    }
    const types = JSON.parse(root.dataset.types);
    const units = JSON.parse(root.dataset.units);
    const type = () => types[form.elements.product_type_id.value] || {};
    const primaryFields = [...root.querySelectorAll('[data-primary-commercial-field]')];
    const primarySlots = primaryFields.map(el => { const slot = document.createComment('primary field'); el.before(slot); return slot; });
    const primaryDialog = extras?.querySelector('[data-primary-dialog]');
    function syncPrimaryFields() {
        if (!primaryDialog) return;
        primaryFields.forEach((el, index) => {
            const container = type().code === 'MEDICINE' ? primarySlots[index].parentNode : primaryDialog.querySelector('[data-primary-fields]');
            if (el.parentNode !== container) {
                if (type().code === 'MEDICINE') primarySlots[index].after(el);
                else container.append(el);
            }
        });
    }
    if (primaryDialog) {
        let original = [];
        extras.querySelector('[data-primary-open]').onclick = () => {
            original = primaryFields.flatMap(el => [...el.querySelectorAll('input, select')]).map(el => ({el, value: el.value, checked: el.checked}));
            primaryDialog.returnValue = '';
            primaryDialog.showModal();
        };
        extras.querySelector('[data-primary-cancel]').onclick = () => primaryDialog.close();
        extras.querySelector('[data-primary-save]').onclick = () => { form.elements.primary_configured.value = '1'; primaryDialog.close('saved'); };
        primaryDialog.addEventListener('close', () => {
            if (primaryDialog.returnValue !== 'saved') original.forEach(({el, value, checked}) => { if (el.tomselect) el.tomselect.setValue(value, true); else el.value = value; el.checked = checked; });
            extras.querySelector('[data-primary-row]').hidden = true;
            root.dispatchEvent(new Event('change', {bubbles: true}));
        });
    }

    const set = (element, value) => {
        if (element.tomselect) {
            if (element.matches('[data-ingredient]') && value && !element.tomselect.options[value]) {
                element.tomselect.addOption({value: String(value), text: String(value)});
            }
            element.tomselect.setValue(String(value));
        }
        else element.value = value;
    };
    const categories = JSON.parse(root.dataset.categories);
    const category = form.elements.category_id;
    const subcategory = find('#subcategory_id');
    const addChild = find('[data-quick="subcategory_id"]');
    function replaceOptions(select, options, selected, empty) {
        const tom = select.tomselect;
        tom.clear(true);
        tom.clearOptions();
        if (!select.multiple) tom.addOption({ value: '', text: empty });
        tom.addOptions(options.map(({ value, text }) => ({ value, text })));
        const values = [selected].flat().map(String).filter(id => options.some(o => o.value === id));
        tom.setValue(select.multiple ? values : values[0] || '', true);
        tom.refreshOptions(false);
    }
    function filterChildren(selected = '') {
        const children = categories.filter(item => item.parent === category.value);
        replaceOptions(subcategory, children, selected, 'Sin subcategoría');
        if (children.length) subcategory.tomselect.enable();
        else subcategory.tomselect.disable();
        if (addChild) addChild.disabled = !category.value;
    }
    function filterCategories(selected, child) {
        const parents = categories.filter(item => !item.parent && (!item.types.length || item.types.includes(type().id)));
        const id = parents.length === 1 ? parents[0].value : selected;
        replaceOptions(category, parents, id, 'Seleccionar');
        filterChildren(child);
    }
    category.addEventListener('change', () => filterChildren());
    form.elements.product_type_id.addEventListener('change', () => filterCategories(category.value, subcategory.tomselect.getValue()));

    const component = find('[data-component]').cloneNode(true);
    const components = () => [...root.querySelectorAll('[data-component]')];
    let medicines;
    const lookup = params => fetch(root.dataset.url + '?' + new URLSearchParams(params), {
        headers: { Accept: 'application/json' },
    }).then(response => {
        if (!response.ok) throw new Error('No se pudo consultar el catálogo.');
        return response.json();
    });
    const text = (select, value) => select.tomselect?.options[value]?.text || '';
    async function loadMedicines() {
        if (medicines) return;
        medicines = [];
        try {
            const result = await lookup({ liname: 1, ingredients: 1 });
            medicines = result.medicines;
            const options = new Map(result.ingredients.map(item => [item.name, item]));
            for (const item of root.ingredientOptions || []) options.set(item.name, item);
            root.ingredientOptions = [...options.values()];
            components().forEach(row => {
                row.querySelector('[data-ingredient]').dispatchEvent(new Event('ingredients-ready'));
            });
            updateChoices(true);
        } catch {
            medicines = null;
            find('[data-formulation-hint]').textContent = 'LINAME no disponible. Puedes usar el catálogo propio o configurar manualmente.';
        }
    }
    const clear = row => {
        row.querySelectorAll('input, select').forEach(el => set(el, el.tagName === 'SELECT' ? el.options[0]?.value || '' : ''));
    };
    function renumber() {
        components().forEach((row, i) => {
            row.querySelectorAll('[name]').forEach(el => el.name = el.name.replace(/\[\d+\]/, '[' + i + ']'));
        });
    }
    find('#add-component').onclick = () => {
        const row = component.cloneNode(true);
        clear(row);
        find('#components').append(row);
        renumber();
        initSelects(row);
        row.querySelector('[data-ingredient]').tomselect?.focus();
        refresh();
    };
    root.addEventListener('click', event => {
        if (!event.target.matches('[data-remove]')) return;
        const row = event.target.closest('.row');
        if (components().length > 1) row.remove();
        else clear(row);
        renumber();
        refresh();
    });
    const show = (selector, visible) => form.querySelectorAll(selector).forEach(el => {
        el.hidden = !visible;
        el.classList.toggle('d-none', !visible);
        el.querySelectorAll('input, select').forEach(input => input.disabled = !visible);
    });
    const showPackSuggestions = initPackTemplates({find, field, units, set, refresh});
    const warning = find('#draft-warning');
    const productName = form.elements.namedItem('name');
    const nameLabel = find('[data-name-label]');
    const formulationSelect = find('[data-formulation]');
    const formulations = JSON.parse(root.dataset.formulations || '[]');
    let stage = Math.max(1, Math.min(4, Number(root.dataset.wizardInitial) || 1));
    const formulationId = field('medicine_formulation_id');
    let choices = [];
    let previousIngredients;
    let applyingFormulation = false;
    function updateChoices(force = false) {
        const rows = components();
        const ingredients = rows.map(row => row.querySelector('[data-ingredient]').value.trim());
        productName.placeholder = ingredients.filter(Boolean).join(' + ') || 'Escribe el nombre comercial';
        const signature = JSON.stringify(ingredients);
        if (!force && signature === previousIngredients) return;
        if (previousIngredients !== undefined && signature !== previousIngredients && !lockedLiname) {
            formulationId.value = '';
        }
        previousIngredients = signature;
        rows.forEach((row, i) => {
            row.querySelector('[data-strength-ingredient]').textContent = ingredients[i] ? '· ' + ingredients[i] : '';
        });
        choices = formulationChoices(ingredients, formulations, medicines || [],
            id => text(field('pharmaceutical_form_id'), id), id => text(find('[data-strength]'), id));
        const active = formulationId.value
            ? choices.find(item => String(item.id) === formulationId.value)
            : force ? choices.find(item => item.value === formulationSelect.value) : null;
        replaceOptions(formulationSelect, choices, active?.value || '', 'Configurar manualmente');
        formulationSelect.tomselect.wrapper.hidden = lockedLiname && !active;
        find('[data-formulation-hint]').textContent = lockedLiname ? '' : choices.length
            ? 'Elige una sugerencia de LINAME o de tu catálogo, o configura los campos manualmente.'
            : 'Sin sugerencias para esta composición. Completa los campos manualmente.';
        showManualFields();
    }
    function showManualFields() {
        root.querySelectorAll('[data-manual-form]').forEach(el => { el.hidden = !!formulationSelect.value; });
    }
    function formulationSummary() {
        const selected = select => select.value ? text(select, select.value) || select.selectedOptions[0]?.text : '';
        const shape = selected(field('pharmaceutical_form_id')) || 'Forma pendiente';
        const parts = components().map(row => {
            const ingredient = row.querySelector('[data-ingredient]').value.trim();
            const strength = selected(row.querySelector('[data-strength]'));
            if (!ingredient && !strength) return '';
            return [ingredient, strength || 'Concentración pendiente'].filter(Boolean).join(' ');
        }).filter(Boolean);
        return [shape, parts.join(' + ') || 'Concentración pendiente'].join(' · ');
    }

    const commercialList = find('[data-commercial-list]');
    commercialList?.addEventListener('click', event => {
        const trigger = event.target.closest('[data-view-packs]');
        if (trigger) trigger.closest('.list-group-item').querySelector('[data-saved-packs]').showModal();
        event.target.closest('[data-close-packs]')?.closest('dialog').close();
    });
    async function showCommercials() {
        if (!commercialList) return;
        const key = [field('pharmaceutical_form_id').value, ...components().map(row => row.querySelector('[data-strength]').value)].join(':');
        const id = String(formulationId.value || choices.find(item => item.value === key)?.id || '');
        if (commercialList.dataset.commercialList === id) return;
        commercialList.dataset.commercialList = id;
        if (!id || !root.dataset.product) {
            commercialList.innerHTML = '<h3 class="h4 mb-2">Variantes comerciales de esta formulación</h3><p class="text-secondary mb-0">Selecciona o guarda una forma y concentración para consultar sus variantes comerciales.</p>';
            return;
        }
        try {
            const result = await lookup({commercial_for: id, product: root.dataset.product, current: root.dataset.variant, creating: form.elements['variant[new]'].value});
            if (commercialList.dataset.commercialList === id) commercialList.innerHTML = result.html;
        } catch {
            if (commercialList.dataset.commercialList === id) commercialList.textContent = 'No se pudieron consultar las variantes comerciales.';
        }
    }
    const formDialog = find('[data-form-dialog]');
    const composition = find('.medicine-formulation-editor');
    const layout = composition.parentElement;
    const modalContent = find('[data-form-content]');
    const commercialDialog = find('[data-commercial-dialog]');
    const commercialContent = find('[data-commercial-content]');
    const productFields = find('[data-product-fields]');
    const productLayout = productFields.parentElement;

    function openEditorDialog(modal) {
        const controls = modal === formDialog ? composition.querySelectorAll('select, input')
            : productFields.querySelectorAll('[data-wizard-stage="3"] :is(input, select)');
        const original = Array.from(controls, el => ({
            el, value: el.value, checked: el.checked, manual: el.dataset.manual,
        }));
        modal.querySelector(':scope > [data-modal-error]').hidden = true;
        modal.onclose = () => {
            if (modal.returnValue === 'saved') return;
            clearTimeout(timer);
            for (const {el, value, checked, manual} of original) {
                if (el.tomselect) el.tomselect.setValue(value, true);
                else if (el.type === 'checkbox') el.checked = checked;
                else el.value = value;
                if (manual === undefined) delete el.dataset.manual;
                else el.dataset.manual = manual;
                if (el.matches('[data-location-select]')) el.dispatchEvent(new Event('change'));
            }
            status.textContent = '';
            showManualFields();
            refresh();
        };
        modal.returnValue = '';
        modal.showModal();
        modal.scrollTop = 0;
    }
    root.addEventListener('click', event => {
        if (event.target.closest('[data-edit-current]')) openEditorDialog(formDialog);
        if (event.target.closest('[data-commercial-current]')) openEditorDialog(commercialDialog);
    });
    for (const modal of [formDialog, commercialDialog]) {
        modal.querySelector('[data-modal-cancel]').onclick = () => modal.close();
        modal.querySelector('[data-modal-continue]').onclick = () => form.requestSubmit(find('[data-wizard-next]'));
        modal.addEventListener('cancel', event => {
            if (form.inert) event.preventDefault();
        });
    }

    const renderProductWizard = productWizard({root, form, type, field, find});
    function renderWizard() {
        const enabled = type().code === 'MEDICINE';
        root.dataset.wizardCurrent = String(stage);
        const fieldsContainer = enabled && stage === 3 ? commercialContent : productLayout;
        if (productFields.parentElement !== fieldsContainer) fieldsContainer.append(productFields);
        const container = enabled && stage === 2 ? modalContent : layout;
        if (composition.parentElement !== container) container.append(composition);
        if (enabled) find('[data-selected-formulation]').textContent = formulationSummary();
        if (enabled && stage === 3) {
            showCommercials();
        }
        root.querySelectorAll('[data-medicine-wizard]').forEach(el => { el.hidden = !enabled; el.classList.toggle('d-none', !enabled); });
        root.querySelectorAll('[data-wizard-stage]').forEach(el => el.classList.toggle('d-none',
            (el.matches('[data-medicine]') && !enabled) || (enabled && Number(el.dataset.wizardStage) !== stage)));
        root.querySelectorAll('[data-wizard-button]').forEach(el => {
            const active = Number(el.dataset.wizardButton) === stage;
            el.classList.toggle('active', active);
            el.classList.toggle('is-previous', Number(el.dataset.wizardButton) < stage);
            if (active) el.setAttribute('aria-current', 'step');
            else el.removeAttribute('aria-current');
        });
        find('[data-wizard-counter]').textContent = `Paso ${stage} de 4`;
        find('[data-wizard-progress]').setAttribute('aria-valuenow', String(stage));
        find('[data-wizard-progress-fill]').style.width = `${stage * 25}%`;
        find('[data-wizard-prev]').disabled = stage === 1;
        const saveVariant = find('[data-wizard-save]');
        saveVariant.hidden = stage !== 3;
        saveVariant.classList.toggle('d-none', saveVariant.hidden);
        const next = find('[data-wizard-next]');
        next.hidden = stage === 4;
        next.classList.toggle('d-none', next.hidden);
        next.disabled = stage === 4;
        next.value = String(stage + 1);
        const finish = find('[data-wizard-finish]');
        finish.hidden = stage !== 4;
        finish.classList.toggle('d-none', finish.hidden);
        renderProductWizard();
    }
    root.querySelectorAll('[data-wizard-button]').forEach(button => button.addEventListener('click', () => {
        if (Number(button.dataset.wizardButton) === 4) {
            if (stage !== 4) { const next = find('[data-wizard-next]'); next.value = '4'; form.requestSubmit(next); }
            return;
        }
        stage = Number(button.dataset.wizardButton); renderWizard();
    }));
    find('[data-wizard-prev]').addEventListener('click', () => { stage = Math.max(1, stage - 1); renderWizard(); });
    form.addEventListener('invalid', event => {
        const section = event.target.closest('[data-wizard-stage]');
        if (section && type().code === 'MEDICINE') { stage = Number(section.dataset.wizardStage); renderWizard(); }
    }, true);
    formulationSelect.addEventListener('change', () => {
        const chosen = choices.find(item => item.value === formulationSelect.value);
        formulationId.value = chosen?.id || '';
        showManualFields();
        if (!chosen) { refresh(); return; }
        applyingFormulation = true;
        set(field('pharmaceutical_form_id'), chosen.form);
        components().forEach((row, index) => {
            const part = chosen.components[index];
            set(row.querySelector('[data-strength]'), part.concentration_id);
            row.querySelector('[data-atq]').value = part.atq || '';
        });
        applyingFormulation = false;
        refresh();
    });
    function refresh(changed) {
        const current = type();
        const inventory = current.tracks_inventory && current.code !== 'SERVICE';
        const medicine = current.code === 'MEDICINE';
        syncPrimaryFields();
        show('[data-product-registration]', !medicine && current.requires_registration);
        show('[data-nonmedicine-pack-templates]', !medicine && inventory);
        const allowed = inventory && current.allows_fraction;
        show('[data-inventory]', inventory);
        show('[data-medicine]', medicine);
        show('[data-manual-variant-name], [data-extras]', !medicine);
        if (!medicine) extras?.syncInventory();
        syncLocationLevels(root);
        const purchase = units[field('purchase_id').value];
        const canFraction = allowed && purchase === 'cj';
        if (!canFraction) field('fractional').checked = false;
        show('#fraction-toggle', canFraction);
        productName.required = !medicine;
        nameLabel.textContent = medicine ? 'Nombre comercial' : current.code === 'SERVICE' ? 'Nombre del servicio' : 'Nombre del producto';
        if (medicine) {
            updateChoices();
            loadMedicines();
        } else {
            productName.placeholder = '';
        }
        const compositionLocked = lockedLiname || lockedCommercial;
        if (compositionLocked) {
            components().forEach(row => {
                row.querySelector('[data-ingredient]').tomselect?.lock();
                row.querySelector('[data-strength]').tomselect?.lock();
            });
            field('pharmaceutical_form_id').tomselect?.lock();
        } else {
            components().forEach(row => { row.querySelector('[data-ingredient]').tomselect?.unlock(); row.querySelector('[data-strength]').tomselect?.unlock(); });
            field('pharmaceutical_form_id').tomselect?.unlock();
        }
        find('#add-component').disabled = compositionLocked;
        root.querySelectorAll('[data-quick="ingredient"]').forEach(button => { button.disabled = compositionLocked; });
        components().forEach(row => { row.querySelector('[data-remove]').disabled = compositionLocked; });
        if (compositionLocked) formulationSelect.tomselect?.lock();
        else formulationSelect.tomselect?.unlock();
        renderWizard();
        for (const key of ['batch','expiration']) {
            const required = current['requires_' + key];
            if (changed === form.elements.product_type_id || required) field(key).checked = !!required;
            field(key).disabled = !inventory || !!required;
        }
        const fraction = canFraction && field('fractional').checked;
        const blister = fraction && !!field('blister').value;
        const separate = inventory && purchase && purchase !== units[field('base_id').value]
            && !(fraction && purchase === 'cj') && !(blister && purchase === 'bl');
        showPackSuggestions(medicine && inventory, allowed);
        show('[data-for="purchase_factor"]', separate);
        show('[data-for="box"],[data-for="blister"],[data-for="box_price"]', fraction);
        show('[data-for="blister_price"]', blister);
        find('#price-label').textContent = current.code === 'SERVICE' ? 'Precio del servicio' : fraction ? 'Precio de venta por unidad' : 'Precio de venta';
        for (const key of ['box','blister']) {
            const input = field(key + '_price');
            if (changed === input) input.dataset.manual = input.value ? 'yes' : '';
            if (!changed && input.value && Number(input.value) !== Number(field('price').value) * Number(field(key).value)) input.dataset.manual = 'yes';
            if (!input.dataset.manual && !input.disabled) {
                input.value = field(key).value && field('price').value ? (field(key).value * field('price').value).toFixed(2) : '';
            }
        }
        const missing = [];
        if (!current.code) missing.push('tipo');
        const firstCommercial = !medicine && extras && form.elements.primary_configured?.value !== '1'
            ? extras.querySelector('[data-extra]') : null;
        const checkingNewCommercial = !medicine && extras && form.elements.primary_configured?.value !== '1';
        const salePrice = firstCommercial ? firstCommercial.querySelector('[data-extra-price]').value : field('price').value;
        const baseUnit = firstCommercial ? firstCommercial.querySelector('[data-extra-base]').value : field('base_id').value;
        const fractional = firstCommercial ? firstCommercial.querySelector('[data-extra-fractional]').checked : fraction;
        const boxUnits = firstCommercial ? firstCommercial.querySelector('[name$="[box]"]').value : field('box').value;
        if ((!checkingNewCommercial || firstCommercial) && !(Number(salePrice) > 0)) missing.push('precio');
        if (inventory && (!checkingNewCommercial || firstCommercial) && !baseUnit) missing.push('unidad base');
        if (fractional && !boxUnits) missing.push('unidades por caja');
        if (medicine) {
            const active = components().filter(row => row.querySelector('[data-ingredient]').value.trim());
            if (!active.length) missing.push('principio activo');
            if (active.some(row => !row.querySelector('[data-strength]').value)) missing.push('concentración');
            if (!field('pharmaceutical_form_id').value) missing.push('forma farmacéutica');
            if (!field('dispensing').value.trim()) missing.push('condición de dispensación');
        }
        warning.hidden = root.dataset.standardProductEditor === '1' || !missing.length;
        warning.textContent = 'Borrador sin venta · ' + missing.join(', ') + '.';
    }
    root.addEventListener('input', e => {
        refresh(e.target);
    });
    root.addEventListener('change', e => {
        if (e.target.matches('[data-ingredient]')) {
            const row = e.target.closest('[data-component]');
            row.querySelector('[data-atq]').value = '';
            set(row.querySelector('[data-strength]'), '');
        }
        if (!applyingFormulation && !lockedLiname && e.target.closest('[data-manual-form]')) {
            components().forEach(row => { row.querySelector('[data-atq]').value = ''; });
        }
        refresh(e.target);
    });
    const barcode = field('barcode');
    const status = find('#barcode-status');
    async function scan() {
        const code = barcode.value.trim();
        status.textContent = '';
        if (!code) return;
        try {
            const result = await lookup({ code });
            if (barcode.value.trim() !== code) return;
            status.textContent = result.duplicate && String(result.variant) !== root.dataset.variant ? 'Ya registrado en ' + result.duplicate : '';
            if (!result.name || (root.dataset.product && !root.dataset.variant)) return;
            status.textContent = 'Datos del catálogo maestro';
            if (!productName.value) productName.value = result.name;
            const match = Object.values(types).find(t => t.code === result.type);
            if (match && !root.dataset.variant) set(form.elements.product_type_id, match.id);
            if (!root.dataset.variant && !field('fractional').checked) {
                const unit = Object.keys(units).find(id => units[id] === result.unit);
                if (unit) {
                    set(field('base_id'), unit);
                    set(field('purchase_id'), unit);
                }
                if (type().code === 'MEDICINE' && !find('[data-ingredient]').value) {
                    if (result.form) set(field('pharmaceutical_form_id'), result.form);
                    result.components.forEach((item, i) => {
                        if (i >= components().length) find('#add-component').click();
                        const row = components()[i];
                        set(row.querySelector('[data-ingredient]'), item.ingredient);
                        set(row.querySelector('[data-strength]'), item.strength || '');
                        row.querySelector('[data-atq]').value = item.atq || '';
                    });
                    refresh();
                }
            }
            const matchCategory = categories.find(item => item.name === result.category);
            if (matchCategory && !root.dataset.variant) {
                filterCategories(matchCategory.parent || matchCategory.value, matchCategory.parent ? matchCategory.value : '');
            }
            if (type().code === 'MEDICINE' && result.manufacturer) {
                const el = form.elements.manufacturer_id;
                const option = Object.values(el.tomselect.options).find(o => o.text === result.manufacturer || o.text.startsWith(result.manufacturer + ' (') || o.text.endsWith(' › ' + result.manufacturer));
                if (option && !el.value) set(el, option.value);
            }
        } catch (error) { status.textContent = error.message; }
    }
    let timer;
    barcode.oninput = () => {
        clearTimeout(timer);
        timer = setTimeout(scan, 400);
    };
    barcode.onchange = () => { clearTimeout(timer); scan(); };
    barcode.onkeydown = event => {
        if (event.key === 'Enter') {
            event.preventDefault();
            productName.focus();
        }
    };
    let initialData;
    const snapshot = () => new URLSearchParams(new FormData(form)).toString();
    function destroySelects(container) {
        container.querySelectorAll('select[data-tom-select]').forEach(select => select.tomselect?.destroy());
    }
    async function replaceEditor(url, modalTrigger = null) {
        const headers = {Accept: 'text/html'};
        if (form.hasAttribute('data-ajax-form')) headers['X-Requested-With'] = 'XMLHttpRequest';
        const response = await fetch(url, {headers});
        if (!response.ok) throw new Error('No se pudo cargar el formulario.');
        const document = new DOMParser().parseFromString(await response.text(), 'text/html');
        const replacement = document.querySelector('#product-editor')?.closest('form');
        if (!replacement) throw new Error('No se pudo cargar el formulario.');
        if (!modalTrigger) destroySelects(form);
        form.replaceWith(replacement);
        const initialize = productEditor(replacement, initSelects);
        initSelects(replacement);
        initialize?.();
        if (modalTrigger) {
            const commercial = modalTrigger.hasAttribute('data-open-commercial');
            const editorDialog = replacement.querySelector(commercial ? '[data-commercial-dialog]' : '[data-form-dialog]');
            editorDialog.addEventListener('close', () => {
                if (editorDialog.returnValue === 'saved') {
                    destroySelects(form);
                    return;
                }
                destroySelects(replacement);
                replacement.replaceWith(form);
                form.inert = false;
                form.removeAttribute('aria-busy');
                modalTrigger.focus();
            }, {once: true});
            replacement.querySelector(commercial ? '[data-commercial-current]' : '[data-edit-current]').click();
        } else if (!replacement.hasAttribute('data-ajax-form')) window.history.replaceState(window.history.state, '', url);
        return replacement;
    }
    form.addEventListener('submit', async event => {
        const activeDialog = [formDialog, commercialDialog].find(modal => modal.open);
        const button = formDialog.open ? find('[data-wizard-next]') : event.submitter;
        const advance = stage < 4 && type().code === 'MEDICINE'
            && button?.matches('[data-wizard-next]') && button.value === String(stage + 1);
        if (!advance && !button?.matches('[data-wizard-save]')) return;
        event.preventDefault();
        event.stopPropagation();
        if (form.inert) return;
        const body = new FormData(form, button);
        form.inert = true;
        form.setAttribute('aria-busy', 'true');
        const busyButton = activeDialog && advance ? activeDialog.querySelector(':scope > div > [data-modal-continue]') : button;
        const modalError = activeDialog?.querySelector(':scope > [data-modal-error]');
        if (modalError) modalError.hidden = true;
        busyButton.classList.add('btn-loading');
        let savedUrl = '';
        try {
            const response = await fetch(form.action, {method: form.method.toUpperCase(), body,
                headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
            const payload = await response.json();
            if (!response.ok || !payload.success) {
                const messages = Object.values(payload.errors || {}).flat();
                throw new Error(messages.join('\n') || payload.message || 'Revisa los datos ingresados.');
            }
            savedUrl = payload.next_url;
            if (!savedUrl) throw new Error('No se recibió la ubicación de la variante guardada.');
            activeDialog?.close('saved');
            const editor = await replaceEditor(savedUrl);
            if (advance) {
                editor.querySelector(`[data-wizard-button="${stage + 1}"]`)?.focus();
                return;
            }
            Swal.fire({icon: 'success', title: 'Variante guardada', text: payload.message, timer: 2200, showConfirmButton: false});
        } catch (error) {
            if (modalError && activeDialog.open) {
                modalError.textContent = error.message;
                modalError.hidden = false;
                modalError.scrollIntoView({block: 'nearest'});
            } else if (savedUrl) {
                const result = await Swal.fire({icon: 'warning', title: 'Variante guardada', text: 'No se pudo actualizar el formulario. Abre la variante guardada para continuar.', confirmButtonText: 'Abrir variante guardada'});
                if (result.isConfirmed) window.location.assign(savedUrl);
            } else {
                Swal.fire({icon: 'error', title: 'No se pudo guardar la variante', text: error.message || 'Inténtalo de nuevo.'});
            }
        } finally {
            busyButton.classList.remove('btn-loading');
            form.inert = false;
            form.removeAttribute('aria-busy');
        }
    });
    root.addEventListener('click', async event => {
        const link = event.target.closest('[data-switch-variant]');
        if (!link) return;
        if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const ajaxEdit = link.matches('[data-commercial-edit], [data-form-edit], [data-form-select]');
        const hasChanges = initialData !== snapshot();
        if (!hasChanges && !ajaxEdit) return;
        event.preventDefault();
        if (hasChanges) {
            const result = await Swal.fire({
                icon: 'warning',
                title: 'Hay cambios sin guardar',
                text: '¿Quieres descartarlos y cambiar de variante?',
                showCancelButton: true,
                confirmButtonText: 'Descartar cambios',
                cancelButtonText: 'Seguir editando',
                reverseButtons: true,
            });
            if (!result.isConfirmed) return;
        }
        if (!ajaxEdit) { window.location.assign(link.href); return; }
        form.inert = true;
        form.setAttribute('aria-busy', 'true');
        try {
            const list = link.closest('.medicine-form-list');
            const scrollTop = list?.scrollTop;
            const editor = await replaceEditor(link.href, link.matches('[data-open-form], [data-open-commercial]') ? link : null);
            if (link.hasAttribute('data-form-select')) {
                const updatedList = editor.querySelector('.medicine-form-list');
                updatedList.scrollTop = scrollTop;
                updatedList.focus({preventScroll: true});
            }
        } catch (error) {
            form.inert = false;
            form.removeAttribute('aria-busy');
            Swal.fire({icon: 'error', title: 'No se pudo cargar la variante', text: error.message || 'Inténtalo de nuevo.'});
        }
    });
    const dialog = form.querySelector('#quick-create');
    const name = dialog.querySelector('input');
    const description = dialog.querySelector('#quick-description textarea');
    const country = dialog.querySelector('#quick-country');
    const parent = dialog.querySelector('#quick-parent');
    const error = dialog.querySelector('p');
    const save = dialog.querySelector('[data-save]');
    dialog.querySelector('[data-close]').onclick = () => dialog.close();
    dialog.onkeydown = e => {
        if (e.key === 'Enter' && e.target === name) { e.preventDefault(); save.click(); }
    };
    root.addEventListener('click', event => {
        const button = event.target.closest('[data-quick]');
        if (!button || save.disabled) return;
        const ingredient = button.dataset.quick === 'ingredient';
        const select = ingredient ? button.closest('[data-component]').querySelector('[data-ingredient]') : form.elements[button.dataset.quick];
        description.closest('label').hidden = !ingredient;
        description.value = '';
        country.hidden = select.id !== 'manufacturer_id';
        const child = select === subcategory;
        const isCategory = select === category || child;
        parent.textContent = child ? text(category, category.value) : (isCategory ? type().name || '' : '');
        if (ingredient) parent.textContent = 'Se guardará en el catálogo de tu empresa al pulsar Crear.';
        name.value = '';
        error.textContent = '';
        dialog.querySelector('h3').textContent = button.getAttribute('aria-label');
        dialog.showModal();
        name.focus();
        save.onclick = async () => {
            save.disabled = true;
            try {
                const response = await fetch(button.dataset.targetUrl, {
                    method: 'POST', headers: {'Content-Type':'application/json', Accept:'application/json', 'X-Requested-With':'XMLHttpRequest'},
                    body: JSON.stringify({ _token:form.elements._token.value, name:name.value, description:ingredient ? description.value : undefined, active:1, country_id:country.value, parent_id:child ? category.value : null,
                        product_type_ids:select === category && type().id ? [type().id] : [] }),
                });
                const result = await response.json();
                if (!response.ok) throw new Error(result.message);
                if (ingredient) {
                    root.ingredientOptions ??= [];
                    root.ingredientOptions.push(result.data);
                    for (const row of components()) {
                        row.querySelector('[data-ingredient]').dispatchEvent(new Event('ingredients-ready'));
                    }
                    set(select, result.data.name);
                } else if (isCategory) {
                    const value = String(result.data.id);
                    categories.push({ value, text:name.value.trim(), name:name.value.trim(),
                        parent:child ? category.value : null, types:child || !type().id ? [] : [type().id] });
                    if (child) filterChildren([...subcategory.tomselect.getValue(), value]);
                    else filterCategories(value, '');
                } else {
                    select.tomselect.addOption({ value:String(result.data.id), text:result.data.name });
                    set(select, result.data.id);
                }
                dialog.close();
            } catch (e) { error.textContent = e.message; }
            finally { save.disabled = false; }
        };
    });
    return () => {
        filterCategories(category.dataset.selected, JSON.parse(subcategory.dataset.selected));
        refresh();
        initialData = snapshot();
    };
}
