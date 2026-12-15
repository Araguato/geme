# GEME: vistas para usuarios novatos

| | |
|---|---|
| **Fecha** | 27 de noviembre de 2026 |
| **Estado** | Propuesta para decidir. No se ha cambiado código |
| **Base** | Chat sobre las pymes venezolanas (27-11-2026) y código de `Araguato/geme`, commit `759abac` |

> **Nota (13-12-2026):** esta propuesta quedó aparcada el 28-11-2026 por decisión del CEO, priorizando las fallas pendientes. Se conserva en `docs/` como referencia para reactivarla. Piezas de la fase 1 ya están implementadas (lector de barras en caja, motivos de salida con lista fija).
>
> **Corrección (14-12-2026):** el eje del modo de interfaz NO es el rol, sino el **perfil del negocio** de la tienda. Una fábrica pequeña con contable interno es un negocio formal y no debe verse como una bodega, aunque su cajera sea un usuario novato. Ver la sección 3.

---

## 1. Qué necesita el usuario (según el chat)

| Realidad diaria | Qué debe ofrecer GEME |
|---|---|
| No hay contador fijo ni costumbre de llevar inventario | Que el inventario salga solo de las tareas normales |
| Cobros por punto, Pago Móvil, divisas y remesas | Cobrar en Bs y $, también mezclado |
| Compras con ticket de punto o nota de débito, sin factura | Cargar la mercancía diciendo qué soporte hay |
| "A la vecina se le da leche y paga después" o no paga | Separar fiado, regalo, consumo y daño |
| Restaurantes que compran arroz, carne, salsa y aceite | Recetas fáciles y comparación con lo contado |
| El corte Z en papel térmico se borra | Cierre de caja guardado y compartible |
| Fallas de luz e internet | Pantalla ligera y salida de contingencia clara |

## 2. Cómo está GEME hoy (comprobado en el código)

| Punto | Estado actual | Efecto en un novato |
|---|---|---|
| Lector de código de barras en la caja | El buscador solo filtra el texto visible; el código no está en ese texto y Enter no agrega nada | Escanear no sirve para vender |
| Moneda en la caja | Total y cobro solo en $; el ticket sí muestra Bs | El cajero calcula aparte |
| Formas de pago | Una por venta; el efectivo es "Efectivo / Dólares físicos" | No hay pago mixto ni efectivo en Bs diferenciado |
| Fiado | No existe (sin cuentas por cobrar) | Vuelve al cuaderno |
| Stock insuficiente | La venta se rechaza si el producto controla existencias | La cola se detiene si no se cargó la compra |
| Salidas sin venta | Tipo "Salida" y motivo en texto libre, prellenado "Compra / entrada" | Regalo, daño y consumo no se distinguen |
| Compra sin factura | Toda compra guardada entra al libro de compras | Un ticket de punto quedaría registrado como documento fiscal |
| "Nota de entrega (sin factura)" | Visible para todo vendedor | Riesgo de ventas sin facturar por error |
| Cierre de caja | Se pide un solo monto; no muestra esperado ni diferencia; finanzas ve los 10 últimos cierres del mes | No reemplaza la costumbre del corte |
| Lista de productos en caja | Muestra depósito, ubicación, categoría y ficha QR | Mucho ruido |
| Estilos y botones | Bootstrap e iconos se cargan desde internet (CDN) | Con mala conexión la pantalla puede verse rota |
| Ya aprovechable | Inicio según rol, "Primeros pasos", tours, tamaño de letra, tema claro, recetas con merma, adjuntos (modelo existente) | Base para el modo sencillo |

## 3. Propuesta: "Modo sencillo"

Es la misma aplicación y los mismos datos, con otra presentación.

### 3.0 Eje principal: el perfil del negocio (corrección del 14-12-2026)

El modo de interfaz se decide por **perfil del negocio**, no por rol y no por tipo de persona. Los dos ejes quedan así:

- **Perfil del negocio** (por tienda, lo fija el Admin): campo de configuración `business_profile`. Determina el modo de interfaz por defecto, el vocabulario, los flujos visibles, los módulos relevantes y los valores por defecto de operación.
- **Rol** (por usuario): sigue mandando exclusivamente para permisos. Ocultar un menú no es una medida de seguridad.
- **Preferencia por usuario** (ajuste fino, opcional): el Admin puede afinar la presentación de un usuario dentro del universo de su perfil. Nunca contradice el perfil; solo afina dentro de él. El dueño de una bodega puede verse el modo profesional; el Admin de una fábrica puede simplificar la vista de inventario de un almacenista.

| Perfil | Modo por defecto | Vocabulario y flujos al frente | Módulos visibles | Ejemplos de valores por defecto |
|---|---|---|---|---|
| Bodega | Sencillo | "Me llegó mercancía", fiado, salió sin venta | Vender, mercancía, fiado, cierre del día, inventario básico | Documento: ticket/nota de entrega; fiado permitido; compras sin factura marcadas |
| Panadería / cocina | Sencillo | Recetas, rendimiento, desarme, merma de producción | Lo anterior + recetas y conteo corto | Salidas por desarme automático |
| Restaurante | Sencillo | Platos, comanda, "¿qué lleva este plato?" | Lo de bodega + cocina | Venta por mesa o mostrador |
| Fábrica pequeña | Profesional | Producción, recetas con consumo por hornada, libro de inventario | Producción, inventario completo, libros, compras con soporte | Documento: factura; contable con su rol |
| Comercio técnico (estado actual de GEME) | Profesional | Seriales/IMEI, garantías, RMA | Todo el sistema actual, sin cambios | Comportamiento actual |

Regla práctica: el rol dice **qué puede hacer** cada persona; el perfil del negocio dice **cómo se ve y qué flujos están al frente** la tienda entera. Una fábrica con contable nunca se ve como bodega; una bodega no necesita entender RIF ni alícuotas para operar.

### 3bis. Origen y terminología: WAWI y GEME (aclaración para documentación y promoción)

**WAWI** (Warenwirtschaft, "gestión de mercancías") fue la aplicación base, Laravel, orientada a la operación diaria de restaurantes y comercios: catálogo, ventas/pedidos con POS, inventario, compras, finanzas y reportes (ver `docs/wawi-descripcion-y-adaptaciones.md`). GEME hereda de esa base y la convirtió en un ERP para pymes venezolanas con fiscalidad (libros, libros SENIAT, integridad, roles, nómina).

Confusión que hay que limpiar en documentación y promoción:

- El "asistente de cocina" proviene de la herencia de restaurante de WAWI, no es un módulo general de GEME. En documentos generales no debe presentarse como funcionalidad del producto, salvo dentro del perfil "restaurante".
- Las **recetas** no son exclusivas de cocina: son el caso general de **fabricación** (materia prima, por ejemplo harina, convertida en producto terminado, por ejemplo pan o torta). El módulo de recetas/lista de materiales incluye el **cálculo automatizado del costo del producto terminado** a partir del costo de sus componentes, con explosión en cascada cuando un componente es a su vez semielaborado. Ese mismo mecanismo sirve para el **ensamblado de una máquina** (componentes → equipo), además de la panadería, la cocina y cualquier producción pequeña.
- Regla de redacción: en documentos y materiales promocionales, hablar de **"Producción / Recetas (materia prima → producto terminado)"** y mencionar panadería, cocina y ensamblaje como casos de uso. Reservar el vocabulario de restaurante y cocina para el perfil "restaurante". Nunca mezclar la marca WAWI con GEME en material de clientes: WAWI es solo antecedente interno.

### 3.1 Inicio

```text
┌──────────────────┬──────────────────┐
│     VENDER       │ LLEGÓ MERCANCÍA  │
├──────────────────┼──────────────────┤
│     FIADO        │ SALIÓ SIN VENTA  │
├──────────────────┼──────────────────┤
│  CERRAR EL DÍA   │    MI NEGOCIO    │
└──────────────────┴──────────────────┘
 Pendiente: tasa BCV · 3 productos por contar · 2 compras sin soporte
```

Cada botón aparece solo si el rol lo permite.

### 3.2 Vender

```text
[ Escanee o escriba el producto______________ ]
[Harina] [Leche] [Café] [Refresco]   ← lo más vendido

 2 x Harina                       $ 2,40
 TOTAL        $ 2,40   |   Bs (tasa BCV del día)

[Efectivo Bs] [Efectivo $] [Punto] [Pago Móvil] [Mixto] [Fiado]
```

- El foco queda en el buscador; el lector agrega con Enter.
- Vuelto calculado en Bs o en $.
- Se guarda cada pago en su moneda, con la tasa usada.
- Sin selector de documento: lo fija la configuración. La nota de entrega queda para gerencia.
- Depósito y ubicación se eligen solos.
- Si falta stock: botones **"Contar ahora"** o **"Cargar la compra"** sin perder la venta. No se recomienda permitir existencias negativas.

### 3.3 Me llegó mercancía

Primera pregunta: **¿qué papel le dieron?**

| Respuesta | Inventario y costo | Libro de compras |
|---|---|---|
| Factura | Entra | Entra |
| Nota de entrega (factura pendiente) | Entra | Espera la factura |
| Solo ticket o nota de débito | Entra, marcado "sin soporte fiscal" | No entra |
| Nada | Entra, marcado "sin soporte fiscal" | No entra |

Con foto del papel y proveedor creado en la misma pantalla. El contador recibe la lista de compras sin soporte. El tratamiento de cada caso lo debe confirmar un asesor.

### 3.4 Salió sin venta y fiado

| Botón | Qué es | Cómo se guarda |
|---|---|---|
| Fiado | Venta que se cobra después | Venta normal, deuda del cliente y abonos; basta apodo y teléfono si no se exige más para la factura |
| Regalo | Retiro sin cobro | Salida con motivo y costo |
| Consumo de la casa | Autoconsumo | Salida con motivo y costo |
| Dañado o vencido | Merma | Salida con motivo, costo y foto |
| No aparece | Faltante | Salida marcada para revisar |

**Importante:** registrar un regalo no evita por sí solo el impuesto. La Ley del IVA trata el retiro de bienes del inventario, y los faltantes sin justificar, como hechos que pueden causar IVA. Si el producto está exento (la ley incluye la leche entre los alimentos exentos), el efecto en IVA es distinto (ojo con los importados: en 2025 se publicó un decreto que suspendió exenciones para ellos; verificar su vigencia). GEME debe **registrar la verdad y su soporte**; el contador decide el tratamiento de IVA e ISLR.

### 3.5 Cerrar el día

1. El cajero cuenta cada forma de pago (efectivo Bs, efectivo $, punto, Pago Móvil).
2. GEME muestra después lo esperado y la diferencia.
3. Se guarda el cierre con fecha, cajero y tasa; se puede enviar en PDF o por WhatsApp.
4. Historial consultable.

Es un control interno. **No sustituye el reporte Z ni la memoria de una máquina fiscal.**

### 3.6 Inventario y cocina

- **Conteo corto:** GEME pide contar pocos productos cada día (los más vendidos primero). Se escanea y se escribe la cantidad.
- **Restaurante:** asistente "¿Qué lleva este plato?" sobre las recetas actuales. Hoy, si falta un ingrediente, la venta sigue y solo queda un aviso en el registro técnico; debe verse en pantalla.

### 3.7 Contingencia y conexión

- Servir Bootstrap, iconos y gráficos desde el propio servidor.
- Aviso visible de "sin conexión" con la instrucción: usar talonario y cargarlo después.
- Vender sin conexión es un desarrollo aparte y mayor; no se incluye aquí.

## 4. Orden propuesto

| Fase | Contenido | Tamaño relativo |
|---|---|---|
| 1. Arreglos | Lector de barras, Bs en la caja, quitar ruido, nota de entrega solo gerencia, motivos de salida, archivos locales | Pequeño |
| 2. Modo sencillo | Preferencia por usuario, inicio de 6 botones, vender y cerrar el día | Mediano |
| 3. Dinero y compras | Pago mixto, fiado, compra según soporte | Grande |
| 4. Control | Conteo corto, asistente de cocina, reporte para el contador | Mediano |

La fase 3 toca libros y dinero: necesita validación de un asesor y pruebas automáticas. El conector con la imprenta mantiene su plazo del 19-04-2027.

## 5. Correcciones al chat de partida

- Habla de "facturación digital obligatoria" y de que se desmontan las máquinas fiscales. Los resúmenes publicados indican **libre elección** entre medios digitales y máquinas fiscales autorizadas. GEME no debe suponer que todos serán digitales.
- El libro de entradas y salidas de inventario (art. 177 del Reglamento de la Ley de ISLR) aparece en sentencias consultadas; su alcance para cada negocio lo debe confirmar un contador.
- No se verificaron las cifras de informalidad, costos de registro, contribuyentes especiales ni vigencia del RIF.

## 6. Decisiones pendientes

1. ¿Primer público: bodega o restaurante?
2. ¿Equipo habitual: teléfono, tableta o PC? ¿Usan lector de barras?
3. ¿Se permite fiado sin identificar al cliente con cédula?
4. ¿GEME atenderá negocios aún no formalizados? Si es así, definir con un asesor qué puede emitir.

## 7. Fuentes externas

- Deloitte, boletín sobre SNAT/2026/0093: https://www.deloitte.com/latam/es/services/tax/perspectives/ve-6noviembre2026-boletin-informativo-tributario-legal.html
- Finanzas Digital, medios de emisión: https://finanzasdigital.com/seniat-levanta-uso-obligatorio-maquinas-fiscales-gaceta-oficial/
- Ley del IVA, art. 4 (retiros y faltantes): https://alertas-v3.directoriolegislativo.org/wp-content/uploads/2020/01/VEN.-ley_iva.pdf
- Ley del IVA, art. 18 (exenciones): https://alertas.directoriolegislativo.org/wp-content/uploads/2020/01/VEN.-Reforma-Ley-IVA-29-01-20.pdf
- Acceso a la Justicia, exenciones a importados (2025): https://accesoalajusticia.org/importar-en-venezuela-ahora-cuesta-mas/
- Sentencia con referencia al art. 177 del Reglamento de ISLR: https://vlexvenezuela.com/vid/comercial-confilandia-c-vs-seniat-410650394
