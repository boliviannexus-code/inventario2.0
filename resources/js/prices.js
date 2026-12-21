export function initPrices() {
    const manager = document.querySelector('#price-manager');
    if (!manager) return;
    const dialog = manager.querySelector('dialog');
    const form = dialog.querySelector('form');
    const apply = form.querySelector('[type=submit]');
    const error = form.querySelector('[data-price-error]');
    const output = form.querySelectorAll('[data-value]');
    const money = new Intl.NumberFormat('es-BO', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const precise = new Intl.NumberFormat('es-BO', {minimumFractionDigits: 2, maximumFractionDigits: 6});
    let timer, version, generation = 0, saving = false;

    async function request(action, current) {
        const body = new FormData(form);
        body.set('action', action);
        if (action === 'apply') body.set('version', version);
        try {
            const response = await fetch(form.action, {method:'POST', body, headers:{Accept:'application/json'}});
            const data = await response.json();
            if (current !== generation) return;
            if (!response.ok) throw new Error(Object.values(data.errors || {}).flat()[0] || data.message);
            if (action === 'apply') {
                sessionStorage.setItem('price-updated', 'Precio aplicado a ' + form.querySelector('[data-price-label]').textContent + ' · Bs ' + money.format(data.sale_price));
                location.reload();
                return;
            }
            for (const el of output) {
                const key = el.dataset.value;
                const value = data[key];
                if (key === 'reference') el.textContent = value;
                else if (key === 'margin') el.textContent = money.format(value) + ' %';
                else el.textContent = value == null ? 'Sin precio' : 'Bs ' + (['sale_price', 'previous_price'].includes(key) ? money : precise).format(value);
            }
            version = data.version;
            apply.disabled = false;
        } catch (exception) {
            if (current !== generation) return;
            saving = false;
            form.inert = false;
            error.hidden = false;
            error.textContent = exception instanceof SyntaxError ? 'No se pudo calcular el precio. Recarga la página.' : exception.message;
        }
    }

    function preview() {
        if (saving) return;
        clearTimeout(timer);
        const current = ++generation;
        version = null;
        apply.disabled = true;
        error.hidden = true;
        output.forEach(el => el.textContent = '—');
        if (!form.checkValidity()) {
            error.textContent = form.elements.percentage.validity.rangeOverflow
                ? 'El margen debe ser menor al 100 %.'
                : 'Indica un porcentaje de 0 a 99,99 con hasta dos decimales.';
            error.hidden = false;
            return;
        }
        timer = setTimeout(() => request('preview', current), 150);
    }

    manager.querySelectorAll('[data-price-open]').forEach(button => button.onclick = () => {
        form.action = button.dataset.url;
        form.elements.pack_id.value = button.dataset.pack;
        form.querySelector('[data-price-label]').textContent = button.dataset.label;
        form.elements.percentage.value = button.dataset.percentage;
        dialog.showModal();
        preview();
    });
    dialog.querySelectorAll('[data-close-price]').forEach(button => button.onclick = () => dialog.close());
    dialog.oncancel = e => { if (saving) e.preventDefault(); };
    form.oninput = preview;
    form.onsubmit = event => {
        event.preventDefault();
        if (!version || saving) return;
        saving = true;
        apply.disabled = true;
        form.inert = true;
        request('apply', generation);
    };
    const message = sessionStorage.getItem('price-updated');
    if (message) {
        sessionStorage.removeItem('price-updated');
        const banner = manager.querySelector('[data-price-success]');
        banner.textContent = message;
        banner.hidden = false;
    }
}
