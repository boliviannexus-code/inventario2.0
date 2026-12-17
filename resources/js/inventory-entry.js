import TomSelect from 'tom-select';

export function initPurchaseForm() {
    const form = document.querySelector('#entry');
    if (!form) return;
    const {warehouse_id: warehouse, entry_type: type, supplier_id: supplier, notes, purchase_date: date} = form.elements;
    const body = form.querySelector('tbody');
    const error = form.querySelector('#entry-error');
    const lines = new Map();
    let options = [], locations = [], lots = [], index = 0, ready = false;
    const search = new TomSelect('#entry-search', {
        placeholder: 'Agregar producto por nombre, SKU o código de barras',
        valueField: 'id', labelField: 'text', searchField: ['text','barcode'],
        maxItems: 1, dropdownParent: 'body',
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
        for (const field of ['batch','expiry']) {
            form.querySelectorAll(`[data-${field}]`).forEach(cell => cell.hidden = !rows.some(r => r.pack[field]));
        }
        for (const {row, pack, fields:f} of rows) {
            const count = Number(f.package_quantity.value);
            const [whole, fraction = ''] = f.unit_price.value.split('.');
            const amount = count * (Number(whole) * 100 + Number(fraction.padEnd(2,'0').slice(0,2)));
            cents += amount;
            row.querySelector('output').value = (amount / 100).toFixed(2);
            row.querySelector('small').textContent = `× ${pack.factor} = ${count*pack.factor} u.`;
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

    function setLocations({fields:f, pack}, selected) {
        const select = f.warehouse_location_id;
        select.replaceChildren(new Option('General',''));
        locations.forEach(l => select.add(new Option(l.name,l.id)));
        select.value = String(selected ?? pack.location ?? '');
        if (!select.value) select.value = '';
    }

    function add(pack, data = {}) {
        error.textContent = '';
        const row = document.querySelector('#entry-row').content.firstElementChild.cloneNode(true);
        const fields = {};
        row.querySelectorAll('[data-field]').forEach(el => {
            const key = el.dataset.field;
            fields[key] = el;
            el.name = `items[${index}][${key}]`;
            el.className = el.tagName === 'SELECT' ? 'form-select form-select-sm' : 'form-control form-control-sm';
        });
        index++;
        const line = {pack, row, fields};
        lines.set(row,line);
        body.append(row);
        row.querySelector('strong').textContent = pack.label;
        row.querySelector('div').textContent = pack.sku || '';
        fields.product_id.value = pack.product;
        const packs = options.filter(p => p.product === pack.product && p.variant === pack.variant);
        packs.forEach(p => fields.presentation_id.add(new Option(p.unit,p.presentation)));
        fields.presentation_id.value = pack.presentation;
        fields.package_quantity.value = data.package_quantity ?? 1;
        fields.unit_price.value = data.unit_price ?? pack.cost ?? '';
        fields.presentation_id.onchange = () => {
            line.pack = packs.find(p => p.presentation === Number(fields.presentation_id.value));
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
        setLocations(line,Object.hasOwn(data,'warehouse_location_id') ? data.warehouse_location_id || '' : undefined);
        const [copy,remove] = row.querySelectorAll('button');
        copy.hidden = !pack.batch && !pack.expiry;
        copy.onclick = () => {
            const next = add(line.pack,{unit_price:fields.unit_price.value,warehouse_location_id:fields.warehouse_location_id.value});
            next.package_quantity.select();
        };
        remove.onclick = () => { lines.delete(row); row.remove(); totals(); };
        totals();
        return fields;
    }

    async function load(first = false, changed = false) {
        ready = false;
        type.disabled = true;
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
            const selected = first ? supplier.dataset.selected : supplier.value;
            supplier.replaceChildren(new Option('Seleccionar proveedor',''));
            catalog.suppliers?.forEach(s => supplier.add(new Option([s.name,s.company_name].filter(Boolean).join(' · '),s.id)));
            supplier.value = selected || '';
            if (!supplier.value) supplier.value = '';
            options.sort((a,b) => Number(!!b.preferred)-Number(!!a.preferred));
            search.clearOptions();
            search.addOptions(options.map(p => ({id:p.id,text:[p.label,p.sku,p.unit].filter(Boolean).join(' · '),barcode:p.codes.join(' ')})));
            search.addOptions(catalog.pending || []);
            search.enable();
            if (first) {
                for (const data of Object.values(JSON.parse(form.dataset.lines))) {
                    const pack = options.find(p => p.product === +data.product_id && (!data.presentation_id || p.presentation === +data.presentation_id));
                    if (pack) add(pack,data);
                    else error.textContent = 'Hay una presentación inactiva o sin configurar. Revisa las líneas.';
                }
            }
            if (changed) lines.forEach(line => setLocations(line));
            if (!options.length) error.textContent = 'Configura una unidad de compra en la ficha del producto para poder recibirlo.';
            ready = true;
            totals();
        } catch {
            error.textContent = 'No se pudo cargar el catálogo. Vuelve a seleccionar el almacén.';
        }
    }
    warehouse.onchange = () => load(false,true);
    document.querySelectorAll('#new-product,#new-supplier').forEach(link =>
        link.addEventListener('click', () => window.addEventListener('focus', () => load(),{once:true})));
    type.onchange = () => {
        supplier.required = type.value === 'purchase';
        notes.required = type.value === 'adjustment';
    };
    type.onchange();
    form.addEventListener('input', totals);
    form.addEventListener('submit', e => {
        if (!ready || !type.value || !lines.size || form.dataset.sending) {
            e.preventDefault();
            if (!type.value) error.textContent = 'Selecciona el tipo de ingreso.';
            else if (!lines.size) error.textContent = 'Agrega al menos un producto.';
            return;
        }
        form.dataset.sending = '1';
    });
    window.addEventListener('pageshow',()=>delete form.dataset.sending);
    load(true);
}
