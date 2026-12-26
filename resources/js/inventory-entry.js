import {describePack, renderCost, setCostMode} from './entry-cost';
import TomSelect from 'tom-select';

export function initPurchaseForm() {
    const form = document.querySelector('#entry');
    if (!form) return;
    const {warehouse_id: warehouse, entry_type: type, origin, notes, purchase_date: date} = form.elements;
    const addProduct = form.querySelector('#entry-add-product');
    const body = form.querySelector('#entry-lines');
    const error = form.querySelector('#entry-error');
    const lines = new Map();
    let options = [], locations = [], lots = [], index = 0, ready = false;
    const originSelect = new TomSelect(origin, {
        placeholder: 'Buscar laboratorio o distribuidor',
        maxItems: 1, plugins: ['clear_button'], dropdownParent: 'body',
    });
    const search = new TomSelect('#entry-search', {
        placeholder: 'Buscar por nombre, SKU o código de barras',
        valueField: 'id', labelField: 'text', searchField: ['text','barcode'],
        maxItems: 1, maxOptions: null, refreshThrottle: 0, dropdownParent: 'body',
        render: {
            no_results: () => '<div class="no-results">Sin coincidencias. Revisa el nombre, SKU o código de barras.</div>',
        },
        onChange(id) {
            if (!id) return;
            const edit = this.options[id]?.edit;
            if (edit) {
                this.clear(true);
                window.addEventListener('focus', () => load(), {once:true});
                window.open(edit, '_blank', 'noopener');
                return;
            }
            const code = this.control_input.value;
            const pack = options.find(p => p.codes.includes(code)) || options.find(p => p.id === id);
            this.clear(true);
            if (pack) add(pack);
        },
    });
    addProduct.addEventListener('click', () => {
        search.focus();
        search.open();
    });
    search.control_input.setAttribute('aria-label', 'Buscar producto en el catálogo');
    search.control_input.setAttribute('aria-describedby', 'entry-catalog-info');
    search.control_input.addEventListener('keydown', e => {
        if (e.key !== 'Enter') return;
        const pack = options.find(p => p.codes.includes(e.target.value.trim()));
        if (!pack) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        search.setTextboxValue('');
        search.close();
        add(pack);
        search.focus();
    }, true);

    function totals() {
        let cents = 0;
        const rows = [...lines.values()];
        form.querySelector('#entry-empty').hidden = rows.length > 0;
        for (const line of rows) {
            const {pack, fields:f} = line;
            cents += renderCost(line);
            const expiry = f.expires_on;
            const raw = expiry.value;
            const end = raw.length === 7 ? new Date(Date.UTC(+raw.slice(0,4), +raw.slice(5), 0)) : new Date(raw);
            const day = isNaN(end) ? '' : end.toISOString().slice(0,10);
            const known = lots.find(l => l.number && l.product === pack.product && l.variant === pack.variant && l.number === f.batch_number.value.trim());
            const invalid = raw && (!day || !day.startsWith(raw) || day < form.dataset.today || day < date.value);
            const conflict = known && (known.expiry || '') !== raw;
            const inconsistent = f.batch_number.value && rows.some(other =>
                other.pack.product === pack.product && other.pack.variant === pack.variant &&
                other.fields.batch_number.value.trim() === f.batch_number.value.trim() &&
                other.fields.expires_on.value && other.fields.expires_on.value !== raw);
            const warning = invalid ? 'Vencido o fecha inválida' : conflict || inconsistent ? 'Vencimiento distinto al registrado' : '';
            expiry.setCustomValidity(warning);
            expiry.nextElementSibling.textContent = warning || (day && end-new Date(form.dataset.today)<=90*86400000 ? 'Vence en 90 días o menos' : '');
        }
        form.querySelector('#entry-total').value = (cents / 100).toFixed(2);
    }

    function setLevels(line, selected = '') {
        const location = locations.find(item => String(item.id) === line.fields.warehouse_location_id.value);
        const select = line.fields.location_level;
        select.replaceChildren(new Option(location ? 'Seleccionar nivel' : 'Seleccionar ubicación', ''));
        select.disabled = !location;
        select.required = !!location;
        if (location) {
            for (let level = 1; level <= Number(location.levels); level++) select.add(new Option('Nivel ' + level, level));
            select.value = String(selected ?? '');
        }
    }

    function setLocations(line, selected, level) {
        const select = line.fields.warehouse_location_id;
        select.replaceChildren(new Option('General',''));
        locations.forEach(l => select.add(new Option(l.name,l.id)));
        select.value = String(selected ?? line.pack.location ?? '');
        if (!select.value) select.value = '';
        const preferredLevel = level !== undefined ? level : (select.value === String(line.pack.location ?? '') ? line.pack.locationLevel : '');
        setLevels(line, preferredLevel);
    }

    function add(pack, data = {}) {
        error.textContent = '';
        const row = document.querySelector('#entry-row').content.firstElementChild.cloneNode(true);
        const fields = {};
        row.querySelectorAll('[data-field]').forEach(el => {
            const key = el.dataset.field;
            fields[key] = el;
            el.name = `items[${index}][${key}]`;
            el.className = el.tagName === 'SELECT' ? 'form-select' : 'form-control';
        });
        index++;
        const line = {pack, row, fields, suggested: !Object.hasOwn(data, 'unit_price') && data.line_total == null};
        fields.unit_price.addEventListener('input', () => { line.suggested = false; });
        lines.set(row,line);
        body.append(row);
        row.querySelector('[data-product-label]').textContent = pack.label;
        row.querySelector('[data-sku]').textContent = pack.sku ? 'SKU · ' + pack.sku : '';
        row.querySelector('[data-batch]').hidden = !pack.batch;
        row.querySelector('[data-expiry]').hidden = !pack.expiry;
        fields.product_id.value = pack.product;
        const packs = options.filter(p => p.product === pack.product && p.variant === pack.variant);
        packs.forEach(p => fields.presentation_id.add(new Option(describePack(p),p.presentation)));
        fields.presentation_id.value = pack.presentation;
        fields.package_quantity.value = Object.hasOwn(data, 'package_quantity') ? data.package_quantity ?? '' : 1;
        fields.unit_price.value = Object.hasOwn(data, 'unit_price') ? data.unit_price ?? '' : pack.cost ?? '';
        fields.line_total.value = data.line_total ?? '';
        setCostMode(line, data.line_total != null);
        row.querySelector('[data-cost-mode]').onchange = event => {
            line.suggested = false;
            setCostMode(line, event.target.value === 'total', true);
            totals();
        };
        fields.presentation_id.onchange = () => {
            line.pack = options.find(p => p.product === pack.product && p.presentation === Number(fields.presentation_id.value));
            line.suggested = !fields.unit_price.disabled;
            fields.unit_price.value = line.pack.cost ?? '';
            totals();
        };
        fields.batch_number.value = data.batch_number ?? '';
        const monthOnly = row.querySelector('[data-month-only]');
        monthOnly.parentElement.hidden = !pack.expiry;
        function setExpiry(value, monthly = value.length === 7) {
            monthOnly.checked = monthly;
            fields.expires_on.type = monthly ? 'month' : 'date';
            fields.expires_on.placeholder = monthly ? 'AAAA-MM' : 'AAAA-MM-DD';
            fields.expires_on.value = value;
        }
        setExpiry(data.expires_on ?? '');
        monthOnly.onchange = () => {
            const monthly = monthOnly.checked;
            setExpiry(monthly ? fields.expires_on.value.slice(0, 7) : '', monthly);
            totals();
        };
        for (const [field,active] of [[fields.batch_number,pack.batch],[fields.expires_on,pack.expiry]]) {
            field.disabled = field.hidden = !active;
            field.required = active;
        }
        fields.batch_number.onchange = () => {
            const lot = lots.find(l => l.product === pack.product && l.variant === pack.variant && l.number === fields.batch_number.value.trim());
            const previous = [...lines.values()].find(other => other !== line && other.pack.product === pack.product &&
                other.pack.variant === pack.variant && other.fields.batch_number.value.trim() === fields.batch_number.value.trim());
            if (lot || previous) setExpiry(lot?.expiry || previous?.fields.expires_on.value || '');
            totals();
        };
        setLocations(line,Object.hasOwn(data,'warehouse_location_id') ? data.warehouse_location_id || '' : undefined,
            Object.hasOwn(data,'location_level') ? data.location_level || '' : undefined);
        fields.warehouse_location_id.addEventListener('change', () => setLevels(line));
        const copy = row.querySelector('[data-copy]');
        const remove = row.querySelector('[data-remove]');
        copy.hidden = !pack.batch && !pack.expiry;
        copy.onclick = () => {
            const next = add(line.pack,{unit_price:fields.unit_price.disabled ? '' : fields.unit_price.value,warehouse_location_id:fields.warehouse_location_id.value,location_level:fields.location_level.value});
            next.package_quantity.select();
        };
        remove.onclick = () => { lines.delete(row); row.remove(); totals(); };
        totals();
        return fields;
    }

    async function load(first = false, changed = false) {
        ready = false;
        type.disabled = true;
        addProduct.disabled = true;
        search.disable();
        error.textContent = '';
        const destination = warehouse.value;
        if (!destination) { error.textContent = 'Se necesita un almacén activo.'; return; }
        try {
            const response = await fetch(form.dataset.catalog+'?warehouse='+destination,{headers:{Accept:'application/json'}});
            if (!response.ok) throw new Error();
            const catalog = await response.json();
            if (destination !== warehouse.value) return;
            const initial = type.querySelector('option[value="initial"]');
            if (!catalog.canInitialize && type.value === 'initial') type.value = '';
            initial.disabled = initial.hidden = !catalog.canInitialize;
            form.querySelector('#initial-hint').hidden = catalog.canInitialize;
            type.disabled = false;
            type.onchange();
            ({options,locations,lots} = catalog);
            const selected = first ? origin.dataset.selected : originSelect.getValue();
            originSelect.clear(true);
            originSelect.clearOptions();
            originSelect.addOptions([
                ...catalog.suppliers.map(s => ({value: 'supplier:' + s.id,
                    text: ['Distribuidor', s.name, s.company_name].filter(Boolean).join(' · ')})),
                ...catalog.manufacturers.map(m => ({value: 'manufacturer:' + m.id,
                    text: ['Laboratorio', m.name, m.country?.name].filter(Boolean).join(' · ')})),
            ]);
            if (selected && originSelect.options[selected]) originSelect.setValue(selected, true);
            else if (selected) error.textContent = 'El laboratorio o distribuidor anterior no está disponible. Revisa la selección.';
            options.sort((a,b) => Number(!!b.preferred)-Number(!!a.preferred));
            search.clearOptions();
            search.addOptions(options.map(p => ({id:p.id,text:[p.label,p.sku,describePack(p)].filter(Boolean).join(' · '),barcode:p.codes.join(' ')})));
            const pending = catalog.pending || [];
            search.addOptions(pending);
            const count = new Set(options.map(pack => pack.product)).size;
            form.querySelector('#entry-catalog-info').textContent = [
                count === 1 ? '1 producto disponible para ingreso' : count + ' productos disponibles para ingreso',
                options.length === 1 ? '1 presentación' : options.length + ' presentaciones',
                pending.length ? pending.length + (pending.length === 1 ? ' variante pendiente de configurar' : ' variantes pendientes de configurar') : '',
            ].filter(Boolean).join(' · ');
            search.enable();
            if (first) {
                for (const data of Object.values(JSON.parse(form.dataset.lines))) {
                    const pack = options.find(p => p.product === +data.product_id && (!data.presentation_id || p.presentation === +data.presentation_id));
                    if (pack) add(pack,data);
                    else error.textContent = 'Hay una presentación inactiva o sin configurar. Revisa las líneas.';
                }
            }
            for (const line of lines.values()) {
                const current = options.find(p => p.id === line.pack.id);
                if (!current) {
                    error.textContent = 'Una presentación ya no está disponible. Revisa el producto y el almacén.';
                    return;
                }
                if (changed && line.suggested) {
                    line.fields.unit_price.value = current.cost ?? '';
                }
                line.pack = current;
                if (changed) setLocations(line);
            }
            if (!options.length) error.textContent = 'Configura una unidad de compra en la ficha del producto para poder recibirlo.';
            addProduct.disabled = !options.length && !pending.length;
            ready = true;
            totals();
        } catch {
            error.textContent = 'No se pudo cargar el catálogo. Vuelve a seleccionar el almacén.';
        }
    }
    warehouse.onchange = () => load(false,true);
    document.querySelectorAll('#new-product,#new-supplier,#new-manufacturer').forEach(link =>
        link.addEventListener('click', () => window.addEventListener('focus', () => load(),{once:true})));
    type.onchange = () => {
        document.querySelector('#entry-payment').hidden = type.value !== 'purchase';
        originSelect.isRequired = type.value === 'purchase';
        origin.required = originSelect.isRequired;
        originSelect.refreshState();
        notes.required = type.value === 'adjustment';
    };
    const condition = form.elements.payment_condition;
    const updatePayment = () => {
        document.querySelector('#entry-due').hidden = condition.value !== 'credit';
        document.querySelector('#entry-initial').hidden = condition.value !== 'credit';
    };
    condition.addEventListener('change', updatePayment);
    updatePayment();
    type.onchange();
    form.addEventListener('input', totals);
    const review = document.querySelector('#entry-review');
    const edit = review.querySelector('[data-review-edit]');
    const draft = review.querySelector('[data-review-draft]');
    const confirm = review.querySelector('[data-review-confirm]');
    const issueList = review.querySelector('#review-issues');
    let firstField;
    let approved = null;

    function reviewEntry(intent) {
        totals();
        const issues = [];
        function issue(field, message, blocksDraft = false) {
            issues.push({field, message, blocksDraft});
        }
        if (!warehouse.value) issue(warehouse, 'Selecciona un almacén.', true);
        if (!type.value) issue(type, 'Selecciona el tipo de ingreso.', true);
        if (!date.value || !date.validity.valid) issue(date, 'Indica la fecha de ingreso.', true);
        if (type.value === 'purchase' && !origin.value) issue(originSelect, 'Selecciona un laboratorio o distribuidor.');
        if (type.value === 'purchase' && condition.value === 'credit') {
            if (!form.elements.payment_due_date.value) issue(form.elements.payment_due_date, 'Indica el vencimiento del crédito.');
            const initial = form.elements.initial_payment;
            if (initial.value && (!initial.validity.valid || Number(initial.value) > Number(form.querySelector('#entry-total').value))) issue(initial, 'El abono inicial debe ser válido y no superar el total.');
        }
        if (type.value === 'purchase' && (condition.value === 'cash' || Number(form.elements.initial_payment.value) > 0) && !form.elements.initial_payment_method.value.trim()) issue(form.elements.initial_payment_method, 'Indica el método del pago inicial.');
        if (type.value === 'adjustment' && !notes.value.trim()) issue(notes, 'Escribe el motivo del ajuste.');
        if (!lines.size) issue(search, 'Agrega al menos un producto.');
        let number = 0;
        for (const {pack, fields:f} of lines.values()) {
            const label = `Línea ${++number} · ${pack.label} — `;
            if (!f.presentation_id.value) issue(f.presentation_id, label + 'selecciona una presentación.', true);
            if (f.warehouse_location_id.value && !f.location_level.value) issue(f.location_level, label + 'selecciona un nivel para la ubicación.');
            const quantity = f.package_quantity;
            const price = f.unit_price.disabled ? f.line_total : f.unit_price;
            if (quantity.validity.badInput || (quantity.value && (!quantity.validity.valid || quantity.valueAsNumber * pack.factor > 2147483647))) {
                issue(quantity, label + 'revisa la cantidad. Debe ser un número entero positivo dentro del límite.', true);
            } else if (!quantity.value) issue(quantity, label + 'falta la cantidad.');
            if (price.validity.badInput || (price.value && (!price.validity.valid || price.valueAsNumber > 9999999999.99))) {
                issue(price, label + 'indica un costo válido con hasta dos decimales.', true);
            } else if (!price.value) issue(price, label + 'falta el costo.');
            if (pack.batch && !f.batch_number.value.trim()) issue(f.batch_number, label + 'falta el lote.');
            if (pack.expiry && !f.expires_on.validity.valid) {
                issue(f.expires_on, label + (f.expires_on.validity.customError ? f.expires_on.validationMessage : 'falta el vencimiento.'), f.expires_on.validity.badInput);
            }
        }
        if (Number(form.querySelector('#entry-total').value) > 9999999999.99) {
            const fields = lines.values().next().value.fields;
            issue(fields.unit_price.disabled ? fields.line_total : fields.unit_price, 'El total supera el límite del ingreso.', true);
        }
        const blocked = issues.find(item => item.blocksDraft);
        firstField = (blocked || issues[0])?.field;
        review.querySelector('#review-title').textContent = issues.length ? 'Hay información pendiente' : 'Datos obligatorios completos';
        review.querySelector('#review-summary').textContent = issues.length
            ? 'Antes de confirmar el ingreso, revisa estos datos.'
            : `${type.selectedOptions[0].text} · ${warehouse.selectedOptions[0].text} · Total Bs ${form.querySelector('#entry-total').value}`;
        issueList.replaceChildren(...issues.map(item => {
            const li = document.createElement('li');
            li.textContent = item.message + (item.blocksDraft ? ' Necesario para guardar.' : '');
            return li;
        }));
        for (const {row, pack} of lines.values()) {
            if (row.querySelector('[data-cost-warning]').hidden) continue;
            const warning = document.createElement('li');
            warning.className = 'text-warning';
            warning.textContent = pack.label + ' — el costo supera el precio de venta.';
            issueList.append(warning);
        }
        issueList.hidden = !issueList.childElementCount;
        review.querySelector('#review-hint').textContent = blocked
            ? 'Corrige los datos necesarios para guardar el borrador.'
            : 'El borrador queda en Mis borradores. Solo se actualizan las existencias al confirmar el ingreso.';
        draft.hidden = !!blocked;
        confirm.hidden = !!issues.length;
        edit.textContent = issues.length ? 'Completar ahora' : 'Volver a editar';
        edit.classList.toggle('btn-primary', !!issues.length);
        review.showModal();
        (intent === 'draft' && !blocked ? draft : issues.length ? edit : confirm).focus();
    }

    edit.onclick = () => {
        review.close();
        firstField?.focus();
    };
    for (const [button, action] of [[draft, 'draft'], [confirm, 'confirm']]) {
        button.onclick = () => {
            review.close();
            approved = form.querySelector(`button[name="action"][value="${action}"]`);
            form.requestSubmit(approved);
            approved = null;
        };
    }
    // Collect all missing fields in the review instead of stopping at the first native validation error.
    form.noValidate = true;
    form.addEventListener('submit', event => {
        if (!ready || form.dataset.sending) {
            event.preventDefault();
            if (!ready && !error.textContent) error.textContent = 'Espera a que se cargue el catálogo.';
            return;
        }
        if (!approved || event.submitter !== approved) {
            event.preventDefault();
            reviewEntry(event.submitter?.value);
            return;
        }
        form.dataset.sending = '1';
    });
    window.addEventListener('pageshow',()=>delete form.dataset.sending);
    load(true);
}
