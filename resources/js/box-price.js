// Keep an explicitly entered box price, while updating calculated prices as inputs change.
export function initBoxPrice(container, {unitPrice, boxUnits, boxPrice}) {
    const unit = container.querySelector(unitPrice);
    const quantity = container.querySelector(boxUnits);
    const total = container.querySelector(boxPrice);
    if (!unit || !quantity || !total || total.dataset.boxPriceInitialized) return;
    total.dataset.boxPriceInitialized = '1';
    const calculated = () => unit.value !== '' && quantity.value !== ''
        ? (Number(unit.value) * Number(quantity.value)).toFixed(2) : '';
    total.dataset.manual = total.value !== '' && (calculated() === '' || Number(total.value) !== Number(calculated())) ? '1' : '';
    const update = () => { if (!total.dataset.manual) total.value = calculated(); };
    unit.addEventListener('input', update);
    quantity.addEventListener('input', update);
    total.addEventListener('input', () => { total.dataset.manual = total.value === '' ? '' : '1'; if (!total.value) update(); });
    update();
}
