export function initPackTemplates({find, field, units, set, refresh}) {
    const panel = find('[data-pack-templates]');
    const templates = JSON.parse(panel.dataset.packTemplates);
    const suggestions = JSON.parse(panel.dataset.packSuggestions);
    const select = find('[data-pack-select]');
    const choices = find('[data-pack-choices]');
    const hint = find('[data-pack-hint]');
    const unitId = code => Object.keys(units).find(id => units[id] === code);
    const single = unitId('und') || unitId('un');
    const box = unitId('cj');
    const individual = new Set(JSON.parse(panel.dataset.individualUnits).map(String));
    let previousKey, fractionAllowed, codes;

    function render(medicine, allowed) {
        const shape = field('pharmaceutical_form_id').value;
        const key = [medicine, allowed, shape, templates.length].join('-');
        if (previousKey === key) return;
        previousKey = key;
        fractionAllowed = allowed;
        codes = medicine ? suggestions[shape] || [] : [];
        hint.textContent = '';
        select.replaceChildren(new Option('Seleccionar plantilla', ''));
        choices.replaceChildren();
        for (const item of templates) {
            select.add(new Option(item.label + ' · ' + item.factor + (item.factor === 1 ? ' unidad' : ' unidades'), item.id));
            if (!codes.includes(item.code) || (item.factor !== 1 && !(item.fractional && allowed))) continue;
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn btn-outline-primary btn-sm';
            button.textContent = item.label;
            button.onclick = () => apply(item);
            choices.append(button);
        }
        find('[data-pack-recommended]').hidden = !choices.childElementCount;
    }

    function apply(item) {
        if (!item) {
            hint.textContent = 'Selecciona una plantilla para aplicarla.';
            return;
        }
        select.value = String(item.id);
        const base = field('base_id');
        const purchase = field('purchase_id');
        const fraction = field('fractional');
        const useFraction = fractionAllowed && item.fractional && box &&
            (codes.includes('cj') || fraction.checked || individual.has(base.value) || !base.value);
        let message = '';
        if (item.factor === 1) {
            fraction.checked = false;
            set(base, item.unit);
            set(purchase, item.unit);
        } else if (useFraction) {
            const other = item.code === 'cj' ? 'blister' : 'box';
            const otherFactor = Number(field(other).value);
            const [boxSize, stripSize] = item.code === 'cj' ? [item.factor, otherFactor] : [otherFactor, item.factor];
            if (fraction.checked && otherFactor && (stripSize >= boxSize || boxSize % stripSize !== 0)) {
                hint.textContent = 'La caja debe contener blísteres completos. Ajusta la cantidad anterior o elige otra plantilla.';
                return;
            }
            if (!individual.has(base.value) || (codes.includes('cj') && !codes.includes(units[base.value]))) {
                if (!single) {
                    hint.textContent = 'Selecciona primero una unidad base individual.';
                    return;
                }
                set(base, single);
            }
            if (!fraction.checked) field(other).value = '';
            fraction.checked = true;
            set(purchase, box);
            field(item.code === 'cj' ? 'box' : 'blister').value = item.factor;
            message = !field('box').value ? 'Selecciona una caja o completa las unidades por caja.' : 'Puedes ajustar la caja y el blíster.';
        } else {
            if ((!base.value || base.value === String(item.unit)) && !single) {
                hint.textContent = 'Selecciona primero una unidad base distinta de la de compra.';
                return;
            }
            fraction.checked = false;
            if (!base.value || base.value === String(item.unit)) set(base, single);
            set(purchase, item.unit);
            field('purchase_factor').value = item.factor;
            message = 'Revisa la equivalencia de compra.';
        }
        refresh(select);
        hint.textContent = 'Plantilla aplicada: ' + item.label + '. ' + message;
    }

    find('[data-pack-apply]').onclick = () => apply(templates.find(t => String(t.id) === select.value));
    const create = find('[data-new-pack]');
    if (create) {
        const dialog = find('[data-pack-dialog]');
        const error = find('[data-pack-error]');
        const save = find('[data-pack-save]');
        const name = find('[data-pack-name]');
        const unit = find('[data-pack-unit]');
        const factor = find('[data-pack-factor]');
        create.onclick = () => {
            error.textContent = name.value = '';
            unit.value = field('purchase_id').value;
            factor.value = '1';
            dialog.showModal();
        };
        dialog.onclose = () => { factor.value = '1'; };
        find('[data-pack-cancel]').onclick = () => dialog.close();
        dialog.onkeydown = event => {
            if (event.key === 'Enter') { event.preventDefault(); save.click(); }
        };
        save.onclick = async () => {
            if (!name.value.trim() || !unit.value || !factor.value || !factor.checkValidity()) {
                error.textContent = 'Completa el nombre, la unidad y una cantidad entera de 1 a 1.000.000.';
                return;
            }
            save.disabled = true;
            try {
                const response = await fetch(save.dataset.packSave, {
                    method: 'POST',
                    headers: {'X-Requested-With':'XMLHttpRequest', Accept:'application/json', 'X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content},
                    body: new URLSearchParams({name:name.value.trim(), measurement_unit_id:unit.value, units_per_package:factor.value, is_active:1}),
                });
                const result = await response.json();
                if (!response.ok) throw new Error(Object.values(result.errors || {}).flat()[0] || result.message);
                templates.push(result.data);
                dialog.close();
                refresh(select);
                select.value = String(result.data.id);
                hint.textContent = 'Plantilla guardada. Pulsa Aplicar plantilla para usarla en esta variante.';
            } catch (e) {
                error.textContent = e.message;
            } finally { save.disabled = false; }
        };
    }
    return render;
}
