import {formulationChoices} from './medicine-formulations';
import {initPackTemplates} from './pack-templates';

export function productEditor(scope, initSelects) {
    const root = scope.querySelector('#product-editor');
    if (!root) return;
    const form = root.closest('form');
    const lockedLiname = root.dataset.linameLocked === '1';
    const find = selector => root.querySelector(selector);
    const field = key => form.elements.namedItem('variant[' + key + ']');
    const extras = find('[data-extras]');
    if (extras) {
        const rows = extras.querySelector('[data-rows]');
        const template = extras.querySelector('template');
        function reindex() {
            Array.from(rows.children).forEach((row, index) => {
                row.querySelectorAll('input').forEach(input => {
                    input.name = input.name.replace(/^extras\[[^\]]+\]/, 'extras[' + index + ']');
                });
            });
        }
        extras.querySelector('[data-add-extra]').addEventListener('click', () => {
            rows.append(template.content.cloneNode(true));
            reindex();
            rows.lastElementChild.querySelector('input').focus();
        });
        rows.addEventListener('click', event => {
            if (!event.target.closest('[data-remove-extra]')) return;
            event.target.closest('[data-extra]').remove();
            reindex();
        });
    }
    const types = JSON.parse(root.dataset.types);
    const units = JSON.parse(root.dataset.units);
    const type = () => types[form.elements.product_type_id.value] || {};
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
    const genericHint = find('[data-generic-hint]');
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
    async function showCommercials() {
        if (!commercialList) return;
        const key = [field('pharmaceutical_form_id').value, ...components().map(row => row.querySelector('[data-strength]').value)].join(':');
        const id = String(formulationId.value || choices.find(item => item.value === key)?.id || '');
        if (commercialList.dataset.commercialList === id) return;
        commercialList.dataset.commercialList = id;
        commercialList.replaceChildren();
        if (!id) return;
        try {
            const result = await lookup({commercial_for: id, current: root.dataset.variant, creating: root.dataset.product ? 0 : 1});
            if (commercialList.dataset.commercialList === id) commercialList.innerHTML = result.html;
        } catch {
            if (commercialList.dataset.commercialList === id) commercialList.textContent = 'No se pudieron consultar las variantes comerciales.';
        }
    }
    commercialList?.addEventListener('click', event => {
        if (event.target.closest('[data-commercial-packs]')) { stage = 4; renderWizard(); }
    });
    const addCommercial = form.querySelector('[data-add-commercial]');
    function renderWizard() {
        const enabled = type().code === 'MEDICINE';
        root.dataset.wizardCurrent = String(stage);
        if (enabled && stage === 3) {
            find('[data-selected-formulation]').textContent = formulationSummary();
            showCommercials();
        }
        if (enabled && stage === 4) {
            const manufacturer = form.elements.manufacturer_id;
            const lab = manufacturer.value ? text(manufacturer, manufacturer.value) : 'Laboratorio sin asignar';
            find('[data-commercial-summary]').textContent = [productName.value.trim() || productName.placeholder, lab].join(' · ');
            find('[data-commercial-composition]').textContent = formulationSummary();
        }
        if (addCommercial) addCommercial.hidden = !enabled || stage !== 4;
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
        find('[data-wizard-next]').disabled = stage === 4;
        const saveNext = form.querySelector('[data-wizard-continue]');
        if (saveNext) { saveNext.hidden = !enabled || stage === 4; saveNext.classList.toggle('d-none', saveNext.hidden); saveNext.value = String(stage + 1); }
    }
    root.querySelectorAll('[data-wizard-button]').forEach(button => button.addEventListener('click', () => {
        stage = Number(button.dataset.wizardButton); renderWizard();
    }));
    find('[data-wizard-prev]').addEventListener('click', () => { stage = Math.max(1, stage - 1); renderWizard(); });
    find('[data-wizard-next]').addEventListener('click', () => { stage = Math.min(4, stage + 1); renderWizard(); });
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
        const allowed = inventory && current.allows_fraction;
        show('[data-inventory]', inventory);
        show('[data-medicine]', medicine);
        show('[data-product-brand], [data-manual-variant-name], [data-extras]', !medicine);
        show('#fraction-toggle', allowed);
        productName.required = !medicine;
        genericHint.hidden = !medicine;
        nameLabel.textContent = medicine ? 'Nombre comercial' : 'Nombre del producto';
        if (medicine) {
            updateChoices();
            loadMedicines();
        } else {
            productName.placeholder = '';
        }
        const compositionLocked = lockedLiname;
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
        if (lockedLiname) formulationSelect.tomselect?.lock();
        renderWizard();
        for (const key of ['batch','expiration']) {
            const required = current['requires_' + key];
            if (changed === form.elements.product_type_id || required) field(key).checked = !!required;
            field(key).disabled = !inventory || !!required;
        }
        const fraction = allowed && field('fractional').checked;
        const blister = fraction && !!field('blister').value;
        const purchase = units[field('purchase_id').value];
        const separate = inventory && purchase && purchase !== units[field('base_id').value]
            && !(fraction && purchase === 'cj') && !(blister && purchase === 'bl');
        showPackSuggestions(medicine && inventory, allowed);
        show('[data-for="purchase_factor"]', separate);
        show('[data-for="box"],[data-for="blister"],[data-for="box_price"]', fraction);
        show('[data-for="blister_price"]', blister);
        find('#price-label').textContent = fraction ? 'Precio de venta por unidad' : 'Precio de venta';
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
        if (!(Number(field('price').value) > 0)) missing.push('precio');
        if (inventory && !field('base_id').value) missing.push('unidad base');
        if (fraction && !field('box').value) missing.push('unidades por caja');
        if (medicine) {
            const active = components().filter(row => row.querySelector('[data-ingredient]').value.trim());
            if (!active.length) missing.push('principio activo');
            if (active.some(row => !row.querySelector('[data-strength]').value)) missing.push('concentración');
            if (!field('pharmaceutical_form_id').value) missing.push('forma farmacéutica');
            if (!field('dispensing').value.trim()) missing.push('condición de dispensación');
        }
        warning.hidden = !missing.length;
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
        if (e.target === field('fractional') && e.target.checked) {
            const boxId = Object.keys(units).find(id => units[id] === 'cj');
            if (boxId) set(field('purchase_id'), boxId);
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
            for (const key of ['brand','manufacturer']) {
                if (key === 'brand' && type().code === 'MEDICINE') continue;
                const el = form.elements[key + '_id'];
                const option = Object.values(el.tomselect.options).find(o => o.text === result[key] || o.text.startsWith(result[key] + ' (') || o.text.endsWith(' › ' + result[key]));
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
    root.addEventListener('click', event => {
        if (!event.target.closest('[data-switch-variant]')) return;
        if (initialData !== snapshot() && !confirm('Hay cambios sin guardar. ¿Quieres descartarlos y cambiar de variante?')) {
            event.preventDefault();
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
