// Inherited prices stay visible initially, but follow the new variant's unit price
// until the user explicitly sets a different presentation price.
export function updateFractionPrice(input, quantity, unitPrice, changed, inheritedCommercial) {
    if (!input.dataset.priceInitialized) {
        input.dataset.priceInitialized = '1';
        if (input.value && Number(input.value) !== Number(unitPrice.value) * Number(quantity.value)) {
            input.dataset.manual = 'yes';
            if (inheritedCommercial) input.dataset.inheritedPrice = 'yes';
        }
    }
    if (changed === input) {
        input.dataset.manual = input.value ? 'yes' : '';
        delete input.dataset.inheritedPrice;
    }
    if (changed === unitPrice && input.dataset.inheritedPrice) {
        delete input.dataset.manual;
        delete input.dataset.inheritedPrice;
    }
    if (!input.dataset.manual && !input.disabled) {
        input.value = quantity.value && unitPrice.value ? (quantity.value * unitPrice.value).toFixed(2) : '';
    }
}
