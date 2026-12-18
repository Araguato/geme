# GEME — Captura asistida de facturas de proveedores (OCR / IA local y privada)

| | |
|---|---|
| **Fecha** | 18 de diciembre de 2026 |
| **Autor** | Thomas (con apoyo de Antigravity) |
| **Estado** | Propuesta técnica y arquitectura (caso real validado en `tienda.quorixtech.eu`) |
| **Alcance** | GEME ERP (repo `Araguato/geme`), instancia `tienda.quorixtech.eu` |
| **Prioridad de negocio** | Panaderías, bodegas, minimercados y ferreterías (escalable a fábricas/almacenes) |
| **Relacionado** | `GEME-analisis-competencia-IA-ISO27001-SENIAT.md`, `GEME-integracion-imprenta-digital.md` |

---

## 1. Resumen ejecutivo

1. **Problema real en campo:** Las panaderías, bodegas, minimercados y ferreterías son los negocios que menos personal administrativo tienen y los que reciben más documentos en papel heterogéneo (notas de entrega matriciales, tickets térmicos, bultos sin código de barras). Si cargar una compra requiere digitar 15–30 renglones al cierre de caja, el comercio deja de registrar sus Cuentas por Pagar e inventario.
2. **GEME ya tiene ~70 % de la infraestructura necesaria:** cliente de IA compatible con OpenAI (`AiClient`), control de privacidad/consentimiento y cuotas (`AiSettings`, `AiUsageLog`), protección SSRF con soporte explícito para redes locales (`AiUrlGuard`), modelo polimórfico de adjuntos (`Attachment`) y lógica avanzada de compras (`PurchaseService` con soporte SENIAT, tasa BCV histórica y `unit_factor`).
3. **Principio innegociable:** La IA **nunca guarda directamente** una factura de proveedor. Solo extrae, valida matemáticamente y **pre-llena un borrador** para aprobación humana en pocos segundos.
4. **Arquitectura desacoplada por motor (`InvoiceExtractorInterface`):** Permite elegir el motor de extracción según el tamaño del VPS, el perfil del negocio y el nivel de privacidad deseado:
   - **Determinista (sin IA):** PDF con texto, XML/JSON de imprenta digital o CSV.
   - **Ultra-liviano 100 % local en CPU sin LLM *(recomendado para VPS de 8 GB RAM)*:** microservicio `geme-ocr` con `OpenCV` + `RapidOCR (PP-OCRv4 ONNX)` + parser geométrico por coordenadas `(x, y)` y validación matemática (`~350–500 MB` RAM pico, `2–5 s/foto`, techo duro de `1 GB` RAM / `1 vCPU`).
   - **Local 100 % CPU con respaldo LLM pequeño (opcional):** `PaddleOCR`/`RapidOCR` + LLM pequeño de texto (`1.5B–3B`) solo cuando una factura atípica no cuadre matemáticamente.
   - **API de Visión UE *Zero Data Retention*:** máxima precisión en fotos difíciles sin carga en el VPS (~\$0,30–\$1,00/mes por tienda).
   - **GPU local o dedicada (alto volumen):** `vLLM`/`Ollama` + `Qwen2.5-VL-7B/8B` para fábricas o múltiples tiendas.
5. **Protección del TPV y aislamiento multi-cliente:** Un único contenedor `geme-ocr` compartido en red privada interna de CapRover, **100 % *stateless*** (sin base de datos, sin disco y sin guardar contenido en logs), con límites duros (`1 GB RAM / 1 vCPU`) y cola secuencial (`concurrency = 1`). Todas las fotos adjuntas, borradores y alias permanecen aislados dentro de la instancia y base de datos propia de cada cliente.

---

## 2. Caso real analizado (`tienda.quorixtech.eu`)

El 18/12/2026 se integró manualmente en producción la **Nota de Entrega `00051018`** de **Global Confite** (registro `#6`, `https://tienda.quorixtech.eu/supplier-invoices/6`), obteniendo hallazgos concretos que guían esta arquitectura:

| Aspecto observado | Detalle del documento real | Requisito técnico derivado |
|---|---|---|
| **Identificación de proveedor** | El papel no mostraba RIF ni razón social del emisor; solo `VENDEDOR: SUSANA 0412-6332170`, que coincidió con el teléfono registrado de `Global Confite`. | El emparejamiento de proveedor debe buscar por **RIF, teléfono y similitud de nombre**. |
| **Tipo de soporte SENIAT** | Encabezado `N/ENTREGA: 00051018`, IVA `0,00`, total `USD 95,38`. | Detectar automáticamente `support_type = nota_entrega` para entrar a CxP/inventario sin contaminar el Libro de Compras SENIAT hasta recibir factura fiscal. |
| **Condiciones de crédito** | Encabezado decía `CONDICION: CONTADO / VENCE: 10/12/2026`, pero el pie de nota indicaba `PAGO A 6 DIAS DE CREDITO` (`16/12/2026`). | El prompt/parser debe leer también notas al pie (plazos de crédito, datos bancarios/Pago Móvil y moneda de referencia BCV). |
| **Realidad del catálogo** | De 13 renglones: solo **2 coincidieron exactamente** (`Jabon Boni`, `Cafe la Protectora 200 gr`), **2 fueron ambiguos** (`Azúcar` genérica y `Cubitos 53UND` con `unit_factor = 53`) y **9 no existían aún** en el catálogo de 592 productos. | Soportar dos modos de carga (**CxP Express** sin obligar a crear productos nuevos, y **Compra + Inventario** con alias aprendidos). |
| **Empaques y conversiones** | Renglones con `X 10UND`, `1.5LTRX6UND`, `53UND`, `100UND`. | Extraer pistas de empaque (`pack_size_hint`) y recordar `unit_factor` por proveedor/producto. |
| **Respaldo documental** | El formulario actual `/supplier-invoices/create` no cuenta con campo `<input type="file">`. | Conectar la tabla polimórfica `attachments` a `SupplierInvoice` para archivar la foto/PDF original. |

---

## 3. Base ya construida en GEME

| Pieza existente | Archivo en `c:\geme` | Qué aporta a esta función |
|---|---|---|
| Cliente de IA | `app/Services/Ai/AiClient.php` | Cliente OpenAI-compatible (`/chat/completions`), control de cuota mensual, manejo de errores y auditoría en `AiUsageLog`. Solo requiere extensión multimodal (`image_url`) y `response_format` JSON. |
| Configuración y privacidad IA | `app/Services/Ai/AiSettings.php` y `config/ai.php` | Modos `off` / `own` / `managed`, clave cifrada con `APP_KEY`, registro de consentimiento versionado y niveles de datos (`aggregate` / `detailed`). |
| Guardia SSRF y red local | `app/Services/Ai/AiUrlGuard.php` | Permite bloquear IPs internas por defecto y habilitar servidores locales (`Ollama`/`vLLM`) mediante `AI_ALLOW_PRIVATE_URLS=true` o servicio interno en modo `managed`. |
| Adjuntos polimórficos | `app/Models/Attachment.php` | Modelo `morphTo` ya migrado en base de datos, listo para enlazar fotos/PDFs a `SupplierInvoice`. |
| Controlador de compras | `app/Http/Controllers/SupplierInvoiceController.php` | Validación de `support_type`, tasa BCV histórica por fecha de emisión (`ExchangeRateService`), ítems con o sin `product_id` y `unit_factor`. |
| Búsqueda y alta rápida de productos | `app/Http/Controllers/SupplierInvoiceProductController.php` | Endpoints JSON para buscar productos por nombre/SKU/código de barras y crear productos nuevos sin salir de la factura. |
| Motor transaccional | `app/Services/PurchaseService.php` | Guarda factura + ítems + entradas de inventario (`InventoryService`) + actualización del libro fiscal (`FiscalLedgerService`) de forma atómica y editable. |

---

## 4. Arquitectura propuesta

### 4.1 Flujo general (asíncrono y con revisión humana)

```mermaid
flowchart LR
    A["Móvil / PC<br/>Foto o PDF"] --> B["Compresión imagen<br/>(máx. 1600px ~200KB)"]
    B --> C["Attachment privado<br/>+ Borrador en cola"]
    C --> D["Laravel Job<br/>(concurrency = 1)"]
    D --> E["InvoiceExtractorInterface"]
    E --> F["Validación aritmética PHP<br/>+ Anti-duplicados"]
    F --> G["Matching proveedor<br/>+ supplier_product_aliases"]
    G --> H["Bandeja de borradores<br/>(semáforo verde/amarillo/azul)"]
    H --> I["Revisión humana<br/>CxP Express o Inventario"]
    I --> J["PurchaseService::saveInvoiceWithItems<br/>+ guardar nuevos aliases"]
```

### 4.2 Principios de diseño

1. **Nunca guardar a ciegas:** El motor de extracción únicamente crea o pre-llena un borrador editable. La validación final es siempre del usuario.
2. **Validación matemática determinista en PHP:** Antes de presentar el borrador, el backend comprueba que `cantidad × costo_unitario = subtotal` por renglón y que `Σ subtotales + IVA = total_neto`. Cualquier diferencia marca el renglón en amarillo.
3. **Aprendizaje por proveedor (`supplier_product_aliases`):** La primera vez que llega un código/descripción de un proveedor (ej. `02548 | CUBITOS EL CRIOLLITO 53UND` de Global Confite) y el usuario lo vincula a `CUBITO EL CRIOLLO` con `unit_factor = 53`, `PurchaseService` memoriza esa relación. En facturas futuras del mismo proveedor, el emparejamiento y el factor de conversión son automáticos al 100 %.
4. **Anti-duplicados:** Verificar `(supplier_id, invoice_number)` tanto al extraer como al guardar para impedir subir la misma foto dos veces.
5. **Bandeja de captura rápida:** El dueño de una panadería, bodega o ferretería puede fotografiar 4 o 5 notas de entrega seguidas al recibir mercancía y seguir atendiendo clientes; los borradores quedan listos para aprobar en 1 minuto al final de la jornada.

### 4.3 Dos modos de aprobación en la misma pantalla

| Modo | Público principal | Comportamiento al guardar |
|---|---|---|
| **CxP Express** | Panaderías, bodegas y negocios iniciando control | Exige confirmar Proveedor, N° documento, Fecha/Vencimiento, Soporte, Total y Foto adjunta. Los renglones quedan como respaldo en texto libre (`product_id = null`) sin obligar a dar de alta 20 productos en catálogo. |
| **Compra + Inventario** | Minimercados ordenados, ferreterías y fábricas | Vincula cada renglón al catálogo (usando semáforo verde/amarillo/azul, `supplier_product_aliases`, creación rápida `+ Nuevo` y `unit_factor`) para actualizar stock y costo promedio automáticamente. |

### 4.4 Cambios mínimos de modelo de datos

- **Relación en `SupplierInvoice`:** `attachments(): MorphMany` hacia `Attachment` (archivos en disco privado `storage/app/private/supplier-invoices/`, servidos por ruta autenticada con permisos de compras/contabilidad).
- **Tabla `supplier_product_aliases`:**
  - `id`, `supplier_id`, `supplier_code` (nullable), `supplier_description_norm`, `product_id`, `unit` (nullable), `unit_factor` (decimal, default `1`), `timestamps`.
  - Índice único por `(supplier_id, supplier_code)` cuando exista código, e índice auxiliar por `(supplier_id, supplier_description_norm)`.
- **Tabla `supplier_invoice_drafts` (opcional si se usa bandeja asíncrona):**
  - `id`, `attachment_id`, `uploaded_by`, `status` (`queued`, `processing`, `ready`, `failed`, `approved`), `extractor_driver`, `extracted_payload` (JSON), `warnings` (JSON), `supplier_invoice_id` (nullable), `timestamps`.

---

## 5. Privacidad, modelos locales pequeños y perfiles de negocio

### 5.1 Estrategia según tipo de comercio

| Perfil de negocio | Volumen típico | Dolor principal | Motor recomendado |
|---|---|---|---|
| **Panadería / Bodega / Minimercado** | 3–15 facturas/día | Fotos rápidas con celular, papel arrugado/sombras, cero personal administrativo | **CPU local en cola** (`PaddleOCR + LLM 3B`) o **Visión UE *Zero Data Retention*** (~\$0,30–\$1,00/mes por tienda) |
| **Ferretería** | 5–25 facturas/día | Miles de SKUs con nombres abreviados, múltiples códigos por proveedor | **PDF/CSV determinista** (cuando exista) + OCR/Visión + énfasis fuerte en **`supplier_product_aliases`** |
| **Fábrica / Almacén grande** | 50–500+ facturas/día | Alto volumen, multi-almacén, retenciones, requisitos estrictos ISO 27001 / on-premise | **XML/PDF nativo** + **servidor GPU propio o dedicado en la UE** (`vLLM` + `Qwen2.5-VL-7B/8B`) |

### 5.2 Motores soportados bajo `InvoiceExtractorInterface`

1. **Nivel 0 — Determinista sin IA (CPU mínimo, 0 coste):**
   - Extracción directa de PDF con texto seleccionable (`pypdf`/`pdftotext`), XML/JSON de imprentas digitales o CSV de proveedores. Precisión 100 % en números, `< 50 MB` RAM y `0,1 s`.
2. **Nivel 1A — Ultra-liviano 100 % local en CPU sin LLM (`geme-ocr`: `OpenCV` + `RapidOCR ONNX` + Parser geométrico/matemático) — *Recomendado para VPS de 8 GB RAM*:**
   - Pre-procesamiento con `OpenCV` (corrección de contraste/sombras e inclinación).
   - **RapidOCR (`PP-OCRv4` en `ONNX Runtime`)**: devuelve cada palabra con sus coordenadas `(x, y)` en **2–5 s en CPU** y solo **~350–500 MB de RAM pico** (~80–150 MB en reposo), muy superior a `Tesseract` en fotos de celular.
   - **Parser determinista por filas/columnas + validación matemática:** reconstruye la tabla usando `(x, y)`, detecta RIF, teléfono de vendedor, `N/ENTREGA` vs `FACTURA`, crédito al pie, `(E)` exento y valida `cantidad × precio = total` en cada renglón. Cero alucinaciones de LLM y mínimo estrés sobre el VPS.
3. **Nivel 1B — Pipeline local CPU con respaldo LLM pequeño (opcional):**
   - `RapidOCR`/`PaddleOCR` + LLM pequeño de solo texto (`Qwen2.5-1.5B` o `3B` en `Ollama`) invocado **solo como respaldo** cuando el parser determinista no logre cuadrar el total, descargando el modelo de RAM tras 2–5 minutos de inactividad (`OLLAMA_KEEP_ALIVE`).
4. **Nivel 2 — API de Visión en la UE con *Zero Data Retention* (sin GPU en el VPS):**
   - Proveedor europeo/UE con DPA y política de cero retención/no entrenamiento (ej. Mistral Pixtral en Francia/UE o endpoint UE empresarial).
   - *Ventaja:* Alta precisión incluso en fotos difíciles tomadas desde el mostrador, latencia de 2–4 s, coste ~\$0,001–\$0,003 por factura y **carga prácticamente nula en el VPS**.
   - Se rige por el consentimiento explícito y registro `AiUsageLog` ya implementados en `AiSettings` (`purpose = 'supplier_invoice_ocr'`).
5. **Nivel 3 — VLM local con GPU (`Qwen2.5-VL-7B` / `Qwen3-VL-8B` en `vLLM` o `Ollama`):**
   - Ideal cuando haya un servidor GPU dedicado (propio de QuorixTech en la UE para múltiples clientes o en red local de una fábrica/almacén). Latencia de 2–5 s con privacidad total y alta precisión visual.

### 5.3 Privacidad multi-cliente (1 contenedor *stateless* vs 1 por cliente) e ISO 27001 / GDPR

En un VPS de 8 GB RAM **no conviene levantar un contenedor de OCR por cada cliente** (multiplicaría innecesariamente la RAM al cargar el mismo modelo varias veces). La arquitectura segura bajo **ISO 27001** es **un solo contenedor `geme-ocr` compartido, 100 % *stateless***, con aislamiento estricto de datos por instancia:

```text
[Instancia Cliente A + BD A + Storage A] ──┐
                                           ├──► [1 contenedor geme-ocr (SIN BD, SIN disco)]
[Instancia Cliente B + BD B + Storage B] ──┘         (solo RAM: foto → JSON → buffer liberado)
```

- **Procesamiento 100 % en memoria (*stateless*):** `geme-ocr` no tiene base de datos, no escribe fotos a disco, no guarda caché ni aprende entre llamadas y jamás registra contenido de facturas en logs. Entra imagen → sale JSON → se destruye de RAM al instante.
- **Datos persistentes 100 % aislados por cliente:** cada tienda en CapRover mantiene su propia app, su propia BD (`DB_DATABASE`) y su propio volumen (`storage/app`). Las fotos adjuntas (`Attachment`), borradores, proveedores y la tabla de aprendizaje `supplier_product_aliases` viven **únicamente dentro de la instancia de ese cliente**.
- **Red privada cerrada + autenticación interna:** `geme-ocr` no tiene dominio público ni acceso desde Internet; solo atiende en la red interna de Docker (`http://srv-captain--geme-ocr:8000`) validando una cabecera `OCR_INTERNAL_TOKEN` (y opcionalmente `X-Tenant-Id` solo para métricas de conteo sin contenido).
- **Cero convivencia en RAM (`concurrency = 1`):** al procesar una foto por turno y liberar memoria antes de tomar la siguiente, nunca coexisten facturas de dos clientes simultáneamente en RAM.
- **Escalado a contenedor dedicado (*on-premise* / corporativo):** para fábricas o clientes que exijan infraestructura dedicada, el mismo contenedor `geme-ocr` se despliega en su propio servidor y `AiUrlGuard` ya contempla `AI_ALLOW_PRIVATE_URLS=true` para el modo `own`.

---

## 6. Impacto y estrés sobre el VPS (CapRover sin GPU)

En panaderías, bodegas y ferreterías, las facturas suelen llegar en **picos horarios (8:00–11:00 a. m.)**, coincidiendo con las horas pico de venta en el TPV. Proteger el TPV y MySQL es prioridad absoluta.

### 6.1 Comparativa de consumo de recursos

| Arquitectura en el mismo VPS | RAM en reposo | RAM en pico (1 factura) | Uso de CPU | Tiempo / factura | Riesgo sobre el TPV / MySQL |
|---|---|---|---|---|---|
| **`RapidOCR (ONNX)` + Parser geométrico/matemático *(sin LLM)*** | **~80–150 MB** | **~350–500 MB** | **1 vCPU** *(tope duro)* | **2–5 s** | **Prácticamente cero** *(techo Docker de 1 GB RAM; recomendado para VPS de 8 GB)*. |
| **VLM 7B local en CPU** (`Qwen2.5-VL-7B`) | 5–6 GB | 7–10 GB | 100 % todos los cores | 45–120 s | **Alto** (riesgo de OOM-killer en VPS de 8 GB). **No recomendado** junto al TPV. |
| **Pipeline local CPU** (`RapidOCR` + LLM 3B) | ~0,8 GB *(con descarga en inactividad)* | 3,5–4,5 GB | 100 % de los cores asignados | 12–30 s | **Controlable** en VPS ≥ 8 GB / 4 vCPU aplicando límites de contenedor y cola secuencial. |
| **API Visión UE *Zero Retention*** | **0 MB** | **~30 MB** *(compresión imagen)* | **< 2 %** | 2–4 s | **Nulo.** Soporta decenas de tiendas sin afectar el TPV. |

**Impacto en disco:** Redimensionando las fotos en cliente/servidor a máx. `1600 px` JPEG (~200 KB), 300 facturas al mes representan solo **~60 MB/mes (~720 MB/año)** por tienda.

### 6.2 Reglas obligatorias si se corre OCR / IA local en CPU en CapRover

1. **Contenedor aislado con techo duro de recursos ("fusible"):** Para `geme-ocr` (`RapidOCR` sin LLM), fijar techo en Docker/CapRover de **`1024 MB` de RAM y `1 vCPU`**. Ante cualquier imagen corrupta o pico anómalo, Docker reinicia solo `geme-ocr` sin tocar jamás GEME ni MySQL. Si en el futuro se agrega LLM local, reservar siempre al menos el 50 % de vCPU/RAM para Nginx, PHP-FPM y MySQL.
2. **Cola estrictamente secuencial:** `concurrency = 1` en la cola de Laravel (`queue:work --queue=invoice-ocr`) y 1 worker en `geme-ocr` (o `OLLAMA_NUM_PARALLEL=1` si hay LLM). Si 5 tiendas suben fotos a la vez, se procesan en fila india sin multiplicar la RAM.
3. **Degradación limpia:** Si `geme-ocr` está temporalmente caído o excede el timeout, el formulario de Cuentas por Pagar sigue operando manualmente sin bloquear nunca la operación de la tienda.
4. **Timeout adecuado:** Para `RapidOCR` bastan `20–30 s`; si se usa LLM en CPU, subir el timeout del job asíncrono a `90–120 s`.

### 6.3 Guía de dimensionamiento de VPS

| Tamaño de VPS | Recomendación práctica |
|---|---|
| **4 GB RAM / 2 vCPU** | Viable para **`geme-ocr` (`RapidOCR` sin LLM, techo 768 MB–1 GB)** o API UE *Zero Data Retention*. **No ejecutar LLM local** en este VPS. |
| **8 GB RAM / 4 vCPU *(entorno actual)*** | **Óptimo para `geme-ocr` (`RapidOCR` sin LLM, techo 1 GB RAM / 1 vCPU)** atendiendo a múltiples panaderías, bodegas y ferreterías sin riesgo para el TPV. |
| **16 GB RAM / 4–8 vCPU** *(o VPS worker separado)* | Permite añadir respaldo LLM local (`1.5B–3B`) para formatos atípicos o escalar a 20–50+ tiendas manteniendo el VPS principal totalmente aislado. |

---

## 7. Hoja de ruta recomendada

### Fase 1 — Base independiente del motor (en `c:\geme`)
1. Conectar `Attachment` a `SupplierInvoice` (subida de foto/PDF con compresión automática y visor privado en `show.blade.php`).
2. Implementar verificación anti-duplicados por `(supplier_id, invoice_number)`.
3. Crear migración y servicio para `supplier_product_aliases` (aprendizaje automático al guardar en `PurchaseService`).
4. Definir `InvoiceExtractorInterface`, el `Job` asíncrono `ExtractSupplierInvoiceJob`, la validación aritmética en PHP y la **Bandeja de borradores** con modos *CxP Express* y *Compra + Inventario*.

### Piloto de validación (antes de fijar el motor por defecto)
- Recopilar **10 facturas/notas reales** de panadería, bodega y ferretería (incluyendo casos difíciles con sombra/papel matricial como la `00051018` de Global Confite).
- Medir **precisión de extracción, tiempo y pico de RAM** comparando:
  1. Driver `local_cpu` (`PaddleOCR + Qwen2.5-3B` en contenedor acotado).
  2. Driver `vision_api` (API UE *Zero Data Retention* vía `AiClient::chatVision()`).

### Fase 2 — Escalado y canales rápidos
- Driver **Nivel 0 determinista** para importación de PDF de texto, XML/JSON de imprentas digitales y CSV (clave para ferreterías y distribuidoras).
- Captura rápida desde móvil (PWA / cámara directa `capture="environment"`) y recepción opcional por correo dedicado hacia la bandeja de borradores.
