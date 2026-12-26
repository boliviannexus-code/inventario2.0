# Ingresos de mercadería

## Operación

En **Inventario → Ingreso → Nuevo ingreso**, el sistema propone el almacén de la caja abierta. Si no hay una caja abierta, propone el último almacén de la sesión o el primero activo. Verifica la sucursal antes de confirmar. General corresponde a una ubicación nula dentro de ese almacén.

- Para confirmar una compra se elige un laboratorio o distribuidor activo de la empresa. En borradores, inventario inicial y ajustes positivos la selección es opcional. El documento es opcional y no puede repetirse en otra compra confirmada del mismo laboratorio o distribuidor, sin distinguir mayúsculas.
- Inventario inicial solo puede ser el primer movimiento de cada almacén. Los borradores no cuentan como movimientos. Una anulación o un saldo en cero no reabre esta opción. Ajuste positivo exige motivo. Ambos se excluyen del total de compras del panel.
- Busca por nombre o SKU, o escanea el código con Enter. **Configurar unidad** abre la variante en otra pestaña. Al regresar se actualiza el catálogo. Solo pueden configurarla usuarios con permiso de edición.
- Cada tarjeta recibe el costo por presentación o el total de esa línea. Por ejemplo, 5 cajas de 100 tabletas a Bs 80 por caja ingresan 500 tabletas a Bs 0,80 y suman Bs 400. Si el documento incluye varios productos, registra el importe que corresponde a cada uno.
- Cuando el total no se divide exactamente en centavos, el importe de la línea se conserva y el costo por presentación se muestra aproximado. El costo base se calcula con el total y la cantidad recibida.
- El margen bruto estimado compara el costo del ingreso con el precio de venta actual de la presentación o su equivalente en unidades base. El aviso por margen negativo es informativo. Registrar una compra conserva los precios de venta del catálogo.
- El costo sugerido procede de la última compra confirmada de esa presentación en el almacén. Verifica el importe real antes de confirmar. El enlace para revisar precios abre la ficha del producto con permiso products.update.
- Antes de guardar o confirmar, el formulario indica qué datos faltan. «Completar ahora» lleva al primer campo pendiente. «Guardar y continuar más tarde» conserva el ingreso en «Mis borradores» sin modificar existencias. El borrador requiere tipo de ingreso, fecha y almacén. Puede guardarse sin productos o con cantidades y costos pendientes. El autor puede retomarlo desde «Nuevo ingreso» o eliminarlo. La confirmación requiere al menos una línea completa y todos los campos obligatorios y reutiliza la clave UUID del formulario incluso si se reenvía. Un borrador reserva un correlativo. Las eliminaciones lógicas conservan esa reserva.
- Los permisos existentes purchases.view, purchases.create y purchases.void controlan consultas, registro y anulaciones. Las operaciones de venta conservan los permisos del POS.

## Presentaciones sugeridas por forma farmacéutica

Al buscar una variante pendiente en **Agregar producto**, abre **Configurar unidad**. En el caso de medicamentos, configura las unidades de compra y base, el precio, las cantidades por empaque y los datos de inventario en **Variantes comerciales**. Comprueba siempre el envase del fabricante.

- Para comprimidos y cápsulas, elige **Unidad** o aplica **Caja x 30** y luego **Blíster x 10**. Si una caja trae 3 blísteres de 10 unidades, registra 30 unidades por caja y 10 por blíster.
- Para inyectables, confirma si recibiste **Ampolla** o **Vial**. Si compras una caja completa, puedes cambiar la unidad de compra a **Caja** e indicar el número de envases.
- Para jarabes y suspensiones se sugiere **Frasco**, para cremas y pomadas **Tubo** y para soluciones oftálmicas **Frasco gotero**.

En **Catálogos → Presentaciones** administra las plantillas de la empresa. Si una presentación anterior indica **Asignar unidad**, edítala para vincular su unidad. Desde el editor de producto también puedes crear una plantilla con el permiso `product-presentations.create`. Selecciona **Aplicar plantilla**, revisa las equivalencias y guarda la variante. Cada variante conserva sus propias cantidades y precios aunque después se modifique o desactive la plantilla.

Solo se ofrecen unidades activas de la empresa. Al guardar, vuelve al ingreso y selecciona la variante configurada. Los productos LINAME ya importados usan las sugerencias sin repetir la importación.

## Actualización en AWS

Despliega el código, incluidas las migraciones `2026_12_21_000009_add_medicine_pack_units.php` y `2026_12_21_000010_add_presentation_templates.php`. Compila los recursos en la etapa de construcción con `npm ci --include=dev` y `npm run build`. Si compilas fuera del servidor, incluye el directorio generado `public/build` en la entrega. En el entorno de la aplicación ejecuta `php artisan migrate --force` y `php artisan view:clear`. No se requiere ejecutar los seeders.

Comprueba en **Catálogos → Unidades** que figuren Vial y Frasco gotero. Abre una variante de Voriconazol y comprueba las opciones sin guardarla. La migración conserva las unidades inactivas y eliminadas. Si alguna sugerencia falta, revisa el catálogo de la empresa.

## Lotes y vencimiento

Copia el número tal como está impreso. La identidad incluye el producto de la empresa y su variante. Al recibir un mismo lote en otra ubicación o a otro costo se reutiliza el registro. Si se controla solo el vencimiento se agrupan las partidas por fecha, sin inventar un número.

Ingresa AAAA-MM-DD cuando se conoce el día. Usa AAAA-MM solo cuando la información autorizada del producto permite interpretar el vencimiento al cierre de ese mes. En ese caso se guarda el último día calendario y la marca month_only. Se conserva la precisión en consultas y reingresos. Si el rotulado indica otra regla, verifica el día autorizado antes de ingresar una fecha completa. El sistema no deduce excepciones por medicamento.

El día de vencimiento se incluye. Desde el siguiente día en America/La_Paz, el saldo sigue en inventario y se excluye del POS. La recepción avisa en los 90 días previos. En **Vencimientos** se puede elegir un horizonte de 30, 60 o 90 días y filtrar vencidos. Solo se ofrecen lotes con estado available. El reporte conserva todas las existencias positivas, incluidas las bloqueadas.

## Variantes y origen en el punto de venta

Busca por nombre comercial, variante, fabricante, principio activo, SKU o código de barras. Si solo queda una variante disponible, el sistema la selecciona automáticamente. Un código de barras exacto permite seleccionar también la presentación. En venta ágil elige la variante desde la tarjeta del producto.

El fabricante de la ficha comercial puede ser distinto del laboratorio o distribuidor que entregó la mercadería. El carrito muestra el origen de cada saldo. Las compras al mismo origen pueden compartir saldo cuando coinciden los demás datos físicos. Los saldos de orígenes diferentes permanecen separados.

En el POS la selección automática consume primero los lotes de vencimiento más próximo y puede completar la venta con varios saldos. Si se selecciona un lote, origen y ubicación concretos, deben cubrir la línea completa. Para entregar varios lotes manualmente se pueden registrar líneas separadas. Cada movimiento de venta queda vinculado a la venta, variante, lote, origen y ubicación. La anulación de venta devuelve las cantidades a los mismos saldos.

## Venta fraccionada

Activa **Permitir venta fraccionada** en la variante y configura la unidad base, las unidades por caja y, si corresponde, las unidades por blíster. En la venta normal elige la presentación junto al producto. En venta rápida pulsa la tarjeta y elige presentación y cantidad. Las opciones muestran precios y capacidades alternativas sobre las mismas existencias.

Al confirmar, FractionalSaleService reserva primero los empaques mayores pedidos y aplica FEFO. Para el mismo vencimiento prioriza los empaques más pequeños que permitan servir la línea. Cada apertura usa StockLedger y queda vinculada a la venta mediante sale_unpack. Los sobrantes conservan lote, origen, ubicación y valor. Una venta anulada devuelve la presentación entregada y mantiene los empaques abiertos.

Por ejemplo, vender tres comprimidos de una caja cerrada de diez blísteres de diez deja nueve blísteres y siete comprimidos sueltos. El inventario queda en 97 unidades base.

## Modelo de datos y valoración

La migración 2026_12_17_000017_inventory_entries amplía purchases e incorpora en purchase_details el costo base, la variante, la ubicación y el lote. Estas tablas cumplen las funciones de inventory_entries e inventory_entry_details. La migración 2026_12_21_000001_add_manufacturer_to_purchases permite elegir entre manufacturer_id y supplier_id en cada ingreso. Se reutilizan manufacturers, suppliers, warehouses, branches, warehouse_locations, products, product_types, product_variants, variant_branches, presentations, product_presentations, product_barcodes, inventory_movements, sales, sale_details y la auditoría de la aplicación.

ProductBatch guarda identidad, vencimiento, precisión y estado en product_batches. InventoryStock representa el saldo en inventory_stock. El índice único PostgreSQL NULLS NOT DISTINCT incluye almacén, producto, variante, presentación, factor, lote, ubicación y origen. La migración 2026_12_21_000002_track_stock_origins identifica el origen histórico cuando los movimientos concilian con el saldo y hay una única fuente comprobable. En los demás casos se muestra «Origen no identificado».

PurchaseService valida y confirma dentro de una transacción. StockLedger valora y proyecta movimientos mediante eventos de InventoryMovement. Los servicios deben escribir movimientos con Eloquent dentro de transacciones. Las escrituras SQL directas omitirían estos eventos. El almacén se bloquea antes de distribuir saldos. SaleService e InventoryService conservan lote y valor en ventas, traspasos y apertura de empaques. Un traslado a otro almacén recibe en General.

Se conservan las presentaciones enteras del POS. La cantidad base es cantidad recibida por el factor histórico. Para fraccionar se abre la presentación en otra menor configurada. El saldo usa NUMERIC(22,4), los costos comerciales y totales se manejan en centavos y el costo base y promedio se calculan mediante BCMath con 12 decimales. Por almacén y variante el promedio es el valor acumulado dividido entre las unidades base disponibles, sin separar el costo por lote. La salida utiliza dicho promedio y al agotar el saldo consume el valor residual. FEFO gobierna solo la entrega física.

La anulación directa requiere saldo suficiente en cada posición original. Como protección de la valoración se rechaza si hubo movimientos posteriores ajenos al ingreso en la misma variante y almacén. En ese caso se solicita corrección controlada. Los movimientos inversos conservan el historial. El motivo, usuario y fecha quedan en la cabecera.

## Verificación

La suite de Laravel usa PostgreSQL de pruebas. InventoryEntryTest cubre borrador, edición, eliminación, reintento de confirmación, conversión, costos, ubicaciones, mes, vencimiento contradictorio, reversión, aislamiento, duplicados, entradas sin origen, compras directas a laboratorios, FEFO, cuarentena, selección física y anulación. ProductRegistrationTest integra el medicamento, recepción de caja, fraccionamiento, verificación y venta del blíster. También se ejecutan las suites de compras, ventas, inventario y seguridad.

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

## Registro de medicamentos por etapas

En Productos → Nuevo producto, al seleccionar el tipo Medicamento se muestran cuatro etapas: medicamento, forma y concentración, variantes comerciales y resumen. Las unidades, precios, presentaciones e inventario se configuran en la tercera etapa; al avanzar se guardan los cambios y el resumen agrupa las variantes por forma y concentración. Se puede guardar como borrador y continuar después. Para registrar otra marca o laboratorio, selecciona la forma y concentración y crea una variante comercial en la tercera etapa. Las variantes pertenecen al mismo producto y tienen nombre comercial, laboratorio, códigos y presentaciones propios. El listado general muestra el producto principal.

En «Fabricante o laboratorio» se puede seleccionar «Genérico». Las variantes cargadas por la importación inicial de LINAME reciben esa opción y el nombre del principio activo; se puede seleccionar un laboratorio concreto al registrar o editar una variante comercial.

La integración de esta jerarquía con los catálogos de ingresos y ventas todavía debe adaptarse antes de utilizarla para operar inventario.

Una formulación vinculada a LINAME conserva protegidos su principio activo, concentración, forma y código ATQ. Las variantes antiguas que no coinciden con la referencia quedan sin agrupar para revisión. En el catálogo, «Sin agrupar: revisar» también puede indicar que faltan datos para identificar la formulación. Las variantes con movimientos no admiten cambios de composición o forma, salvo completar datos cuando antes estaban totalmente vacíos.

Desde el catálogo, «Abrir medicamento» inicia el asistente en los datos generales. «Formas y presentaciones» muestra la información del medicamento y sus formas y concentraciones. Las presentaciones se consultan al desplegar cada forma. «Editar forma y concentración» y «Editar presentaciones» abren directamente la etapa correspondiente; al agregar una forma nueva se proponen los principios activos de la variante principal.
