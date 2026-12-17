# Ingresos de mercadería

## Operación

En **Inventario → Ingreso → Nuevo ingreso**, el sistema propone el almacén de la caja abierta. Si no hay una caja abierta, propone el último almacén de la sesión o el primero activo. Verifica la sucursal antes de confirmar. General corresponde a una ubicación nula dentro de ese almacén.

- Compra requiere proveedor. El documento es opcional. Se rechaza el mismo documento de otra compra confirmada del proveedor, sin distinguir mayúsculas.
- Inventario inicial solo puede ser el primer movimiento de cada almacén. Los borradores no cuentan como movimientos. Una anulación o un saldo en cero no reabre esta opción. Ajuste positivo exige motivo. Ambos se excluyen del total de compras del panel.
- Busca por nombre o SKU, o escanea el código con Enter. **Configurar unidad** abre la variante en otra pestaña. Al regresar se actualiza el catálogo. Solo pueden configurarla usuarios con permiso de edición.
- El costo sugerido procede de la última compra confirmada de esa presentación en el almacén. Verifica el importe real antes de confirmar. El enlace para revisar precios abre la ficha del producto con permiso products.update.
- Un borrador requiere al menos un producto, presentación y cantidad. El autor puede editarlo o eliminarlo. Una confirmación requiere compras completas y reutiliza la clave UUID del formulario incluso si se reenvía. Un borrador reserva un correlativo. Las eliminaciones lógicas conservan esa reserva.
- Los permisos existentes purchases.view, purchases.create y purchases.void controlan consultas, registro y anulaciones. Las operaciones de venta conservan los permisos del POS.

## Lotes y vencimiento

Copia el número tal como está impreso. La identidad incluye el producto de la empresa y su variante. Al recibir un mismo lote en otra ubicación o a otro costo se reutiliza el registro. Si se controla solo el vencimiento se agrupan las partidas por fecha, sin inventar un número.

Ingresa AAAA-MM-DD cuando se conoce el día. Usa AAAA-MM solo cuando la información autorizada del producto permite interpretar el vencimiento al cierre de ese mes. En ese caso se guarda el último día calendario y la marca month_only. Se conserva la precisión en consultas y reingresos. Si el rotulado indica otra regla, verifica el día autorizado antes de ingresar una fecha completa. El sistema no deduce excepciones por medicamento.

El día de vencimiento se incluye. Desde el siguiente día en America/La_Paz, el saldo sigue en inventario y se excluye del POS. La recepción avisa en los 90 días previos. En **Vencimientos** se puede elegir un horizonte de 30, 60 o 90 días y filtrar vencidos. Solo se ofrecen lotes con estado available. El reporte conserva todas las existencias positivas, incluidas las bloqueadas.

En el POS la selección automática consume primero los lotes de vencimiento más próximo y puede completar la venta con varios saldos. Si se selecciona un lote y ubicación concretos, deben cubrir la línea completa. Para entregar varios lotes manualmente se pueden registrar líneas separadas. Cada movimiento de venta queda vinculado a la venta, lote y ubicación. La anulación de venta devuelve las cantidades a los mismos saldos.

## Venta fraccionada

Activa **Permitir venta fraccionada** en la variante y configura la unidad base, las unidades por caja y, si corresponde, las unidades por blíster. En la venta normal elige la presentación junto al producto. En venta rápida pulsa la tarjeta y elige presentación y cantidad. Las opciones muestran precios y capacidades alternativas sobre las mismas existencias.

Al confirmar, FractionalSaleService reserva primero los empaques mayores pedidos y aplica FEFO. Para el mismo vencimiento prioriza los empaques más pequeños que permitan servir la línea. Cada apertura usa StockLedger y queda vinculada a la venta mediante sale_unpack. Los sobrantes conservan lote, ubicación y valor. Una venta anulada devuelve la presentación entregada y mantiene los empaques abiertos.

Por ejemplo, vender tres comprimidos de una caja cerrada de diez blísteres de diez deja nueve blísteres y siete comprimidos sueltos. El inventario queda en 97 unidades base.

## Modelo de datos y valoración

La migración 2026_12_17_000017_inventory_entries amplía purchases e incorpora en purchase_details el costo base, la variante, la ubicación y el lote. Estas tablas cumplen las funciones de inventory_entries e inventory_entry_details. Se reutilizan suppliers, warehouses, branches, warehouse_locations, products, product_types, product_variants, variant_branches, presentations, product_presentations, product_barcodes, inventory_movements, sales, sale_details y la auditoría de la aplicación.

ProductBatch guarda identidad, vencimiento, precisión y estado en product_batches. InventoryStock representa el saldo en inventory_stock. El índice único PostgreSQL NULLS NOT DISTINCT incluye almacén, producto, variante, presentación, factor, lote y ubicación. Los datos históricos se agrupan desde movimientos sin inventar costos ni lotes que falten. La instalación local tenía cero movimientos al migrar.

PurchaseService valida y confirma dentro de una transacción. StockLedger valora y proyecta movimientos mediante eventos de InventoryMovement. Los servicios deben escribir movimientos con Eloquent dentro de transacciones. Las escrituras SQL directas omitirían estos eventos. El almacén se bloquea antes de distribuir saldos. SaleService e InventoryService conservan lote y valor en ventas, traspasos y apertura de empaques. Un traslado a otro almacén recibe en General.

Se conservan las presentaciones enteras del POS. La cantidad base es cantidad recibida por el factor histórico. Para fraccionar se abre la presentación en otra menor configurada. El saldo usa NUMERIC(22,4), los costos comerciales y totales se manejan en centavos y el costo base y promedio se calculan mediante BCMath con 12 decimales. Por almacén y variante el promedio es el valor acumulado dividido entre las unidades base disponibles, sin separar el costo por lote. La salida utiliza dicho promedio y al agotar el saldo consume el valor residual. FEFO gobierna solo la entrega física.

La anulación directa requiere saldo suficiente en cada posición original. Como protección de la valoración se rechaza si hubo movimientos posteriores ajenos al ingreso en la misma variante y almacén. En ese caso se solicita corrección controlada. Los movimientos inversos conservan el historial. El motivo, usuario y fecha quedan en la cabecera.

## Verificación

La suite de Laravel usa PostgreSQL de pruebas. InventoryEntryTest cubre borrador, edición, eliminación, reintento de confirmación, conversión, costos, ubicaciones, mes, vencimiento contradictorio, reversión, aislamiento, duplicados, entradas sin proveedor, FEFO, cuarentena, selección física y anulación. ProductRegistrationTest integra el medicamento, recepción de caja, fraccionamiento, verificación y venta del blíster. También se ejecutan las suites de compras, ventas, inventario y seguridad.

## Archivos del módulo

- `app/Http/Controllers/Web/AdminDataTableController.php`
- `app/Http/Controllers/Web/DashboardController.php`
- `app/Http/Controllers/Web/PosController.php`
- `app/Http/Controllers/Web/PurchaseController.php`
- `app/Http/Controllers/Web/SaleController.php`
- `app/Http/Requests/StorePosSaleRequest.php`
- `app/Http/Requests/StorePurchaseRequest.php`
- `app/Models/InventoryMovement.php`
- `app/Models/InventoryStock.php`
- `app/Models/ProductBatch.php`
- `app/Models/Purchase.php`
- `app/Models/PurchaseDetail.php`
- `app/Models/Sale.php`
- `app/Repositories/InventoryMovementRepository.php`
- `app/Services/FractionalSaleService.php`
- `resources/views/pos/index.blade.php`
- `tests/Feature/Products/ProductRegistrationTest.php`
- `app/Services/InventoryService.php`
- `app/Services/PurchaseService.php`
- `app/Services/SaleService.php`
- `app/Services/StockLedger.php`
- `database/migrations/2026_12_17_000017_inventory_entries.php`
- `routes/console.php`
- `routes/web.php`
- `tests/Feature/Purchases/InventoryEntryTest.php`
- `resources/js/app.js`
- `resources/js/inventory-entry.js`
- `resources/views/purchases/create.blade.php`
- `resources/views/purchases/expiries.blade.php`
- `resources/views/purchases/index.blade.php`
- `resources/views/purchases/show.blade.php`
- `resources/views/sales/show.blade.php`
- `docs/ingresos-mercaderia.md`
