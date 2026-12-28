// Keep all steps in one form so new variants and branch settings survive navigation.
export function productWizard({root, form, type, field, find}) {
    const header = find('[data-product-wizard]');
    const navigation = find('[data-product-navigation]');
    const back = find('[data-product-back]');
    const next = find('[data-product-next]');
    const nextLabel = next.innerHTML;
    const review = find('[data-product-review]');
    const error = find('[data-product-error]');
    const actions = form.querySelector('[data-product-form-actions]');
    const targets = [...header.querySelectorAll('[data-product-target]')];
    const standardEditor = root.dataset.standardProductEditor === '1';
    const tracksStock = () => type().tracks_inventory && type().code !== 'SERVICE';
    const steps = () => [1, 2, 4];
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
        const heading = add(review, 'div', 'medicine-summary__heading');
        add(heading, 'span', 'medicine-summary__eyebrow', 'Resumen del producto');
        add(heading, 'h2', 'h3 mb-1', name.value.trim() || 'Producto sin nombre');
        add(heading, 'p', 'text-secondary mb-0', 'Datos generales y variantes comerciales.');

        const general = add(review, 'article', 'medicine-summary__form');
        const generalTop = add(general, 'div', 'd-flex flex-wrap align-items-center justify-content-between gap-2');
        add(generalTop, 'h3', 'h4 mb-0', 'Datos generales');
        const editGeneral = add(generalTop, 'button', 'btn btn-sm btn-outline-primary', 'Editar');
        editGeneral.type = 'button';
        editGeneral.onclick = () => go(1);
        const generalDetails = add(general, 'div', 'medicine-summary__details');
        const item = (container, label, value) => {
            if (!value) return;
            const line = add(container, 'span', 'text-break');
            add(line, 'strong', '', label + ': ');
            line.append(value);
        };
        item(generalDetails, 'Tipo', type().name);
        item(generalDetails, 'Categoría', selected(form.elements.category_id));
        item(generalDetails, 'Subcategorías', selected(find('#subcategory_id')));

        const section = add(review, 'article', 'medicine-summary__form');
        add(section, 'h3', 'h4 mb-1', 'Variantes comerciales');
        const list = add(section, 'div', 'medicine-summary__variants');
        const priceText = value => Number(value) > 0 ? 'Bs ' + Number(value).toFixed(2) : 'Sin precio';
        function variantCard({title, barcode, price, purchase, base, edit, persistedReady, incomeUrl, incomeIndex}) {
            const card = add(list, 'div', 'medicine-summary__variant');
            const top = add(card, 'div', 'd-flex flex-wrap align-items-center justify-content-between gap-1');
            add(top, 'strong', '', title || 'Variante sin nombre');
            const controls = add(top, 'div', 'd-flex align-items-center gap-2 ms-auto');
            // Match ProductVariant::readyForSale for non-medicine products.
            const ready = persistedReady ?? (Number(price) > 0 && (!tracksStock() || !!base));
            add(controls, 'span', 'badge ' + (ready ? 'bg-success-lt' : 'bg-warning-lt'), ready ? 'Configurada' : 'Borrador');
            const button = add(controls, 'button', 'btn btn-sm ' + (ready ? 'btn-outline-primary' : 'btn-primary'), ready ? 'Editar' : 'Configurar');
            button.type = 'button';
            button.setAttribute('aria-label', (ready ? 'Editar ' : 'Configurar ') + (title || 'variante'));
            button.onclick = edit;
            if (ready && root.dataset.canEnterInventory === '1' && tracksStock()) {
                if (incomeUrl) {
                    const income = add(controls, 'a', 'btn btn-sm btn-outline-success', 'Ingresar inventario');
                    income.href = incomeUrl;
                    income.target = '_blank';
                    income.rel = 'noopener';
                } else if (incomeIndex !== undefined) {
                    const income = add(controls, 'button', 'btn btn-sm btn-outline-success', 'Ingresar inventario');
                    income.type = 'button';
                    income.title = 'Guarda el producto y abre el ingreso de esta variante';
                    income.onclick = () => {
                        const tab = window.open('', '_blank');
                        if (!tab) {
                            error.textContent = 'Permite las ventanas emergentes para abrir el ingreso de inventario.';
                            error.hidden = false;
                            return;
                        }
                        send(null, income, incomeIndex, tab);
                    };
                }
            }
            const details = add(card, 'div', 'medicine-summary__details');
            if (barcode) item(details, 'Código de barras', barcode);
            if (tracksStock()) {
                item(details, 'Compra', purchase || 'Sin configurar');
                item(details, 'Unidad base', base || 'Sin configurar');
            }
            item(details, 'Precio', priceText(price));
        }
        const rows = [...root.querySelectorAll('[data-extra]')];
        const savedRows = [...root.querySelectorAll('[data-standard-variant]')];
        if (standardEditor) {
            for (const row of savedRows) variantCard({
                title: row.dataset.name, barcode: row.dataset.barcode, price: row.dataset.price,
                purchase: row.dataset.purchase, base: row.dataset.base, persistedReady: row.dataset.ready === '1', incomeUrl: row.dataset.incomeUrl,
                edit: () => { go(2); row.querySelector('[data-standard-edit]').click(); },
            });
            if (!savedRows.length) add(list, 'p', 'text-secondary mb-0', 'Este producto aún no tiene variantes.');
        } else if (rows.length) {
            for (const [index, row] of rows.entries()) {
                const purchase = row.querySelector('[data-extra-purchase]');
                const base = row.querySelector('[data-extra-base]');
                variantCard({
                    title: row.querySelector('[data-extra-name]').value.trim(),
                    barcode: row.querySelector('[data-extra-barcode]').value.trim(),
                    price: row.querySelector('[data-extra-price]').value,
                    purchase: selected(purchase), base: selected(base), incomeIndex: index,
                    edit: () => { go(2); row.querySelector('[data-edit-extra]').click(); },
                });
            }
        } else {
            variantCard({
                title: field('name').value || 'Principal', barcode: field('barcode').value,
                price: field('price').value, purchase: selected(field('purchase_id')), base: selected(field('base_id')),
                edit: () => { go(2); find('[data-primary-open]')?.click(); },
            });
        }

    }

    function render() {
        const medicine = type().code === 'MEDICINE';
        const order = steps();
        if (medicine || !order.includes(step)) step = 1;
        header.hidden = navigation.hidden = medicine;
        review.hidden = medicine || step !== 4;
        if (actions) {
            actions.hidden = true;
            actions.classList.toggle('d-none', actions.hidden);
        }
        root.querySelectorAll('[data-product-step]').forEach(el => {
            const inPrimaryDialog = el.closest('[data-primary-dialog]');
            const productStep = Number(el.dataset.productStep) === 3 ? 2 : Number(el.dataset.productStep);
            const hiddenLegacy = standardEditor && !el.matches('[data-standard-variant-list]') && [2, 3].includes(Number(el.dataset.productStep));
            el.toggleAttribute('data-step-hidden', !medicine && (hiddenLegacy || (!inPrimaryDialog && productStep !== step)));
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
        next.hidden = false;
        next.innerHTML = step === 4 ? 'Terminar' : nextLabel;
        if (step === 4) summary();
    }

    function go(number) {
        step = number;
        error.hidden = true;
        render();
        header.querySelector('[aria-current="step"]').focus();
    }

    async function send(destination, button, incomeIndex = null, incomeTab = null) {
        if (form.inert) { incomeTab?.close(); return; }
        if (find('[data-extras]') && destination === 4 && !root.querySelector('[data-extra]')) {
            error.textContent = 'Agrega al menos una variante comercial antes de continuar.';
            error.hidden = false;
            error.scrollIntoView({block: 'nearest'});
            return;
        }
        const saving = !destination;
        const body = saving && button?.type === 'submit' ? new FormData(form, button) : new FormData(form);
        if (standardEditor) {
            for (const key of [...body.keys()]) if (key.startsWith('variant[')) body.delete(key);
        }
        if (incomeIndex !== null) { body.set('income', '1'); body.set('income_extra_index', String(incomeIndex)); }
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
                if (incomeTab) {
                    incomeTab.opener = null;
                    const url = new URL(payload.redirect_url, window.location.origin);
                    url.searchParams.set('from_summary', '1');
                    incomeTab.location.assign(url.toString());
                    window.location.assign(payload.return_url);
                } else window.location.assign(payload.redirect_url);
                completed = true;
            } else {
                form.inert = false;
                go(destination);
            }
        } catch (exception) {
            incomeTab?.close();
            error.textContent = exception.message;
            error.hidden = false;
            error.scrollIntoView({block: 'nearest'});
        } finally {
            if (!completed) form.inert = false;
            button.classList.remove('btn-loading');
        }
    }

    back.onclick = () => go(steps()[steps().indexOf(step) - 1]);
    next.onclick = () => send(step === 4 ? null : steps()[steps().indexOf(step) + 1], next);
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
