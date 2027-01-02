# Deploy-Notizen GEME

Dieses Dokument hält fest, welche Änderungen (insbesondere an der Datenbank) zu welchem Deploy gehören.

## Format pro Eintrag

- **Datum:** YYYY-MM-DD
- **Branch/Tag:** z.B. `main` oder `feature/...`
- **Feature/Beschreibung:** Kurzbeschreibung
- **Neue Migrationen:**
  - `YYYY_MM_DD_HHMMSS_migration_name`
- **Betroffene Tabellen:**
  - `table_name` (Spalten: `column1`, `column2`)
- **Lokale Schritte:**
  - `php artisan migrate`
  - Manuelle Tests (stichpunktartig)
- **Server/CapRover Schritte:**
  - Deploy von Branch/Tag
  - `php artisan migrate --force` im App-Container

---

## 2027-01-02 – Corrección del selector de ubicaciones en productos y ubicación `General` automática al crear depósito

- **Branch/Tag:** `master`
- **Feature/Beschreibung:**
  - Corrige `ReferenceError: filterProductLocations / showLocationDetails is not defined` en `resources/views/products/create.blade.php` y `edit.blade.php` (las funciones estaban encapsuladas dentro de un IIFE mientras los `<select>` las invocaban por `onchange`). Ahora se enlazan con `addEventListener`, ocultan/deshabilitan opciones de otros depósitos con `hidden`/`disabled`, sincronizan el depósito al elegir ubicación y avisan si un depósito aún no tiene ubicaciones internas.
  - `WarehouseController::store()` crea automáticamente una ubicación `General` (`<CODIGO>-GEN`) al registrar un depósito nuevo para que pueda asignarse de inmediato a productos.
- **Neue Migrationen:**
  - Keine (sin migraciones de base de datos)
- **Betroffene Tabellen:**
  - Keine
- **Lokale Schritte:**
  - `php artisan test tests/Feature/WarehouseDefaultsAndCleanupTest.php tests/Feature/WarehouseStockFlowTest.php tests/Feature/ProductLocationAndMobileNavTest.php`
- **Server/CapRover Schritte:**
  - Deploy + Force Build desde `master` (no requiere migraciones).

---

## 2027-01-02 – Corrección integral de códigos de barras (Barcode: esquema, TPV con multiplicador, facturas y CSV)

- **Branch/Tag:** `master`
- **Feature/Beschreibung:**
  - Amplía `product_barcodes.barcode` de `VARCHAR(32)` a `VARCHAR(50)` para alinear el esquema con la validación (`max:50`) y soportar códigos largos (GS1-128 / Code-128).
  - `ProductController`: normalización previa a validación (`trim`, descarte de filas vacías, `distinct:ignore_case`) y auditoría de barcodes en `AuditLog`.
  - Formularios de producto (`products/create.blade.php`, `products/edit.blade.php`): separa claramente **Código / SKU interno** de **Códigos de barras**, permite alfanuméricos y bloquea `Enter` del lector USB para evitar envíos accidentales del formulario.
  - Listado (`products/index.blade.php`), etiqueta (`products/label.blade.php`) y ficha pública (`catalog/show.blade.php`): muestran barcode principal en monoespaciado, multiplicador (`×N`) e insignia `+N` cuando hay varios barcodes.
  - TPV (`pos/index.blade.php`): escaneo directo con `Enter` que agrega al carrito aplicando el `multiplier` de empaque (ej. caja `×12`) o por SKU exacto, y reemplaza el QR obsoleto de `chart.googleapis.com` por generación local con `qrcodejs`.
  - Creación rápida en facturas de proveedor (`SupplierInvoiceProductController` + `admin/suppliers/invoices/form.blade.php`): agrega campo opcional `barcode` independiente de `sku` y prellena códigos EAN de 8–14 dígitos en `barcode`.
  - Traspaso CSV (`CatalogExporter` / `CatalogImporter`): exportación limpia sin `::1` para barcodes de unidad sin etiqueta, soporte para encabezados `barcode`/`barcodes`/`ean`, validación de longitud y multiplicador `> 0`, y emparejamiento por barcode para productos sin SKU.
- **Neue Migrationen:**
  - `2027_01_02_000001_widen_barcode_column_on_product_barcodes_table`
- **Betroffene Tabellen:**
  - `product_barcodes` (columna `barcode` ampliada a `VARCHAR(50)`)
- **Lokale Schritte:**
  - `php artisan test tests/Feature/ProductBarcodeFlowTest.php tests/Feature/CatalogTransferTest.php tests/Feature/PosCategoryFilterTest.php tests/Feature/SupplierInvoiceProductSearchTest.php tests/Feature/ProductSearchTest.php tests/Feature/PublicCatalogAndMetaFeedTest.php` (41 passed, 362 assertions)
- **Server/CapRover Schritte:**
  - Deploy + Force Build desde `master` en cada app GEME (la migración `php artisan migrate --force` corre automáticamente al iniciar el contenedor).

---

## 2026-12-30 – TPV limpio sin ruido visual, categorías en 2 niveles y vista dedicada de Caja (`/cash-shifts`)

- **Branch/Tag:** `master`
- **Feature/Beschreibung:**
  - El cierre de caja y el desglose de ingresos del turno se trasladan a su propia vista **`Ventas → Caja / Turno de caja`** (`GET /cash-shifts`, `CashShiftController::index`), dejando en `/pos` solo una cabecera compacta de 1 línea con enlace rápido `Caja / Cerrar turno` (y resumen de turnos abiertos/recientes para Admin/Supervisor en `/cash-shifts`).
  - Rediseño del TPV (`resources/views/pos/index.blade.php` + `PosController::index`):
    - Proporción enfocada al catálogo (`col-lg-7` catálogo / `col-lg-5` venta actual).
    - Navegación en **2 niveles tipo App de Restaurante** (**Cuadrícula visual de categorías → Productos** con botón `← Categorías`, pestaña `Todos` y buscador global por nombre, categoría, SKU o código de barras).
    - Limpieza automática de prefijos repetidos en categorías (ej. `Tecno · Cables` → muestra `Cables` en las tarjetas y agrupa por prefijo cuando hay 2+ grupos).
    - Limpieza de campos que no aplican durante el cobro: `Referencia` se oculta automáticamente para efectivo (`$` / `Bs`), el selector `Documento` solo se muestra a Admin/Supervisor (para cajeros queda implícito `Factura`), `Cliente` se compacta a 1 línea ocultando el texto de RIF cuando es cliente contado, y el stock de ubicación única se muestra como badge corto (`12 disp.`).
    - Total en el carrito con referencia rápida en Bs (tasa BCV del día).
- **Neue Migrationen:**
  - Keine (sin migraciones de base de datos)
- **Betroffene Tabellen:**
  - Keine
- **Lokale Schritte:**
  - `php artisan test tests/Feature/PosCategoryFilterTest.php tests/Feature/PosMixedPaymentTest.php tests/Feature/RoleAccessAndPosStockTest.php tests/Feature/StockUnificationAndPosPriceTest.php tests/Feature/WarehouseDefaultsAndCleanupTest.php tests/Feature/WarehouseStockFlowTest.php`
- **Server/CapRover Schritte:**
  - Deploy + Force Build desde `master` (no requiere migraciones; `view:clear`/`route:clear` corren automáticamente al iniciar el contenedor).

---

## 2026-12-30 – Selector visual de categorías en TPV (`/pos`)

- **Branch/Tag:** `master`
- **Feature/Beschreibung:**
  - `PosController::index()` precarga `category` y `parent.category`, filtra categorías inactivas (`categories.is_active = true`) y agrupa las categorías con productos activos en venta y su contador (`$categories`, `$categoryCounts`).
  - `resources/views/pos/index.blade.php` agrega barra/cuadrícula fija de categorías en venta sobre la lista de productos (botón **Todas**, miniaturas de categoría cuando tienen `image_path`, conteo por categoría, botón **Ver todas / Compactar** cuando hay más de 8 categorías, indicador de filtro activo y búsqueda combinada por nombre, categoría, SKU y código de barras).
  - Se corrige el salto de línea del precio (`$ X.XX`) en el listado de productos del TPV y se actualiza el Tour interactivo.
- **Neue Migrationen:**
  - Keine (sin migraciones de base de datos)
- **Betroffene Tabellen:**
  - Keine
- **Lokale Schritte:**
  - `php artisan test tests/Feature/PosCategoryFilterTest.php tests/Feature/PosMixedPaymentTest.php tests/Feature/RoleAccessAndPosStockTest.php tests/Feature/StockUnificationAndPosPriceTest.php`
- **Server/CapRover Schritte:**
  - Deploy + Force Build desde `master` (no requiere migraciones; `view:clear`/`route:clear` corren automáticamente al iniciar el contenedor).

---

## 2026-12-30 – Módulo opcional Impresión 3D (Calculadora de costos, impresoras, recetas y merma)

- **Branch/Tag:** `master`
- **Feature/Beschreibung:**
  - Nuevo módulo opcional **Impresión 3D** desactivado por defecto (`print3d_enabled = 0`; `/impresion-3d/calculadora` responde `404` y queda oculto en el menú hasta que el Admin lo active en `Administración → Impresión 3D`).
  - `Print3dPrinter`, `Print3dService`, `Print3dSettingsController`, `Print3dCalculatorController` y vistas `settings/print3d.blade.php` + `print3d/calculator.blade.php`:
    - Perfiles de impresoras 3D (compra, amortización, horas/día, vatios, mantenimiento mensual, % merma/fallos).
    - Cálculo eléctrico adaptado a Venezuela: **Gasto mensual fijo** (CORPOELEC + UPS/planta ÷ horas de impresión/mes), **Por kWh** (opcional) o **No incluir ($0)**.
    - Calculadora en vivo conectada al inventario real de materias primas (filamentos/resinas en `KG`, `G`, `L`, `ML` o `UND` + accesorios) con conversión a Bs. BCV.
    - Lector opcional de metadatos `.gcode` / `.3mf` (Bambu Studio, OrcaSlicer, PrusaSlicer, Cura).
    - Acciones directas: **Guardar como Producto + Receta automática** (descuenta filamento + merma al vender en TPV), **Descontar consumo / impresión fallida del stock** (Kardex `autoconsumo` o `merma`) y **Copiar presupuesto para WhatsApp**.
- **Neue Migrationen:**
  - `2026_12_30_120000_create_print3d_printers_table`
- **Betroffene Tabellen:**
  - `print3d_printers` (nueva tabla)
  - `settings` (nuevas claves `print3d_*`)
- **Lokale Schritte:**
  - `php artisan migrate`
  - `php vendor/phpunit/phpunit/phpunit tests/Feature/Print3dModuleTest.php`
- **Server/CapRover Schritte:**
  - Deploy + Force Build desde `master` (la migración corre automáticamente al iniciar el contenedor). Activar solo en tiendas 3D como **Protolab3DAragua** desde `Administración → Impresión 3D`.

---

## 2026-12-30 – Simplificación de Almacén principal por defecto, limpieza de ubicaciones demo y listado en Sitios / Depósitos

- **Branch/Tag:** `master`
- **Feature/Beschreibung:**
  - `DatabaseSeeder` crea solo `Almacén principal` (`MAIN`), su ubicación `General` (`GEN`) y una ubicación de venta inicial `Principal` enlazada a `MAIN` (si aún no existen ubicaciones de venta). `LocationSeeder` (`Cajón C-5`, `Pasillo A - Estante 3 - Vitrina 12`, `Vitrina principal`, `Pasillo B - Estante 2`, `Pasillo A - Estante 1`) ahora corre únicamente con `GEME_SEED_DEMO_DATA=true`.
  - En instalaciones de un solo depósito activo, el TPV (`PosController` y `PreorderService`) usa automáticamente ese depósito por defecto sin mostrar el aviso amarillo de "Este negocio no tiene depósito asignado". En modo multi-depósito el aviso se mantiene con enlace directo a **Ubicaciones de venta**.
  - Los formularios de nueva ubicación de venta (`/admin/sales-locations/create`) y nueva ubicación (`/locations/create`) preseleccionan `Almacén principal` (`MAIN`), y guardar un producto con almacén sin sub-ubicación ya no borra `warehouse_id`.
  - `/warehouses` (**Sitios / Depósitos**) ahora muestra las ubicaciones internas de cada depósito directamente en la tabla con botones de crear, editar y eliminar.
- **Neue Migrationen:**
  - `2026_12_30_000000_clean_demo_locations_and_assign_default_warehouse` (borra las 5 ubicaciones demo solo si no están referenciadas por productos, stock o ventas, y asigna el depósito único activo a las `sales_locations` sin depósito).
- **Betroffene Tabellen:**
  - `locations` (limpieza segura de registros demo sin uso)
  - `sales_locations` (asignación de `warehouse_id` cuando existe un único depósito activo)
- **Lokale Schritte:**
  - `php artisan migrate`
  - `php vendor/phpunit/phpunit/phpunit tests/Feature/WarehouseDefaultsAndCleanupTest.php tests/Feature/WarehouseStockFlowTest.php tests/Feature/ProductLocationAndMobileNavTest.php`
- **Server/CapRover Schritte:**
  - Deploy + Force Build desde `master` (la migración y el seeder corren automáticamente al arrancar el contenedor; usar `GEME_SEED_DEMO_DATA=false` en tiendas de producción).

---

## 2026-12-25 – Módulo opcional Pantalla Smart TV (`/tv` y `/settings/tv`)

- **Branch/Tag:** `master`
- **Feature/Beschreibung:**
  - Nuevo módulo **Pantalla Smart TV** desactivado por defecto (`tv_display_enabled = 0`; `/tv` y `/tv/data` responden `404` hasta que el Admin lo active en `/settings/tv`).
  - `TvDisplayService` + `TvDisplayController` + `resources/views/tv/show.blade.php` + `resources/views/settings/tv.blade.php`: vitrina fullscreen 16:9 auto-actualizable (con respaldo en caché `localStorage` ante caídas de Wi-Fi), filtro multicategoría con grupos rápidos (ej. `+ Tecno`), precios en USD y Bs. a tasa BCV vigente, clima en vivo opcional (Open-Meteo), folios dinámicos rotativos por día (efemérides de Venezuela/Aragua, naturaleza y cultura de Zuata/La Victoria/Aragua, humor tech, datos de IA, GEME ERP con cuenta regresiva automática al 19 de abril de 2027 `SNAT/2026/00093`) y avisos personalizados del día.
  - **Modo En Vivo** integrado en `/settings/tv` y `/tv` (cambio automático en ≤ 30 s sin tocar el TV): soporte nativo para streams propios **HLS (`.m3u8` vía `hls.js`)**, **WebRTC (`iframe`)** y **video `.mp4`**, en formato **L-Bar comercial** (75% en vivo + 25% barra lateral rotando productos) o **pantalla completa** con cintillo `● EN VIVO`.
  - Nuevo microservicio de streaming propio sin YouTube/Twitch en `services/live/` (**MediaMTX + Nginx**, autenticación obligatoria `LIVE_PUBLISH_USER`/`LIVE_PUBLISH_PASS`, LL-HLS en `/hls/`, WebRTC WHIP/WHEP y cámara web en `/webrtc/`, RTMP `:1935`).
  - Ilustraciones optimizadas incluidas en `public/images/tv/interlude_*.jpg`.
- **Neue Migrationen:**
  - Keine (usa la tabla `settings` existente)
- **Betroffene Tabellen:**
  - `settings` (nuevas claves `tv_display_*`)
- **Lokale Schritte:**
  - `php artisan test tests/Feature/TvDisplayTest.php`
- **Server/CapRover Schritte:**
  - Deploy + Force Build desde `master` (no requiere migraciones). Activar únicamente en las tiendas que lo necesiten desde `Administración → Tienda en línea → Pantalla Smart TV`.

---

## 2026-12-24 – Exportación de catálogo multicategoría, grupos por prefijo y descarga directa en CSV

- **Branch/Tag:** `master`
- **Feature/Beschreibung:**
  - `CatalogExporter` ahora permite filtrar la exportación por múltiples categorías (`category_ids[]`) incluyendo únicamente las categorías, productos e imágenes seleccionadas, además de generar `productos.csv` sin comprimir (`buildProductsCsv`).
  - `CatalogTransferController` y `resources/views/catalog/transfer.blade.php` añaden selector de alcance (*Todas las categorías* vs *Seleccionar categorías específicas*), buscador de categorías, selección rápida por grupos detectados por prefijo (ej. `Tecno · ...`), contador en vivo y selector de formato `.zip` (con/sin imágenes) o `.csv` sin comprimir.
  - El botón *Exportar* en `resources/views/products/index.blade.php` ahora redirige a `/catalog/transfer#exportar` conservando la categoría filtrada.
- **Neue Migrationen:**
  - Keine (sin migraciones de base de datos)
- **Betroffene Tabellen:**
  - Keine
- **Lokale Schritte:**
  - `php artisan test tests/Feature/CatalogTransferTest.php tests/Feature/PublicCatalogAndMetaFeedTest.php` (16 passed, 141 assertions)
- **Server/CapRover Schritte:**
  - Deploy + Force Build desde `master` (no requiere migraciones; `view:clear`/`route:clear` corren automáticamente al iniciar el contenedor).

---

## 2026-12-20 – Correcciones de cumplimiento SENIAT (Libro en Bs., Notas de Crédito, Ticket, Integridad SHA-256, RIF Módulo 11 y Contingencia)

- **Branch/Tag:** `master`
- **Feature/Beschreibung:**
  - Libro Electrónico (`fiscal-ledger`), Resumen de impuestos (`/fiscal-ledger/tax-report`) y XML SENIAT (`SeniatXmlService`) expresados en **Bolívares (VES)** a la tasa BCV histórica de cada asiento, **restando las Notas de Crédito (`NOTA_CREDITO`)** y alertando si algún registro en moneda extranjera carece de tasa BCV.
  - `FiscalLedgerService::recordSale()` preserva la tasa histórica `$order->exchange_rate` y corrige `partner_tax_id` (nunca usa el nombre del cliente como RIF).
  - Ticket TPV (`pos.ticket`) actualizado con datos fiscales del emisor (razón social, RIF, domicilio fiscal), adquirente (nombre y RIF/cédula), marca `(E)` en ítems exentos, desglose de base imponible e IVA por alícuota y equivalente en Bs.
  - Firma SHA-256 encadenada activada en `orders` (`signFinalOrder`) y `credit_notes` (`signCreditNote`) + verificadores (`verifyLedgerChain`, `verifyOrdersChain`, `verifyCreditNotesChain`) e indicador de integridad en el Libro Electrónico.
  - Validación de dígito verificador **Módulo 11 SENIAT** en `RifValidator`.
  - Relación imprimible / PDF de facturas en contingencia (`/fiscal-documents/contingency-report`).
  - `fiscal:process-pending` programado cada minuto en `routes/console.php` y corrección en `AppServiceProvider::boot()` que impedía cargar los comandos y el planificador en CLI cuando faltaba `public/storage`.
- **Neue Migrationen:**
  - `2026_12_20_100000_add_integrity_hashes_to_orders_and_credit_notes`
- **Betroffene Tabellen:**
  - `orders` (neue Spalten: `hash_anterior`, `hash_actual`)
  - `credit_notes` (neue Spalten: `hash_anterior`, `hash_actual`)
- **Lokale Schritte:**
  - `php artisan migrate`
  - `php artisan test`
- **Server/CapRover Schritte:**
  - Deploy + Force Build (la migración y `view:clear`/`route:clear` corren automáticamente al iniciar el contenedor).
  - Para reintentos automáticos (`fiscal:process-pending`) y sincronización BCV (`bcv:sync`), asegurar ejecución periódica de `php artisan schedule:run` cada minuto en CapRover.

---

## 2026-12-18 – Captura local OCR/PDF de facturas de proveedores, adjuntos privados y alias aprendidos

- **Branch/Tag:** `master`
- **Feature/Beschreibung:** Adjuntos privados (`Attachment` en `storage/app/private`) en facturas de proveedor con visor autenticado por rol financiero, validación anti-duplicados por `(supplier_id, invoice_number)` y aviso de actualización Nota de entrega → Factura fiscal, tabla `supplier_product_aliases` con aprendizaje automático al guardar, `InvoiceExtractorInterface` + `LocalOcrInvoiceExtractor`, botón *Leer y pre-llenar* + *Modo CxP Express* en `/supplier-invoices/create`, y microservicio *stateless* `services/ocr/` (`geme-ocr`: `pypdf` Nivel 0 + `RapidOCR ONNX` Nivel 1A).
- **Neue Migrationen:**
  - `2026_12_18_100000_create_supplier_product_aliases_table`
- **Betroffene Tabellen:**
  - `supplier_product_aliases` (neue Tabelle)
  - `attachments` (polymorphe Verknüpfung zu `SupplierInvoice`)
- **Lokale Schritte:**
  - `php artisan migrate`
  - `php vendor/bin/phpunit` (231 tests, 1579 assertions)
- **Server/CapRover Schritte:**
  - App interna **`geme-ocr`** (sin dominio público, puerto `8000`, límites `1073741824` bytes RAM / `1000000000` NanoCPUs, `OCR_INTERNAL_TOKEN`, deploy desde `services/ocr/`)
  - En la app GEME (`tienda.quorixtech.eu`): añadir `INVOICE_OCR_URL=http://srv-captain--geme-ocr:8000`, `INVOICE_OCR_TOKEN=<token>`, `INVOICE_OCR_TIMEOUT=30` y **Deploy + Force Build** (migración y `view:clear`/`route:clear` corren automáticamente al iniciar).

---

## 2026-12-17 – Portal público Pago Móvil (`/pagar`), visibilidad en catálogo (`show_in_catalog`) y feed WhatsApp Business

- **Branch/Tag:** `master`
- **Feature/Beschreibung:** Portal público de comprobación/reporte de Pago Móvil (`/pagar`) con arquitectura modular de verificadores bancarios (`PagoMovilVerifierInterface`), aprobación en 1 clic desde `/pedidos`, control `show_in_catalog` (1 clic) en categorías/productos, menú *Tienda en línea* para Admin, catálogo público con Open Graph/QR/referencia Bs BCV, feed CSV para Meta / WhatsApp Business (`/catalogo/feed/meta.csv`), sincronización automática BCV y tasa por fecha de emisión/pago en Cuentas por Pagar.
- **Neue Migrationen:**
  - `2026_12_17_120000_add_show_in_catalog_to_categories_and_products`
  - `2026_12_17_130000_create_pago_movil_reports_table`
- **Betroffene Tabellen:**
  - `categories` (neue Spalte: `show_in_catalog`, default `true`)
  - `products` (neue Spalte: `show_in_catalog`, default `true`)
  - `pago_movil_reports` (neue Tabelle)
- **Lokale Schritte:**
  - `php artisan migrate`
  - `php vendor/phpunit/phpunit/phpunit tests/Feature/PublicCatalogAndMetaFeedTest.php tests/Feature/PreorderTest.php tests/Feature/BcvSettingsTest.php`
- **Server/CapRover Schritte:**
  - Deploy + Force Build (la migración y `view:clear`/`route:clear` corren automáticamente al iniciar el contenedor)

---

## 2026-11-29 – Pedidos web sin cuenta, encargos y abonos

- **Branch/Tag:** `master`
- **Feature/Beschreibung:** Pedidos en `/pedido` sin registro (cédula/RIF solo con validación de formato). Pantalla `/pedidos` para el personal: confirmar teléfono, abonos comprobados (pago móvil/transferencia sin referencias repetidas), encargos, entrega (se convierte en venta) y cancelación con devolución. Botones de pedido y WhatsApp en el catálogo. Al entregar, `orders.created_at` pasa a ser la fecha de la venta y la fecha del pedido queda en `ordered_at`.
- **Neue Migrationen:**
  - `2026_11_29_000000_add_preorder_fields`
- **Betroffene Tabellen:**
  - `orders` (neue Spalten: `customer_document`, `due_date`, `ordered_at`, `phone_confirmed_at`, `phone_confirmed_by`, `marketing_opt_in`)
  - `payments` (neue Spalten: `payer_bank`, `payer_document`, `payer_phone`, `amount_bs`, `exchange_rate`, `registered_by`)
- **Lokale Schritte:**
  - `php artisan migrate`
  - `php artisan view:clear`
  - `php artisan test --filter=PreorderTest`
  - Manuell: Pedido sin sesión → abono → entrega.
- **Server/CapRover Schritte:**
  - Datenbank-Backup vorher
  - Deploy + Force Build (die Migration läuft beim Start des Containers)
  - In `Pedidos y encargos` die WhatsApp-Nummer des Geschäfts eintragen
  - Optional `TURNSTILE_SITE_KEY` / `TURNSTILE_SECRET_KEY` für Bot-Schutz auf Pedidos

---

## 2026-08-22 – Sistema de variantes de producto (generalista)

- **Branch/Tag:** `master`
- **Feature/Beschreibung:** Productos padre con variantes hijas (color, tamaño, modelo, conexión, etc.). Cada variante tiene su propio SKU, precio y stock. Aplicable a cables, fundas, auriculares, etc. UI tipo treintaShop: en la edición del producto padre se pueden agregar/editar/eliminar variantes inline.
- **Neue Migrationen:**
  - `2026_08_22_120000_add_variant_columns_to_products_table`
  - `2026_08_22_120100_create_product_variant_attributes_table`
- **Betroffene Tabellen:**
  - `products` (neue Spalten: `parent_product_id`, `variant_attributes`)
  - `product_variant_attributes` (neue Tabelle)
- **Lokale Schritte:**
  - `php artisan migrate`
  - `php artisan view:clear`
  - Manuell: Producto padre con variantes erstellen, TPV/Catálogo prüfen.
- **Server/CapRover Schritte:**
  - Deploy aktueller `master`-Stand
  - Im App-Container:
    - `php artisan migrate --force`
    - `php artisan view:clear`
  - Manuell: Producto mit Varianten erstellen, TPV zeigt Varianten korrekt an, Catálogo zeigt Preisspanne und Varianten-Tabelle.

---

## 2026-06-30 – Multi-Location TPV, Galería de productos, QR en catálogo

- **Branch/Tag:** `master`
- **Feature/Beschreibung:** Varias ubicaciones de venta para el TPV, galería de imágenes por producto con foto principal, imágenes más grandes en TPV/catálogo, QR en catálogo y TPV para consultar ficha del producto.
- **Neue Migrationen:**
  - `2026_06_30_100000_create_sales_locations_table`
  - `2026_06_30_100100_add_sales_location_id_to_cash_shifts_and_orders`
  - `2026_06_30_100200_create_product_images_table`
- **Betroffene Tabellen:**
  - `sales_locations` (neue Tabelle)
  - `cash_shifts` (neue Spalte: `sales_location_id`)
  - `orders` (neue Spalte: `sales_location_id`)
  - `product_images` (neue Tabelle)
- **Lokale Schritte:**
  - `php artisan migrate`
  - `php artisan view:clear`
  - Manuell: Ubicaciones de venta anlegen, productos con mehreren Bildern erstellen, TPV-Modal/QR testen, catálogo prüfen.
- **Server/CapRover Schritte:**
  - Deploy aktueller `master`-Stand
  - Im App-Container:
    - `php artisan migrate --force`
    - `php artisan view:clear`
  - Manuell: TPV, catálogo, Administración → Ubicaciones de venta prüfen.

---

## 2026-07-04 – Dashboard UI/UX: resumen al final, acceso admin/supervisor, responsive y contraste

- **Branch/Tag:** `master`
- **Feature/Beschreibung:** Rediseño del dashboard/landing page: módulos primero, estado de caja destacado, resumen del negocio y ventas del mes movidos al final y restringidos a admin/supervisor, layouts ahora respetan el tema (colores claro/oscuro), mejoras de contraste (evitar grises/muted sobre fondos blancos), optimización responsive para móviles.
- **Neue Migrationen:** keine
- **Betroffene Tabellen:** keine
- **Lokale Schritte:**
  - `php artisan view:clear`
  - Manuell: Dashboard mit Admin- und Nicht-Admin-Benutzer prüfen, Menü/Kontrast auf Smartphone-Bildschirmen testen.
- **Server/CapRover Schritte:**
  - Deploy aktueller `master`-Stand
  - Im App-Container:
    - `php artisan view:clear`
  - Manuell: Dashboard für Admin/Supervisor und andere Rollen prüfen, Farbkontrast und Mobile-Ansicht testen.

---

## 2026-01-17 – Finanzen-Modul (Ausgaben & Kategorien)

- **Branch/Tag:** `main`
- **Feature/Beschreibung:** Neues Finanzen-Modul mit Ausgaben (gastos/consumos) und Kostenkategorien.
- **Neue Migrationen:**
  - `2026_01_17_150000_create_expense_categories_table`
  - `2026_01_17_150100_create_expenses_table`
- **Betroffene Tabellen:**
  - `expense_categories` (z.B. `id`, `name`, `is_active`, Timestamps)
  - `expenses` (z.B. `id`, `date`, `amount`, `type`, `expense_category_id`, `payment_method`, `note`, Timestamps)
- **Lokale Schritte:**
  - `php artisan migrate`
  - Manuell: Kategorien anlegen/bearbeiten/löschen, Ausgaben erfassen, Filtern testen.
- **Server/CapRover Schritte:**
  - Deploy aktueller `main`-Stand
  - Im App-Container:
    - `php artisan migrate --force`
  - Manuell: Zugriff auf `/finances` und `/finances/categories` prüfen, Menüpunkte sichtbar nur für Admin und bei aktiviertem `finances_enabled`.

## 2026-06-23 – Landing Page, Dashboard, TPV-Tour, SENIAT Libro Electrónico

- **Branch/Tag:** `master`
- **Feature/Beschreibung:** Öffentliche Landing Page, Dashboard mit KPIs/Chart, POS-Tour, Supplier-Form-Tour, SENIAT Libro Electrónico (XML-Export, Steuerbericht), Kunden-RIF-Auswahl im POS.
- **Neue Migrationen:**
  - `2026_06_22_153700_add_location_fields_to_products_table`
  - `2026_06_22_153800_add_description_zh_to_products_table`
  - `2026_06_22_154000_create_cash_shifts_table`
  - `2026_06_22_154100_create_delivery_infos_table`
  - `2026_06_22_154200_create_orders_table`
  - `2026_06_22_154300_create_order_items_table`
  - `2026_06_22_154400_create_payments_table`
  - `2026_06_22_154500_create_credit_notes_table`
  - `2026_06_22_154600_create_credit_note_items_table`
  - `2026_06_22_154700_create_debit_notes_table`
  - `2026_06_22_154800_create_debit_note_items_table`
  - `2026_06_22_154900_add_delivery_infos_order_fk`
  - `2026_06_22_155000_add_warehouse_to_stock_tables`
  - `2026_06_22_155100_add_location_to_stock_tables`
  - `2026_06_22_155200_add_detail_fields_to_locations`
  - `2026_06_23_000001_add_seniat_fields_to_fiscal_ledgers`
  - `2026_06_23_000002_add_seniat_fields_to_orders`
- **Betroffene Tabellen:**
  - `orders`, `order_items`, `payments`, `cash_shifts`, `delivery_infos`, `credit_notes`, `credit_note_items`, `debit_notes`, `debit_note_items`
  - `fiscal_ledgers` (neue SENIAT-Spalten)
  - `products` (Lager-/Standort-Felder)
  - `stock_items`, `stock_movements` (warehouse/location)
  - `locations` (detail-Felder)
- **Lokale Schritte:**
  - `php artisan migrate`
  - `php artisan view:clear`
  - Manuell: Landing Page, Dashboard, POS, Libro Electrónico, Steuerbericht testen
- **Server/CapRover Schritte:**
  - Deploy aktueller `master`-Stand
  - Im App-Container:
    - `php artisan migrate --force`
    - `php artisan view:clear`
  - App-Config (falls noch nicht geschehen):
    - Port: `80`
    - HTTP-Settings: Enable HTTPS, Force HTTPS empfohlen
    - Env-Variablen: APP_KEY, DB_HOST, DB_DATABASE, DB_USERNAME, DB_PASSWORD, APP_URL, APP_ENV=production, APP_DEBUG=false, etc. (siehe `.env.example`)
  - Manuell: Landing Page, Dashboard, POS, `/fiscal-ledger`, `/fiscal-ledger/tax-report` prüfen
