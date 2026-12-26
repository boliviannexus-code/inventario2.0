<template id="entry-row">
    <article class="entry-line border rounded-3 p-3">
        <header class="d-flex align-items-start flex-wrap gap-2 mb-3">
            <div class="me-auto">
                <h3 class="h4 mb-0" data-product-label></h3>
                <div class="small text-secondary" data-sku></div>
                <input type="hidden" data-field="product_id">
            </div>
            <button type="button" class="btn btn-sm btn-outline-primary" data-copy>Agregar otro lote</button>
            <button type="button" class="btn btn-sm btn-outline-danger" data-remove>Quitar</button>
        </header>
        <div class="row g-2">
            <label class="col-md-6 col-xl-4">
                <span class="form-label">Presentación de compra</span>
                <select data-field="presentation_id" required></select>
                <span class="form-hint" data-conversion></span>
            </label>
            <label class="col-md-6 col-xl-3">
                <span class="form-label" data-quantity-label>Cantidad recibida</span>
                <input data-field="package_quantity" type="number" min="1" step="1" required>
            </label>
            <div class="col-md-12 col-xl-5">
                <div class="row g-2">
                    <label class="col-sm-6">
                        <span class="form-label">Ingresar costo</span>
                        <select class="form-select" data-cost-mode>
                            <option value="unit">Por presentación</option>
                            <option value="total">Total del producto</option>
                        </select>
                    </label>
                    <label class="col-sm-6">
                        <span class="form-label" data-cost-label>Costo (Bs)</span>
                        <input data-field="unit_price" type="number" min="0" max="9999999999.99" step=".01" inputmode="decimal" placeholder="0,00" required>
                        <input data-field="line_total" type="number" min="0" max="9999999999.99" step=".01" inputmode="decimal" placeholder="0,00" required disabled hidden>
                    </label>
                </div>
                <div class="form-hint mt-2" data-last-cost></div>
            </div>
        </div>
        <div class="entry-calculations rounded-2 mt-2 p-3" aria-live="polite">
            <div><span>Ingreso al inventario</span><strong data-received></strong></div>
            <div><span data-base-label></span><strong data-base-cost></strong></div>
            <div data-pack-summary><span data-pack-label></span><strong data-pack-cost></strong></div>
            <div class="ms-md-auto"><span>Subtotal del producto</span><strong class="text-primary" data-subtotal></strong></div>
        </div>
        <div class="small text-warning mt-2" role="status" data-rounding hidden></div>
        <div class="small text-secondary mt-2" data-sale-reference title="Margen bruto estimado = (precio de venta − costo de ingreso) / precio de venta"></div>
        <div class="alert alert-warning mt-2 mb-0 py-2" role="status" data-cost-warning hidden></div>
        <div class="row g-2 mt-1">
            <label class="col-md-4">
                <span class="form-label">Ubicación en almacén</span>
                <select data-field="warehouse_location_id"></select>
            </label>
            <label class="col-md-2">
                <span class="form-label">Nivel</span>
                <select data-field="location_level" disabled><option value="">Seleccionar ubicación</option></select>
            </label>
            <label class="col-md-3" data-batch>
                <span class="form-label">Número de lote</span>
                <input data-field="batch_number" maxlength="255">
            </label>
            <div class="col-md-3" data-expiry>
                <div class="d-flex justify-content-between gap-2">
                    <span class="form-label">Vencimiento</span>
                    <label class="small"><input type="checkbox" data-month-only> Solo mes y año</label>
                </div>
                <input type="date" data-field="expires_on" aria-label="Vencimiento">
                <small class="d-block text-warning" aria-live="polite"></small>
            </div>
        </div>
    </article>
</template>
