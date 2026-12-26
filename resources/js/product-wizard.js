// Keep all steps in one form so new variants and branch settings survive navigation.
export function productWizard({root, form, type, field, find}) {
    const header = find('[data-product-wizard]');
    const navigation = find('[data-product-navigation]');
    const back = find('[data-product-back]');
    const next = find('[data-product-next]');
    const review = find('[data-product-review]');
    const error = find('[data-product-error]');
    const actions = form.querySelector('[data-product-form-actions]');
    const targets = [...header.querySelectorAll('[data-product-target]')];
    const tracksStock = () => type().tracks_inventory && type().code !== 'SERVICE';
    const steps = () => tracksStock() ? [1, 2, 3, 4] : [1, 2, 4];
    const name = form.elements.namedItem('name');
    const selected = input => [...input.selectedOptions].filter(o => o.value).map(o => o.text).join(', ');
    let step = 1;

    function summary() {
        review.replaceChildren();
        const add = (parent, tag, className, text) => {
            const element = document.createElement(tag);
            element.className = className;
            if (text != null) element.textContent = text;
            parent.append(element);
            return element;
        };
        for (const target of targets.slice(0, -1)) {
            if (target.hidden) continue;
            const section = add(review, 'section', 'medicine-summary__form');
            const top = add(section, 'div', 'd-flex align-items-center justify-content-between gap-2');
            add(top, 'h3', 'h4 mb-0', target.querySelector('strong').textContent);
            const edit = add(top, 'button', 'btn btn-sm btn-outline-primary', 'Editar');
            edit.type = 'button';
            edit.onclick = () => go(Number(target.dataset.productTarget));
            const details = add(section, 'div', 'medicine-summary__details');
            const item = (label, value) => {
                if (!value) return;
                const line = add(details, 'span', 'text-break');
                add(line, 'strong', '', label + ': ');
                line.append(value);
            };
            switch (target.dataset.productTarget) {
                case '1':
                    item('Tipo', type().name);
                    item('Nombre', name.value);
                    item('Categoría', selected(form.elements.category_id));
                    item('Subcategorías', selected(find('#subcategory_id')));
                    break;
                case '2': {
                    const price = value => value ? 'Bs ' + Number(value).toFixed(2) : 'Sin precio';
                    item('Variante', field('name').value || 'Principal');
                    item('Código de barras', field('barcode').value);
                    if (type().requires_registration) {
                        item('Registro sanitario', field('registration')?.value);
                        item('Vigencia', field('valid_until')?.value);
                    }
                    item('Precio', price(field('price').value));
                    for (const row of root.querySelectorAll('[data-extra]')) {
                        const [variant, barcode, amount] = row.querySelectorAll('input');
                        item(variant.value, [barcode.value, price(amount.value || field('price').value)].filter(Boolean).join(' · '));
                    }
                    break;
                }
                case '3':
                    item('Compra', selected(field('purchase_id')) || selected(field('base_id')));
                    item('Unidad base', selected(field('base_id')) || 'Sin configurar');
                    for (const [key, label] of [['purchase_factor', 'Unidades por compra'], ['box', 'Unidades por caja'], ['blister', 'Unidades por blíster']]) {
                        if (!field(key).disabled && field(key).value) {
                            const amount = field(key + '_price')?.value;
                            item(label, field(key).value + (amount ? ' · Bs ' + amount : ''));
                        }
                    }
                    item('Lotes', field('batch').checked ? 'Sí' : 'No');
                    item('Vencimientos', field('expiration').checked ? 'Sí' : 'No');
                    for (const location of root.querySelectorAll('[data-location-select]')) {
                        const row = location.closest('.row');
                        const minimum = row.querySelector('input[name$="[minimum]"]').value;
                        const level = row.querySelector('[data-location-level]').value;
                        item(location.closest('label').querySelector('span').textContent,
                            [selected(location), level && 'Nivel ' + level, minimum && 'Mínimo ' + minimum].filter(Boolean).join(' · '));
                    }
            }
        }
    }

    function render() {
        const medicine = type().code === 'MEDICINE';
        const order = steps();
        if (medicine || !order.includes(step)) step = 1;
        header.hidden = navigation.hidden = medicine;
        review.hidden = medicine || step !== 4;
        if (actions) {
            actions.hidden = medicine || step !== 4;
            actions.classList.toggle('d-none', actions.hidden);
        }
        root.querySelectorAll('[data-product-step]').forEach(el => {
            el.toggleAttribute('data-step-hidden', !medicine && Number(el.dataset.productStep) !== step);
        });
        if (medicine) {
            error.hidden = true;
            return;
        }
        const position = order.indexOf(step) + 1;
        const total = order.length;
        header.querySelector('[data-product-kind]').textContent = type().name || 'Producto';
        header.querySelector('[data-product-title]').textContent = name.value.trim() || 'Nuevo producto';
        header.querySelector('.medicine-wizard__counter').textContent = 'Paso ' + position + ' de ' + total;
        const progress = header.querySelector('[role="progressbar"]');
        progress.setAttribute('aria-valuemax', total);
        progress.setAttribute('aria-valuenow', position);
        progress.firstElementChild.style.width = (100 * position / total) + '%';
        header.style.setProperty('--product-steps', total);
        for (const target of targets) {
            const number = Number(target.dataset.productTarget);
            target.hidden = !order.includes(number);
            target.classList.toggle('active', number === step);
            target.classList.toggle('is-previous', number < step);
            if (number === step) target.setAttribute('aria-current', 'step');
            else target.removeAttribute('aria-current');
            target.querySelector('.medicine-wizard__step-number').textContent = (order.indexOf(number) + 1) + ' / ' + total;
        }
        back.disabled = step === 1;
        next.hidden = step === 4;
        if (step === 4) summary();
    }

    function go(number) {
        step = number;
        error.hidden = true;
        render();
        header.querySelector('[aria-current="step"]').focus();
    }

    async function send(destination, button) {
        if (form.inert) return;
        const saving = !destination;
        const body = saving ? new FormData(form, button) : new FormData(form);
        if (!saving && destination === 3) {
            for (const input of root.querySelectorAll('[data-product-step="3"] [name]')) body.delete(input.name);
        }
        if (!saving && destination === 2) {
            for (const key of [...body.keys()]) {
                if (key.startsWith('variant[') || key.startsWith('extras[')) body.delete(key);
            }
        }
        error.hidden = true;
        form.inert = true;
        button.classList.add('btn-loading');
        let completed = false;
        try {
            const response = await fetch(saving ? form.action : header.dataset.preview, {
                method: 'POST', body, headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
            });
            if (response.redirected || !response.headers.get('content-type')?.includes('application/json')) {
                throw new Error(saving ? 'No se pudo confirmar el guardado. Revisa el listado antes de repetirlo.' : 'No se pudo validar. Revisa tu sesión e inténtalo de nuevo.');
            }
            const payload = await response.json();
            if (!response.ok || !payload.success) {
                const messages = Object.values(payload.errors || {}).flat();
                throw new Error(messages.join(' ') || payload.message || 'Revisa los datos del producto.');
            }
            if (saving) {
                window.location.assign(payload.redirect_url);
                completed = true;
            } else {
                form.inert = false;
                go(destination);
            }
        } catch (exception) {
            error.textContent = exception.message;
            error.hidden = false;
            error.scrollIntoView({block: 'nearest'});
        } finally {
            if (!completed) form.inert = false;
            button.classList.remove('btn-loading');
        }
    }

    back.onclick = () => go(steps()[steps().indexOf(step) - 1]);
    next.onclick = () => send(steps()[steps().indexOf(step) + 1], next);
    for (const target of targets) target.onclick = () => {
        const destination = Number(target.dataset.productTarget);
        if (destination < step) go(destination);
        else if (destination > step) send(destination, target);
    };
    form.addEventListener('submit', event => {
        if (type().code === 'MEDICINE') return;
        const submitter = event.submitter;
        if (step === 4 && actions?.contains(submitter) && form.hasAttribute('data-ajax-form')) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        if (step !== 4) next.click();
        else if (actions?.contains(submitter)) send(null, submitter);
    });
    return render;
}
