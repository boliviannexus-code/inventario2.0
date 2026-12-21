const currency = new Intl.NumberFormat('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const precise = new Intl.NumberFormat('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 6 });
const margin = new Intl.NumberFormat('es-BO', { style: 'percent', maximumFractionDigits: 2 });
const money = (value, exact = false) => value === null ? 'Pendiente' : 'Bs ' + (exact ? precise : currency).format(value);
const cents = input => input.value && input.validity.valid ? Math.round(input.valueAsNumber * 100) : null;

function plural(word) {
    return ({unidad: 'unidades', 'blíster': 'blísteres', 'unidad internacional': 'unidades internacionales'})[word]
        || (/[aeiouáéó]$/i.test(word) ? word + 's' : word);
}

function units(pack) {
    const base = (pack.baseName || 'unidad').toLocaleLowerCase('es');
    const name = pack.packName || pack.unit.replace(/\s*[x×]\s*\d+.*$/i, '');
    return {base, unit: name.toLocaleLowerCase('es')};
}

export function describePack(pack) {
    const {base} = units(pack);
    const name = pack.packName || pack.unit.replace(/\s*[x×]\s*\d+.*$/i, '');
    return pack.factor === 1 ? name : name + ' de ' + pack.factor + ' ' + plural(base);
}

export function setCostMode(line, total, convert = false) {
    const {row, fields:f} = line;
    const count = f.package_quantity.valueAsNumber;
    if (convert) {
        const from = total ? f.unit_price : f.line_total;
        const to = total ? f.line_total : f.unit_price;
        const amount = cents(from);
        const original = line.originalTotal;
        if (total && original && count === original.count && amount === original.rounded) {
            to.value = (original.amount / 100).toFixed(2);
        } else {
            to.value = amount === null || !count || !f.package_quantity.validity.valid ? '' : ((total ? count * amount : Math.round(amount / count)) / 100).toFixed(2);
        }
        line.originalTotal = !total && count && amount % count ? {count, amount, rounded: Math.round(amount / count)} : null;
    }
    row.querySelector('[data-cost-mode]').value = total ? 'total' : 'unit';
    f.unit_price.disabled = f.unit_price.hidden = total;
    f.line_total.disabled = f.line_total.hidden = !total;
}

export function renderCost(line) {
    const {row, fields:f, pack} = line;
    const {base, unit} = units(pack);
    const text = (selector, value) => { row.querySelector('[data-' + selector + ']').textContent = value; };
    const count = f.package_quantity.validity.valid ? f.package_quantity.valueAsNumber : 0;
    const total = !f.line_total.disabled;
    const entered = cents(total ? f.line_total : f.unit_price);
    const amount = entered === null ? null : total ? entered : count ? count * entered : null;
    const cost = total ? (count && entered !== null ? entered / count : null) : entered;
    const received = count * pack.factor;
    const rounded = total && count && entered !== null && entered % count !== 0;
    text('quantity-label', 'Cantidad de ' + plural(unit));
    text('conversion', '1 ' + unit + ' = ' + pack.factor + ' ' + (pack.factor === 1 ? base : plural(base)));
    row.querySelector('[data-cost-mode] option').textContent = 'Por ' + unit;
    text('cost-label', total ? 'Total del producto (Bs)' : 'Costo por ' + unit + ' (Bs)');
    text('last-cost', pack.lastCost == null ? 'Sin compras anteriores en este almacén'
        : 'Último costo por ' + unit + ' en este almacén · ' + (pack.lastRounded ? '≈ ' : '') + money(pack.lastCost));
    text('received', received ? received + ' ' + (received === 1 ? base : plural(base)) : 'Pendiente');
    text('base-label', 'Costo por ' + base);
    text('base-cost', (cost !== null && cost % pack.factor !== 0 ? '≈ ' : '')
        + money(cost === null ? null : cost / 100 / pack.factor, true));
    row.querySelector('[data-pack-summary]').hidden = !total || (pack.factor === 1 && base === unit);
    text('pack-label', 'Costo por ' + unit);
    text('pack-cost', (rounded ? '≈ ' : '') + money(cost === null ? null : cost / 100, true));
    text('subtotal', money(amount === null ? null : amount / 100));
    const original = line.originalTotal;
    if (original && (count !== original.count || entered !== original.rounded)) line.originalTotal = null;
    const rounding = row.querySelector('[data-rounding]');
    rounding.hidden = !line.originalTotal;
    rounding.textContent = line.originalTotal
        ? 'El costo por presentación se redondeó a centavos. Vuelve a «Total del producto» para conservar ' + money(original.amount / 100) + '.'
        : '';

    // The purchase form only reads the current catalog price. No sale price is submitted.
    const direct = Number(pack.salePrice) > 0;
    const sale = Number(direct ? pack.salePrice : pack.baseSalePrice);
    const salePerPack = Math.round(sale * 100) * (direct ? 1 : pack.factor);
    const comparable = salePerPack > 0 && cost !== null;
    const grossMargin = comparable ? (salePerPack - cost) / salePerPack : null;
    text('sale-reference', sale > 0
        ? 'Venta actual por ' + (direct ? unit : base) + ' · ' + money(sale)
            + (comparable ? '   |   Margen bruto estimado · ' + margin.format(grossMargin) : '')
        : 'Sin precio de venta de referencia');
    const warning = row.querySelector('[data-cost-warning]');
    warning.hidden = !comparable || cost <= salePerPack;
    warning.textContent = warning.hidden ? '' : 'El costo supera el precio de venta actual. Revisa la presentación y el importe antes de confirmar.';
    return amount ?? 0;
}
