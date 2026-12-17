# Procedimiento operativo: Activación Fiscal y Apertura desde Cero (GEME)

Esta guía documenta el flujo oficial de **Quorix Tech** para migrar a un comercio que venía usando GEME de forma informal (o en etapa pre-fiscal) hacia una **empresa formalizada ante el SENIAT**, arrancando con libros y ventas en cero **sin perder su catálogo, fotos, códigos de barras ni inventario físico**.

---

## 1. Principio técnico y cumplimiento SENIAT

- GEME distingue explícitamente dos modos en **Administración → Datos de la empresa** (`/settings/company`):
  - **Modo Pre-fiscal (`pre_fiscal`):** pensado para comercios informales o en etapa previa a formalización. Permite operar sin RIF obligatorio, imprime los tickets del TPV como **«COMPROBANTE INTERNO · SIN VALIDEZ FISCAL»**, pausa la emisión fiscal externa (`FiscalManager::enabled() === false`) y muestra el distintivo `MODO PRE-FISCAL` en el panel.
  - **Modo Fiscal (`fiscal`):** empresa formalizada ante el SENIAT (RIF obligatorio, emisión fiscal y libros activos).
- El cliente **no** tiene acceso a CapRover ni existe dentro de GEME un botón para borrar ventas o libros fiscales en producción.
- La transición de etapa informal → formal se realiza creando una **base de datos nueva y limpia**, archivando la base informal por separado y cargando únicamente los **datos maestros y el inventario inicial de apertura** con fecha del día de inicio formal.
- Así la empresa formal arranca con:
  - **0 ventas** (`orders`), **0 turnos de caja** (`cash_shifts`), **0 pagos** (`payments`), **0 facturas de compra viejas** y **0 gastos previos**.
  - **Libro fiscal** (`fiscal_ledgers`) en cero, con su cadena de integridad (`hash-chain`) iniciando limpiamente desde el documento #1.
  - **Inventario inicial** fechado el día de la apertura (base para el Libro de Entradas y Salidas de Inventario, Art. 177 RLISR).

---

## 2. Procedimiento paso a paso (Opción 1 · Servicio gestionado por Quorix Tech)

### Paso 1 — Requisitos previos con el cliente
Confirmar antes de iniciar la ventana de migración:
- Fecha oficial de apertura fiscal acordada con el contador.
- Datos fiscales definitivos: **RIF jurídico**, razón social, domicilio fiscal y régimen fiscal.
- Datos de emisión fiscal: imprenta digital autorizada / medio de emisión (si aplica).
- Datos comerciales vigentes: número de **WhatsApp Business** y cuenta jurídica de **Pago Móvil** (banco receptor, RIF, teléfono, titular).
- Confirmar que no hay turnos de caja abiertos ni pedidos pendientes sin cerrar en la etapa informal.

### Paso 2 — Respaldo y archivado de la etapa informal
1. En la instancia informal de GEME, entrar como **Admin** → **Administración → Respaldo de base de datos** (`/backup/database`) y descargar el respaldo completo.
2. Guardar el respaldo en el archivo histórico de Quorix Tech / entrega al cliente (identificado con nombre del comercio, fecha de cierre informal y etiqueta `PRE-FISCAL`).

### Paso 3 — Exportación del catálogo e inventario actual
1. En la instancia informal, ir a **Administración → Tienda en línea → Catálogo WhatsApp Business / Traspaso** (`/catalog/transfer`).
2. Marcar **Incluir imágenes** y descargar el paquete **`.zip`** (`catalogo_YYYYMMDD_HHMMSS.zip`).
   - Incluye: categorías, productos, variantes, SKUs, códigos de barras, precios, costos, fotos y existencias actuales.
3. Tomar nota de los datos que hoy no viajan dentro del ZIP (para reconfigurarlos en el Paso 5):
   - Logo / tema de colores (`/settings/appearance`).
   - Usuarios y roles del personal (`/users`).
   - Depósitos / ubicaciones adicionales (`/warehouses`, `/locations`) y fichas clave de proveedores/clientes si se requieren desde el día 1.

### Paso 4 — Aprovisionamiento del entorno formal limpio en CapRover
1. En **CapRover** (`captain.quorixtech.eu`), crear una **nueva base de datos** para la etapa formal (o una nueva app + BD dedicada si el cliente cambia de dominio/subdominio).
2. Actualizar `DB_DATABASE` (y credenciales si corresponde) en **Configuraciones de la App** y reiniciar/desplegar.
   - El `Dockerfile` ejecuta automáticamente las migraciones (`php artisan migrate --force`), limpia cachés (`view:clear`, `route:clear`, `config:clear`) y asegura el enlace `storage:link`.
3. Verificar que los volúmenes persistentes estén montados correctamente (`storage/app`, `storage/logs`, `storage/framework`) según [caprover-almacenamiento-imagenes.md](caprover-almacenamiento-imagenes.md).

### Paso 5 — Configuración formal e importación del inventario inicial
1. Iniciar sesión como **Admin** en la instancia formal nueva y configurar:
   - **Datos fiscales (SENIAT)** (`/settings/company`): nuevo RIF, razón social, dirección y régimen.
   - **Medio de emisión fiscal** (`/settings/fiscal`): imprenta digital / configuración fiscal.
   - **Tasa BCV** (`/settings/bcv`): activar actualización automática y pulsar **Importar histórico (últimos 365 días)**.
   - **Apariencia** (`/settings/appearance`): nombre comercial, logo y esquema de colores.
   - **Pedidos y encargos** (`/pedidos`): guardar WhatsApp Business y datos de Pago Móvil del comercio.
   - **Usuarios** (`/users`): crear cuentas del personal con sus roles correspondientes.
2. Ir a **`/catalog/transfer`** → **Importar**:
   - Subir el `.zip` exportado en el Paso 3.
   - Ejecutar primero con **Solo simular** y revisar que no haya errores.
   - Ejecutar la importación definitiva marcando **Importar también las existencias** (esto registra el inventario inicial en el almacén principal con fecha de apertura).

### Paso 6 — Checklist de verificación antes de entregar al cliente
- [ ] **Ventas, caja y libro fiscal en cero:** comprobar `/fiscal-ledger`, `/reports/sales` y `/pedidos` vacíos.
- [ ] **Catálogo e imágenes intactos:** abrir `/catalogo` y verificar fotos, precios USD + Bs (BCV) y visibilidad (`show_in_catalog`).
- [ ] **Stock inicial verificado:** revisar `/stock` y `/libro-inventario`.
- [ ] **Prueba de emisión / TPV:** confirmar que la caja abre bien y que el RIF/razón social aparecen correctos en los comprobantes.
- [ ] **WhatsApp Business y `/pagar`:** comprobar botones de WhatsApp, `/catalogo/feed/meta.csv` y `/pagar`.

---

## 3. Evolución futura (Opción 2 · Autoservicio irreversible)

Cuando el volumen de clientes en transición informal → formal lo justifique, este mismo proceso podrá evolucionar a un flujo guiado sin intervención de CapRover:
1. **Ampliar `/catalog/transfer`** para incluir opcionalmente proveedores, clientes, empleados, depósitos y ajustes de marca en el paquete de apertura.
2. **Bandera irreversible `fiscal_formalized`** (solo disponible mientras el comercio esté en modo pre-fiscal y con `0` documentos fiscales emitidos por imprenta autorizada):
   - Exige descargar el respaldo completo antes de continuar.
   - Solicita RIF definitivo y confirmación con contraseña de Admin.
   - Reinicia tablas transaccionales, genera asiento de inventario inicial y **bloquea/oculta la opción permanentemente** una vez formalizada la empresa.
