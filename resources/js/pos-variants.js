const normalize = text => String(text ?? '').trim().toLocaleLowerCase('es');
const variantLabel = p => p.variantName || '';
export const packLabel = p => [p.variantName, p.name].filter(Boolean).join(' · ');

export function initVariantPicker(product, picker, stock, showPresentations) {
    const search = product.tomselect;
    const variants = picker.tomselect;
    const packs = () => stock[product.value]?.presentations || [];
    const exact = new Map();
    const index = (code, productId, pack) => {
        if (!code) return;
        const key = normalize(code);
        // Never pick one of two products with conflicting codes.
        const previous = exact.get(key);
        if (previous === null || (previous && (previous.productId !== productId || previous.pack !== pack))) {
            exact.set(key, null);
        } else exact.set(key, {productId, pack});
    };
    for (const option of Object.values(search.options)) {
        if (!option.value) continue;
        const all = stock[option.value]?.presentations || [];
        const terms = new Set([option.barcode]);
        if (!all.some(p => p.variant)) index(option.barcode, option.value, null);
        for (const p of all) {
            terms.add(variantLabel(p));
            terms.add(p.ingredients);
            terms.add(p.sku);
            index(p.sku, option.value, null);
            for (const code of p.codes || []) {
                terms.add(code);
                index(code, option.value, p);
            }
            for (const lot of p.lots || []) terms.add(lot.origin);
        }
        option.keywords = [...terms].filter(Boolean).join(' ');
    }
    search.settings.searchField = ['text', 'keywords'];
    let query = '';
    search.control_input.addEventListener('input', () => { query = normalize(search.control_input.value); });
    search.control_input.addEventListener('keydown', event => {
        if (event.key !== 'Enter') return;
        const code = normalize(search.control_input.value);
        const match = exact.get(code);
        if (!match) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        search.close();
        search.setTextboxValue('');
        search.setValue(match.productId, true);
        refresh(code);
    }, true);

    function refresh(term) {
        query = '';
        const all = packs();
        const choices = new Map(all.filter(p => p.variant).map(p => [p.variant, p]));
        variants.clear(true);
        variants.clearOptions();
        for (const p of choices.values()) variants.addOption({value: String(p.variant), text: variantLabel(p)});
        variants.settings.placeholder = choices.size ? 'Elegir variante' :
            !product.value ? 'Selecciona producto' : all.length ? 'Sin variantes' : 'Sin existencias';
        variants.inputState();
        if (!choices.size) {
            variants.disable();
            showPresentations(all);
            return;
        }
        variants.enable();
        const scanned = exact.get(term)?.pack;
        const hit = all.includes(scanned) ? scanned : null;
        const sku = [...choices.values()].find(p => normalize(p.sku) === term);
        const matching = [...choices.values()].filter(p => term && normalize(variantLabel(p)).includes(term));
        const chosen = hit || sku || (choices.size === 1 ? all[0] : matching.length === 1 ? matching[0] : null);
        if (chosen) {
            variants.setValue(String(chosen.variant), true);
            showPresentations(all.filter(p => p.variant === chosen.variant), hit);
        } else {
            showPresentations([]);
            variants.focus();
            variants.open();
        }
    }
    picker.addEventListener('change', () => showPresentations(packs().filter(p => String(p.variant) === picker.value)));
    product.addEventListener('change', () => refresh(query));
    refresh('');
}

export function quickVariants(panel, options, packs, describe, refresh) {
    const variants = new Map(packs.filter(p => p.variant).map(p => [p.variant, p]));
    const selector = document.createElement('select');
    selector.className = 'form-select mb-2';
    selector.setAttribute('aria-label', 'Variante');
    for (const p of variants.values()) selector.add(new Option(variantLabel(p), p.variant));
    if (variants.size > 1) panel.append('Variante', selector);
    else if (variants.size === 1) panel.append(variantLabel(packs[0]), document.createElement('br'));
    function update() {
        options.replaceChildren();
        for (const p of packs) {
            if (!variants.size || String(p.variant) === selector.value) options.add(new Option(describe(p), p.id));
        }
    }
    update();
    selector.onchange = () => { update(); refresh(); };
}
