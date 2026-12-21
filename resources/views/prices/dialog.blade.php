<dialog class="price-dialog shadow border-0 rounded-3 p-0" aria-labelledby="price-title">
    <form class="p-4" data-price-form>
        @csrf
        <input type="hidden" name="pack_id">
        <div class="d-flex align-items-center justify-content-between">
            <h2 id="price-title" class="h3 mb-0">Calcular precio de venta</h2>
            <button type="button" class="btn-close" data-close-price aria-label="Cerrar"></button>
        </div>
        <div class="text-secondary mb-3 mt-1" data-price-label></div>
        <label class="d-block"><span class="form-label">Margen sobre la venta (%)</span>
            <input class="form-control" name="percentage" type="number" min="0" max="99.99" step="0.01" required>
        </label>
        <div class="form-hint mt-2">Con un costo promedio ponderado de Bs 80 y un margen del 20 %, el precio de venta es Bs 100.</div>
        <div class="rounded-3 p-3 my-3 bg-body-tertiary" aria-live="polite">
            <div class="d-flex justify-content-between"><span>Costo promedio ponderado</span><strong data-value="cost"></strong></div>
            <div class="small text-secondary mb-2" data-value="reference"></div>
            <div class="d-flex justify-content-between"><span>Precio actual</span><span data-value="previous_price"></span></div>
            <div class="d-flex justify-content-between"><span>Antes del redondeo</span><span data-value="unrounded"></span></div>
            <div class="d-flex justify-content-between border-top mt-2 pt-2 text-primary h3"><span>Precio propuesto</span><strong data-value="sale_price"></strong></div>
            <div class="d-flex justify-content-between"><span>Ganancia bruta</span><strong data-value="profit"></strong></div>
            <div class="d-flex justify-content-between"><span>Margen real sobre venta</span><strong data-value="margin"></strong></div>
        </div>
        <div class="alert alert-danger py-2" role="alert" data-price-error hidden></div>
        <p class="text-secondary small">Solo se cambiará el precio general de esta presentación. Las listas especiales y las ventas anteriores se conservan.</p>
        <div class="d-flex gap-2 justify-content-end">
            <button type="button" class="btn" data-close-price>Cancelar</button>
            <button type="submit" class="btn btn-primary" disabled>Aplicar precio</button>
        </div>
    </form>
</dialog>
