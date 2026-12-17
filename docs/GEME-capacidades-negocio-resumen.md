# GEME: Capacidades del sistema explicadas para el negocio

Este documento describe lo que GEME puede hacer, contado desde el punto de vista
de quien usa la aplicación: el dueño de un negocio, un vendedor, un encargado de
bodega o una persona de administración. Evita a propósito los términos técnicos
(worker, colas, servidor) y explica cada capacidad por el beneficio que aporta.

GEME es un sistema de gestión para pequeños y medianos negocios en Venezuela:
punto de venta, inventario, compras, nómina, contabilidad y producción en un solo
lugar, con soporte para operar en dólares y bolívares al mismo tiempo.

## Vender es fácil, incluso para alguien nuevo

El punto de venta está pensado para que una persona sin experiencia venda desde
el primer día.

- Escaneo de código de barras: al pasar un producto por el lector, el sistema lo
  encuentra aunque el código sea el del fabricante o uno propio del negocio. Si
  el producto tiene varios códigos (por ejemplo, dos proveedores distintos),
  todos apuntan al mismo artículo.
- Descripción y detalle del producto: cada producto puede tener descripción,
  varias imágenes y notas. Un vendedor nuevo que no conoce un artículo escanea el
  código, toca el producto en pantalla y ve de qué se trata, cómo se ve y cuánto
  cuesta. No necesita preguntar a nadie.
- Información de garantía y seriales: si un producto lleva número de serie o
  IMEI, el sistema lo pide al vender y queda registrado con su garantía. Cuando
  un cliente devuelve algo, el sistema ya sabe qué le corresponde.
- Formas de pago mixtas: una venta se puede dividir entre efectivo en dólares,
  efectivo en bolívares (convertido con la tasa del día), punto de venta, pago
  móvil, transferencia y Cashea. El sistema valida que la suma cuadre y guarda
  cada parte por separado.
- Cierre de caja con control: al terminar el turno, el cajero cuenta lo que hay
  en caja por cada forma de pago; el sistema compara contra lo que debía haber y
  muestra la diferencia. Así se detectan faltantes o sobrantes el mismo día.

## Control de inventario que entiende la logística

El inventario no es solo cuánto queda: es también dónde está cada cosa.

- Ubicación física de los productos: cada producto se asigna a un depósito
  (bodega principal, tienda, local secundario) y a una ubicación interna dentro
  del depósito (estante, zona, pasillo). Para la logística esto significa que
  cualquiera puede saber no solo cuántas unidades hay, sino en qué parte del
  local están, sin depender de la memoria de una sola persona.
- Stock por ubicación de venta: el punto de venta muestra el stock del depósito
  de esa tienda y avisa si un producto no tiene existencias en ese depósito.
- Libro de inventario y trazabilidad: cada entrada y salida queda registrada:
  compras, ventas, ajustes y transferencias entre depósitos. Se puede reconstruir
  el historial de cualquier producto.
- Conversión de unidades: el mismo producto puede comprarse por caja y venderse
  por unidad; el sistema convierte y descuenta correctamente.

## Compras a proveedores, claras y completas

- Facturas de compra y notas de débito con el tipo de soporte correcto (factura fiscal o nota de
  entrega), con varios productos por factura y con costo por unidad.
- Tasa BCV según fecha de emisión y fecha de pago: si una factura o nota de débito se carga días
  después de emitida (o se registra un pago atrasado), el sistema toma automáticamente la tasa BCV
  correspondiente a la fecha del documento y nunca la reemplaza por error con la tasa de hoy.
- Facturas de proveedor recurrentes: los gastos que se repiten cada mes se
  registran una vez y el sistema los vuelve a proponer usando la tasa de su fecha de emisión.
- Pagos a proveedores y cuentas por pagar: se sabe a quién se le debe, cuánto y
  desde cuándo.

## Producción y costos: saber cuánto cuesta hacer las cosas

Para panaderías, restaurantes y talleres:

- Recetas y listas de materiales: se define qué ingredientes o componentes lleva
  cada producto elaborado.
- Cálculo de costos de producción: el sistema combina el costo de los
  ingredientes con la producción, para que el precio de venta tenga base real y
  no una estimación a ojo.
- Descuento automático de materia prima: al vender un producto elaborado, se
  descuenta del inventario lo que realmente consumió, no solo el producto final.

## Personas: nómina, empleados y clientes

- Nómina: se llevan los empleados, sus tipos de salario, los períodos de pago y
  las corridas de nómina. La nómina convive con el resto de la contabilidad.
- Clientes y proveedores como fichas de contacto, con su historial.
- Registro de clientes desde un portal público, sin que el administrador cargue
  los datos a mano.
- Roles y permisos: administrador, supervisor, cajero, vendedor, almacenista,
  despachador y contable. Cada uno ve solo lo que le corresponde. Decisiones
  delicadas, como vender con nota de entrega sin facturar o anular una venta,
  quedan reservadas a gerencia o supervisión.

## Números para decidir: analíticas y contabilidad

- Tablero general del negocio: ventas del día, del mes, utilidad y estado del
  inventario en una sola pantalla.
- Reportes de ventas por período, por producto y por vendedor.
- Contabilidad y libro fiscal: los movimientos de venta y compra alimentan el
  libro; los documentos fiscales se llevan en cola de emisión según el medio
  fiscal que tenga configurado el negocio.
- Gastos con categorías, separando lo del negocio de lo personal si se desea.
- Cuentas por pagar y cobrar, con indicadores de vencimientos.

## Posventa que cuida al cliente

- Devoluciones y RMA: el cliente trae un producto con falla; el sistema revisa
  la garantía por línea de venta, controla qué se puede reembolsar y genera un
  comprobante.
- Notas de crédito para devoluciones ya facturadas.
- Preventas, presupuestos y pedidos en línea sin registro: el cliente arma su pedido o presupuesto
  desde el catálogo web (`/catalogo` o `/pedido`), elige retiro en tienda o delivery, y confirma por WhatsApp.
- Portal público de reporte de Pago Móvil (`/pagar`): el cliente consulta su saldo exacto en bolívares
  (tasa BCV), copia los datos del comercio con un clic y reporta su referencia. El sistema bloquea
  referencias repetidas y el cajero aprueba el abono en caja con un solo clic.

## Pensado para el contexto venezolano

- Doble moneda: precios en dólares y cobros en bolívares con la tasa del día.
  El efectivo en bolívares se cuenta en bolívares y se convierte al cerrar caja.
- Tasa BCV automática e histórico diario: el sistema sincroniza automáticamente la tasa oficial
  del BCV todos los días hábiles (manteniendo la última tasa hábil en fines de semana y feriados),
  permite importar el histórico de fechas pasadas y corregir cualquier fecha manualmente sin alterar
  la tasa vigente del punto de venta.
- Modo Pre-fiscal y Modo Fiscal (SENIAT): un negocio informal puede empezar hoy en Modo Pre-fiscal
  (sin exigir RIF y emitiendo comprobantes internos claramente marcados «sin validez fiscal») y,
  cuando se formalice ante el SENIAT, pasar a un entorno Fiscal desde cero conservando su catálogo
  y su inventario inicial.
- Venta sin conexión constante garantizada: los cobros y la información quedan
  guardados de forma segura aunque falle la electricidad o el internet, y el
  negocio puede seguir trabajando; cuando la conexión vuelve, todo queda
  sincronizado y registrado. Esto significa que un corte de luz ya no implica
  perder una venta ni los datos del día.
- Copias de seguridad del sistema administradas por la aplicación.

## Adaptable a cada cliente

- Traducción automática de nombres de producto al chino (y edición manual si el
  cliente prefiere ajustar la traducción): útil para negocios que compran a
  proveedores chinos o que atienden clientes que leen en ese idioma.
- Variants e imágenes múltiples: un mismo producto puede tener versiones (talla,
  color, presentación), cada una con sus propias fotos, precio y stock.
- Catálogo público listo para WhatsApp Business, Instagram y QR: muestra precios en USD y
  referencia automática en Bs (BCV), disponibilidad («Disponible», «Bajo pedido» o «Agotado»),
  vista previa con foto y precio al compartir enlaces en WhatsApp, código QR general y por producto,
  control en 1 clic de qué productos y categorías son visibles en la web (sin quitarlos del TPV) y
  enlace automático compatible con el Catálogo de WhatsApp Business / Meta Commerce Manager.
- Prendas de garantía, etiquetas y códigos de barras imprimibles.
- Funciones que crecen con el negocio: el sistema está organizado en módulos
  (venta, inventario, compras, producción, nómina, contabilidad), así que un
  cliente puede empezar solo con el punto de venta e ir activando el resto según
  lo necesite, incluyendo el seguimiento de producción.

## Resumen en una frase

GEME le permite a un negocio pequeño o mediano operar como uno grande: vender
rápido y sin errores aunque cambien las formas de pago o la moneda, saber siempre
qué tiene, dónde lo tiene y cuánto le cuesta, pagar correctamente a su gente, y
tomar decisiones con números, sin depender de cuadernos ni de la memoria de una
sola persona.
