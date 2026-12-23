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
    function suggest(row, apply) {
        const ingredient = row.querySelector('[data-ingredient]').value.trim().toLowerCase();
        const choices = (medicines || []).filter(item => item[0].toLowerCase() === ingredient);
        const select = row.querySelector('[data-suggestions]');
        const code = row.querySelector('[data-atq]');
        const strength = row.querySelector('[data-strength]');
        const shape = field('pharmaceutical_form_id');
        select.replaceChildren(new Option('Seleccionar combinación', ''));
        for (const [, formId, strengthId, classification] of choices) {
            select.add(new Option([text(shape, formId), text(strength, strengthId), classification].join(' · '), select.length));
        }
        select.onchange = () => {
            const option = choices[Number(select.value) - 1];
            if (!option) return;
            set(shape, option[1]);
            set(strength, option[2]);
            code.value = option[3] || '';
            refresh();
        };
        if (apply) {
            code.value = '';
            set(strength, '');
            if (choices.length === 1) {
                select.selectedIndex = 1;
                select.onchange();
            }
        }
    }
    async function loadMedicines() {
        if (medicines) return;
        medicines = [];
        try {
            medicines = await lookup({ liname: 1 });
            components().forEach(row => {
                populateIngredients(row);
                suggest(row, false);
            });
        } catch {
            medicines = null;
            find('#barcode-status').textContent = 'LINAME no disponible. Puedes completar los datos manualmente.';
        }
    }
    function populateIngredients(row) {
        const control = row.querySelector('[data-ingredient]').tomselect;
        if (!control) return;
        control.addOptions([...new Set((medicines || []).map(item => item[0]))].map(name => ({value: name, text: name})));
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
        populateIngredients(row);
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
    const formulationSelect = find('[data-formulation]');
    const formulations = JSON.parse(root.dataset.formulations || '[]');
    let stage = Math.max(1, Math.min(4, Number(root.dataset.wizardInitial) || 1));
    let applyingFormulation = false;
    function renderWizard() {
        const enabled = type().code === 'MEDICINE';
        root.dataset.wizardCurrent = String(stage);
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
        const chosen = formulations.find(item => String(item.id) === formulationSelect.value);
        if (!chosen) { refresh(); return; }
        applyingFormulation = true;
        components().forEach(row => { row.querySelector('[data-ingredient]').tomselect?.unlock(); row.querySelector('[data-strength]').tomselect?.unlock(); row.querySelector('[data-remove]').disabled = false; });
        field('pharmaceutical_form_id').tomselect?.unlock();
        find('#add-component').disabled = false;
        while (components().length > chosen.components.length) components().at(-1).remove();
        while (components().length < chosen.components.length) {
            const row = component.cloneNode(true);
            clear(row);
            find('#components').append(row);
            renumber();
            initSelects(row);
            populateIngredients(row);
        }
        renumber();
        set(field('pharmaceutical_form_id'), chosen.form);
        chosen.components.forEach((component, index) => {
            const row = components()[index];
            set(row.querySelector('[data-ingredient]'), component.ingredient);
            set(row.querySelector('[data-strength]'), component.concentration_id);
            row.querySelector('[data-atq]').value = component.atq || '';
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
        show('#fraction-toggle', allowed);
        if (medicine && !lockedLiname) loadMedicines();
        const compositionLocked = lockedLiname || (!!formulationSelect.value && !applyingFormulation);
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
        components().forEach(row => { row.querySelector('[data-remove]').disabled = compositionLocked; row.querySelector('[data-suggestions]').disabled = compositionLocked; });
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
        if (e.target.matches('[data-ingredient]')) suggest(e.target.closest('[data-component]'), true);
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
            if (!form.elements.namedItem('name').value) form.elements.namedItem('name').value = result.name;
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
                        suggest(row, false);
                    });
                    refresh();
                }
            }
            const matchCategory = categories.find(item => item.name === result.category);
            if (matchCategory && !root.dataset.variant) {
                filterCategories(matchCategory.parent || matchCategory.value, matchCategory.parent ? matchCategory.value : '');
            }
            for (const key of ['brand','manufacturer']) {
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
            form.elements.namedItem('name').focus();
        }
    };
    const dialog = form.querySelector('#quick-create');
    const name = dialog.querySelector('input');
    const country = dialog.querySelector('#quick-country');
    const parent = dialog.querySelector('#quick-parent');
    const error = dialog.querySelector('p');
    const save = dialog.querySelector('[data-save]');
    dialog.querySelector('[data-close]').onclick = () => dialog.close();
    dialog.onkeydown = e => {
        if (e.key === 'Enter') { e.preventDefault(); save.click(); }
    };
    root.querySelectorAll('[data-quick]').forEach(button => button.onclick = () => {
        const select = form.elements[button.dataset.quick];
        country.hidden = select.id !== 'manufacturer_id';
        const child = select === subcategory;
        const isCategory = select === category || child;
        parent.textContent = child ? text(category, category.value) : (isCategory ? type().name || '' : '');
        name.value = error.textContent = '';
        dialog.querySelector('h3').textContent = button.getAttribute('aria-label');
        dialog.showModal();
        name.focus();
        save.onclick = async () => {
            save.disabled = true;
            try {
                const response = await fetch(button.dataset.targetUrl, {
                    method: 'POST', headers: {'Content-Type':'application/json', Accept:'application/json', 'X-Requested-With':'XMLHttpRequest'},
                    body: JSON.stringify({ _token:form.elements._token.value, name:name.value, active:1, country_id:country.value, parent_id:child ? category.value : null,
                        product_type_ids:select === category && type().id ? [type().id] : [] }),
                });
                const result = await response.json();
                if (!response.ok) throw new Error(result.message);
                if (isCategory) {
                    const value = String(result.data.id);
                    categories.push({ value, text:name.value.trim(), name:name.value.trim(),
                        parent:child ? category.value : null, types:child || !type().id ? [] : [type().id] });
                    if (child) filterChildren([...subcategory.tomselect.getValue(), value]);
                    else filterCategories(value, '');
                } else {
                    select.tomselect.addOption({ value:String(result.data.id), text:name.value });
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
    };
}
