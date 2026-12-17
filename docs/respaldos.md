# Respaldos de PostgreSQL

En **Administración → Respaldos**, pulsa **Crear respaldo ahora**. La creación es manual. El historial muestra la fecha, el tamaño y un resumen SHA-256 de cada archivo. Descarga una copia y guárdala en un lugar protegido fuera del servidor. La eliminación individual y la selección múltiple requieren confirmación.

## Alcance y acceso

Se respalda toda la base de datos configurada para Inventario, incluidas todas las empresas y sucursales. Las imágenes, los adjuntos, el código, los roles del servidor PostgreSQL y el archivo de entorno se deben conservar aparte. El archivo SQL comprimido contiene datos sensibles y no está cifrado.

El usuario debe estar activo y tener el rol `super_admin`. Con una sola empresa también puede ser el superadministrador de esa empresa. Con varias empresas se requiere un superadministrador global sin empresa asignada. Los permisos `backups.view`, `backups.create`, `backups.download`, `backups.restore` y `backups.delete` controlan las acciones disponibles.

## Recuperación

1. Detén temporalmente las operaciones que escriban en la base, incluidos los procesos en segundo plano. El módulo serializa las operaciones de respaldo en este servidor, pero las ventas y compras siguen funcionando.
2. Selecciona **Restaurar** en el historial o **Subir para restaurar** para una copia descargada de Inventario. Comprueba la fecha y confirma que quieres reemplazar los datos de todas las empresas.
3. Antes de aplicar el respaldo, el sistema genera y verifica una copia preventiva. Valida la firma del SQL y ejecuta la restauración y la comprobación de tablas dentro de una sola transacción. PostgreSQL revierte los cambios ante un error de SQL. Si se interrumpe la conexión, comprueba el estado antes de reintentar. La copia preventiva permanece en el historial.
4. Revisa los usuarios, las empresas, los productos y los últimos movimientos. Para volver al estado previo, elige la copia preventiva del historial. Si el respaldo corresponde a una versión anterior del proyecto, revisa las migraciones pendientes antes de reanudar la operación.

## Configuración

El directorio privado predeterminado es `storage/app/private/backups/database`. El contenedor de la aplicación ya incluye `pg_dump` y `psql`. El servidor necesita espacio temporal para el SQL sin comprimir. Los límites de tamaño y los ejecutables se configuran en `config/backups.php` y `.env.example`. Los límites de PHP y del servidor web también aplican a las subidas.

Para verificar un archivo se usa `BACKUP_SIGNING_KEY` o, si está vacía, `APP_KEY`. Guarda la clave original de forma segura y separada de los respaldos. Al cambiar de servidor o rotar la clave, conserva el valor que se usó al generar cada copia. Para recuperar una copia antigua, usa ese mismo valor en `BACKUP_SIGNING_KEY` en el entorno de recuperación. La interfaz rechaza archivos modificados, archivos de IPT y volcados sin firma.
