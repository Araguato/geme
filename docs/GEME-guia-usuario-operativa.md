# Guía de Usuario — GEME (Catálogo Público, WhatsApp Business, Pago Móvil, Tasa BCV y Modo Fiscal)

Esta guía práctica explica paso a paso cómo usar las funciones más frecuentes de operación comercial y tienda en línea en **GEME**.

---

## 1. Tasa BCV automática e histórico por fecha (`/settings/bcv`)

Disponible para **Administrador** y **Contable**.

1. **Actualización automática diaria:**
   - En **Configuración → Tasa BCV** (`/settings/bcv`), verifica que el interruptor **Actualizar tasa BCV automáticamente todos los días hábiles** esté encendido.
   - GEME consulta automáticamente la tasa oficial del BCV y, los sábados, domingos y feriados, mantiene vigente la última tasa hábil.
   - Las fechas editadas a mano (*Manual*) nunca son sobrescritas por la sincronización automática.
2. **Importar el histórico del último año (recomendado una vez al iniciar):**
   - Pulsa **Importar histórico (últimos 365 días)** para llenar todas las fechas pasadas. Esto garantiza que cualquier factura o pago de días anteriores tenga su tasa exacta.
3. **Registrar o corregir una fecha puntual:**
   - Elige la **Fecha de la tasa**, escribe el monto en Bs/USD (hasta 6 decimales) y pulsa **Guardar tasa**.
   - Si guardas una fecha pasada o futura (p. ej. la publicada para mañana), **no sobrescribe la tasa vigente de hoy en el TPV**.
   - En la tabla del histórico puedes pulsar **Editar** en cualquier fila para cargarla al formulario en un clic.

---

## 2. Cuentas por Pagar: tasa BCV según fecha de emisión y de pago

1. Al cargar una **Factura de proveedor (`FC`)**, **Nota de débito (`ND`)** o **Nota de crédito (`NC`)** en `/supplier-invoices/create`:
   - Selecciona primero la **Fecha de emisión \*** real del documento (aunque haya sido emitida hace 4 o más días).
   - GEME busca automáticamente en el histórico BCV la tasa vigente de esa fecha (o usa el botón **Usar BCV de fecha** para aplicarla en cualquier momento).
   - Si no hay tasa guardada para una fecha pasada en facturas en Bs, GEME vacía el campo y te avisa para que la escribas o importes el histórico (nunca guarda en silencio la tasa de hoy por error).
2. Al registrar un **Pago a proveedor** con fecha pasada, GEME también sugiere automáticamente la tasa BCV correspondiente a la **Fecha de pago**.

---

## 3. Catálogo público, visibilidad en 1 clic y Pedidos en línea

Desde el menú **Administración → Tienda en línea** (solo Admin) tienes acceso directo a:
- **Ver catálogo público** (`/catalogo`)
- **Ver pedidos en línea** (`/pedido`)
- **Portal reportar Pago Móvil** (`/pagar`)
- **Catálogo WhatsApp Business / Traspaso** (`/catalog/transfer`)

### Mostrar u ocultar productos o categorías en la web (sin sacarlos del TPV)
- En **Inventario → Categorías** (`/categories`), columna **En catálogo web**: pulsa **Visible / Oculta** para publicar u ocultar una categoría completa (y todos sus productos) del catálogo público, de `/pedido` y del feed de WhatsApp Business sin afectar las ventas en caja.
- En **Inventario → Productos** (`/products`), columna **Catálogo web**: pulsa **Visible / Oculto** para controlar cada producto individualmente (si aparece **Por cat.**, significa que su categoría está oculta).
- Productos con **Controlar inventario desactivado** aparecen como **Bajo pedido** y permiten recibir pedidos en línea aunque no tengas stock físico en almacén.

### Compartir por WhatsApp, Instagram y QR
- En `/catalogo`, cada enlace de producto o categoría compartido en WhatsApp muestra automáticamente **foto, título y precio** (en USD y referencia automática en Bs BCV).
- Usa **Compartir / QR** en `/catalogo` para copiar el enlace, mandarlo por WhatsApp o imprimir el código QR del catálogo completo o de una categoría.
- En Instagram (perfil profesional), coloca `https://tu-dominio/catalogo` y `https://tu-dominio/pedido` en los enlaces de tu biografía y en stickers de Historias.

---

## 4. Conectar tu Catálogo a WhatsApp Business (Meta Commerce Manager)

1. Entra a **Administración → Tienda en línea → Catálogo WhatsApp Business / Traspaso** (`/catalog/transfer`).
2. En la tarjeta **Publicar en WhatsApp Business / Instagram (Meta Catalog)**, pulsa **Copiar enlace** (`/catalogo/feed/meta.csv`; si prefieres precios en bolívares a tasa BCV, añade `?currency=VES`).
3. Abre **Meta Commerce Manager** (`business.facebook.com`) y entra al catálogo vinculado a tu cuenta de WhatsApp Business.
4. Ve a **Catálogo → Orígenes de datos → Agregar artículos → Lista de datos (Data feed) → Usar una URL**, pega el enlace y programa la actualización automática diaria (o por hora).

A partir de ahí, cada cambio de precio, foto, disponibilidad o visibilidad (`Visible / Oculto`) en GEME se sincroniza automáticamente con tu Catálogo de WhatsApp Business.

---

## 5. Portal público de reporte de Pago Móvil (`/pagar`)

### Configuración inicial (Admin o Supervisor)
1. Entra a **Ventas → Pedidos y encargos** (`/pedidos`) y baja hasta la tarjeta **Configuración de WhatsApp y Pago Móvil**.
2. Guarda tu **WhatsApp del negocio** y tus datos receptores de Pago Móvil (**Banco receptor**, **RIF/Cédula**, **Teléfono** y **Titular**).

### Flujo del cliente y confirmación en caja
1. Cuando un cliente realiza un pedido en línea (o recibe el enlace con el botón **Copiar enlace de pago** desde `/pedidos/{id}`), entra a `/pagar` con su **N° de pedido + Cédula/RIF**.
2. Ve su saldo pendiente en USD y el **monto exacto en Bs (BCV)**, copia los datos del comercio con **Copiar / Copiar todo** y reporta banco emisor, fecha, cédula, teléfono, referencia y monto.
3. GEME bloquea al instante **referencias repetidas** y marca el pedido en `/pedidos` con el aviso **Pago reportado**.
4. El cajero verifica el ingreso en su banco y pulsa **Confirmar en caja** (1 clic, registra el abono en su turno de caja) o **Rechazar** indicando el motivo (liberando la referencia si el cliente cometió un error de tipeo).

---

## 6. Modo Pre-fiscal vs Modo Fiscal (`/settings/company`)

1. Entra a **Administración → Datos fiscales (SENIAT)** (`/settings/company`).
2. Elige el **Modo de operación**:
   - **Pre-fiscal (comercio informal / etapa previa a formalización):** el RIF es opcional, los tickets del TPV imprimen **`COMPROBANTE INTERNO · SIN VALIDEZ FISCAL`**, la emisión fiscal externa queda pausada y el panel muestra la insignia `MODO PRE-FISCAL`.
   - **Fiscal (empresa formalizada ante el SENIAT):** RIF obligatorio, libros fiscales SENIAT y emisión fiscal activos.
3. Cuando un comercio en etapa pre-fiscal se formalice ante el SENIAT y quiera iniciar desde cero sin ventas anteriores, debe solicitar a **Quorix Tech** el servicio de **Activación Fiscal** (conservando su catálogo, fotos e inventario inicial de apertura).
