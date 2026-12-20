# Dossier Técnico-Fiscal de Cumplimiento SENIAT — GEME ERP

| Campo | Detalle |
|---|---|
| **Sistema** | GEME ERP / TPV (`Araguato/geme`) |
| **Proveedor tecnológico** | Quorix Tech / Quorisk |
| **Versión del documento** | 1.0 |
| **Fecha** | 20 de diciembre de 2026 |
| **Versión de código verificada** | Commit `5f6d57a` (rama `master`, 235 pruebas automatizadas en verde) |
| **Marco normativo de referencia** | Providencia **SNAT/2026/00093** (G.O. 43.484, vigente desde 19-04-2027), Providencia **SNAT/2026/00084** (G.O. 43.435), Ley del IVA y su Reglamento, Art. 177 Reglamento de la LISR |
| **Destinatarios** | Asesores tributarios, contadores, clientes (contribuyentes), auditoría interna y soporte ante inspecciones del SENIAT |

> **Aviso legal:** Este documento describe con precisión la arquitectura, controles y estado actual de implementación de GEME. Las referencias normativas sobre la Providencia SNAT/2026/00093 provienen de boletines técnicos tributarios; antes de activar la facturación fiscal definitiva de cada comercio, un contador o asesor tributario en Venezuela debe validar los requisitos frente al texto íntegro de la Gaceta Oficial 43.484.

---

## 1. Resumen ejecutivo

1. **Situación frente a la homologación de software:** La Providencia **SNAT/2026/00084** (G.O. 43.435, 12-08-2026) derogó la Providencia SNAT/2024/000121 (homologación obligatoria de sistemas administrativos). En consecuencia, el marco vigente exige que el contribuyente emita facturas mediante un **medio autorizado** (imprenta digital/proveedor autorizado, portal/app del SENIAT o máquina fiscal), y no mediante homologación previa del ERP.
2. **Estado técnico actual de GEME (dic. 2026):** GEME cumple hoy con los controles internos de registro contable-fiscal, valoración en **Bolívares (VES)** a tasa oficial **BCV**, libros de Compras/Ventas (netos de Notas de Crédito), Libro de Entradas y Salidas de Inventario (Art. 177 RLISR), trazabilidad de anulaciones sin borrado, validación de RIF Módulo 11, cadena de integridad **SHA-256**, modo Pre-fiscal / Fiscal y gestión documental de contingencias con relación exportable a PDF.
3. **Brecha restante antes del 19 de abril de 2027:** GEME cuenta con la arquitectura desacoplada de emisión (`FiscalProvider` + cola de reintentos + contingencia), pero **aún no incluye un conector productivo con una imprenta digital autorizada específica** (ni emisión fiscal de notas de crédito/débito vía esa imprenta). Su incorporación es la última fase previa a la entrada en vigor de SNAT/2026/00093.

---

## 2. Delimitación de responsabilidades (Quorix Tech vs. Contribuyente)

Al entregar GEME a múltiples comercios (50+ clientes), es indispensable separar con claridad qué garantiza el software y qué constituye obligación legal indelegable del contribuyente ante el SENIAT:

| Ámbito | Responsabilidad de Quorix Tech (GEME) | Responsabilidad del Contribuyente (Cliente) |
|---|---|---|
| **Medio de emisión autorizado** | Proveer la integración API con las imprentas digitales soportadas y mantener la cola de emisión/reintentos. | Contratar una imprenta digital autorizada (o máquina fiscal) vigente ante el SENIAT y cargar sus credenciales en GEME. |
| **Notificaciones ante el SENIAT** | Proveer la documentación técnica del ERP y el procedimiento de apertura fiscal limpia. | Comunicar al SENIAT el cambio de medio de emisión, registrar su domicilio/RIF real y presentar declaraciones mensuales. |
| **Integridad de registros** | Impedir borrado de ventas en la interfaz, mantener cadena SHA-256 en órdenes, notas de crédito y libros, y registrar auditoría (`AuditLog`). | No alterar datos por fuera de la aplicación, controlar los usuarios/roles asignados y revisar periódicamente los cierres. |
| **Contingencia** | Registrar facturas de talonario, alertar el plazo de remisión (día siguiente) y generar la relación imprimible/PDF. | Disponer de talonario físico de imprenta autorizada para fallas prolongadas y remitir el respaldo PDF en el plazo legal. |
| **Libros y declaraciones** | Generar Libros de Compras/Ventas en Bs. (XML y pantalla), Resumen de Impuestos y Libro de Inventario Art. 177 RLISR. | Revisar y validar los libros junto a su contador público antes de declarar ante el portal del SENIAT. |
| **Respaldos y conservación** | Proveer respaldo de base de datos, almacenamiento persistente y aislamiento por cliente. | Conservar copias de respaldo contables y fiscales durante el plazo legal de prescripción tributaria. |

---

## 3. Arquitectura de control fiscal

```mermaid
flowchart LR
    A[TPV / Pedidos / Notas de Entrega] --> B[Venta inmutable<br/>tasa BCV histórica]
    B --> C[Firma SHA-256<br/>orders.hash_actual]
    B --> D[Libro Electrónico IVA<br/>en Bs. + hash-chain]
    B --> E{Modo Fiscal y<br/>medio activo?}
    E -- No / Pre-fiscal --> F[Comprobante interno<br/>sin validez fiscal]
    E -- Sí --> G[Cola Fiscal<br/>fiscal_documents]
    G --> H[Driver Imprenta Digital<br/>Autorizada]
    H -- OK --> I[N° Factura + N° Control<br/>actualiza Orden y Libro]
    H -- Error red/5xx --> J[Reintentos automáticos<br/>fiscal:process-pending]
    H -- Falla prolongada --> K[Contingencia Talonario<br/>+ Reporte PDF día siguiente]
```

### Modos de operación explícitos (`OperationMode`)
- **Modo Pre-fiscal (`pre_fiscal`):** para comercios en etapa informal o de pruebas previas a formalización. Pausa automáticamente la emisión fiscal externa, permite operar sin RIF y rotula todo comprobante del TPV como **`COMPROBANTE INTERNO · SIN VALIDEZ FISCAL`**.
- **Modo Fiscal (`fiscal`):** exige RIF de la empresa en configuración, habilita la emisión por medio autorizado y marca la fecha de formalización. El paso de informal a formal se ejecuta mediante el procedimiento de base de datos limpia documentado en `docs/GEME-activacion-fiscal-apertura.md`, arrancando el Libro Electrónico y su cadena de integridad desde el asiento #1 con inventario inicial de apertura.

---

## 4. Matriz de cumplimiento técnico-fiscal (Estado a commit `5f6d57a`)

| # | Requisito legal / fiscal | Estado | Implementación técnica en GEME | Evidencia / Pruebas |
|---|---|---|---|---|
| 1 | **Emisión por medio digital autorizado** (SNAT/2026/00093) | ⚠️ **Base lista; falta driver real** | Interfaz `FiscalProvider`, gestor `FiscalManager`, cola `FiscalEmissionService`, job asíncrono `IssueFiscalDocument`, entorno `test`/`production` y proveedor simulado `SandboxProvider` (prefijo `PRUEBA-`, sin validez fiscal). | `FiscalEmissionTest` (12 tests) |
| 2 | **Número de factura y número de control** | ✅ **Soportado** | Columnas `fiscal_documents.invoice_number`, `control_number`, `provider_reference`; sincronización automática con `orders.external_invoice_number` y `fiscal_ledgers.control_number` al emitirse o registrarse en contingencia. | `FiscalEmissionTest` |
| 3 | **Requisitos del comprobante / factura** (emisor, adquirente, fecha/hora, marca `(E)`, desglose IVA, moneda extranjera + tasa BCV + Bs.) | ✅ **Implementado** | `FiscalPayloadBuilder` construye la estructura normalizada completa. `resources/views/pos/ticket.blade.php` imprime razón social, RIF y domicilio fiscal del emisor, nombre y RIF/cédula del adquirente, fecha y hora, marca `(E)` en ítems exentos, base imponible e IVA por alícuota, total USD y equivalente en Bs. con tasa BCV e IVA en Bs. | `FiscalEmissionTest`, `SeniatComplianceFixesTest` |
| 4 | **Validación de RIF / Cédula** | ✅ **Implementado** | `RifValidator` normaliza formato (`V`, `E`, `J`, `G`, `P`, `C`) y verifica el **dígito verificador oficial Módulo 11 del SENIAT** para RIFs completos (9 dígitos). | `FiscalEmissionTest`, `SeniatComplianceFixesTest` |
| 5 | **Libros de Compras y Ventas en Bolívares (VES)** | ✅ **Implementado** | `FiscalLedger::amountInBs()` convierte cada asiento a Bolívares usando su tasa BCV histórica (o preserva montos ya registrados en `VES`). `FiscalLedgerController` (Libro Electrónico y Resumen de Impuestos) y `SeniatXmlService` operan en `VES` y alertan si algún registro en divisas carece de tasa. | `SalesLedgerAmountsTest`, `SeniatComplianceFixesTest` |
| 6 | **Tratamiento de Notas de Crédito en Libros e IVA** | ✅ **Implementado** | `FiscalLedger::sign()` aplica signo negativo (`-1`) a `NOTA_CREDITO` en los totales del Libro Electrónico, el Resumen anual/mensual de IVA y la exportación XML SENIAT (`<TotalMonto>`, `<TotalBaseImponible>`, `<TotalIva>` y `<Operacion>`). | `SaleVoidTest`, `RmaWarrantyTest`, `SeniatComplianceFixesTest` |
| 7 | **Anulaciones sin borrado físico y Notas de Crédito** | ⚠️ **Interna lista; NC fiscal pendiente de driver** | `OrderVoidService` nunca borra órdenes ni asientos: marca `status = cancelled`, revierte inventario/caja, emite `CreditNote` con `affected_document_number` y registra asiento `NOTA_CREDITO` en el libro. **Bloquea explícitamente** anular una factura emitida por una imprenta real hasta disponer del driver de NC fiscal. | `SaleVoidTest` (7 tests), `RmaWarrantyTest` |
| 8 | **Notas de Entrega y conversión a Factura** | ✅ **Implementado** | Las notas de entrega quedan marcadas como documento sin validez fiscal y no entran al libro hasta que Gerencia/Contable las convierte en factura (`DeliveryNoteController::invoice`), aplicando la tasa BCV del día de facturación. | `DeliveryNoteTest` |
| 9 | **Manejo de Contingencias (talonario + remisión PDF al día siguiente)** | ✅ **Implementado** | Registro manual de factura y n.º de control de talonario (`fiscal_contingency` auditado), cálculo de vencimiento al cierre del día siguiente (`reportDueAt`, `isReportOverdue`), alerta visual en bandeja, relación formal imprimible/PDF (`/fiscal-documents/contingency-report`) con totales en USD y Bs., y marcado auditado de remisión (`fiscal_contingency_reported`). | `FiscalEmissionTest`, `SeniatComplianceFixesTest` |
| 10 | **Libro de Entradas y Salidas de Inventario (Art. 177 RLISR)** | ✅ **Implementado** | `InventoryBookService` consolida por mes y producto: existencia inicial, entradas, salidas, retiros, autoconsumo y existencia final en **unidades, USD y Bolívares valorados a la tasa BCV del día de cada movimiento**, con cierres mensuales (`InventoryBookClosure`). | `InventoryBookTest` |
| 11 | **Tasa oficial BCV histórica** | ✅ **Implementado** | `ExchangeRateService` + `BcvSyncService` (`bcv:sync` programado 2 veces/día en zona `America/Caracas`), importación de histórico diario y almacenamiento de `orders.exchange_rate` y `supplier_invoices.bcv_rate_at_issue` por operación (sin sobrescribir tasas pasadas). | `BcvSettingsTest`, `SeniatComplianceFixesTest` |
| 12 | **Integridad, inalterabilidad y auditoría** | ✅ **Implementado** | Cadena criptográfica **SHA-256** activa en `orders` (`signFinalOrder`), `credit_notes` (`signCreditNote`) y `fiscal_ledgers` (`recalculateLedgerChainFrom`), con verificadores (`verifyLedgerChain`, `verifyOrdersChain`, `verifyCreditNotesChain`) e indicador en vivo en el Libro Electrónico. Registro `AuditLog` (usuario, acción, antes/después, IP, agente) y control de acceso por rol (Admin, Supervisor, Contable, Cajero, Vendedor, Almacenista). | `SeniatComplianceFixesTest`, `RoleAccessAndPosStockTest` |
| 13 | **Reintentos automáticos de emisión** | ✅ **Programado en app; activar cron en servidor** | Comando `fiscal:process-pending` con espera exponencial (1, 2, 4… hasta 60 min, máx. 8 intentos) agendado cada minuto en `routes/console.php`. Requiere invocar `php artisan schedule:run` cada minuto en el entorno de despliegue (CapRover). | `FiscalEmissionTest`, `SeniatComplianceFixesTest` |
| 14 | **Seguridad de información y privacidad (ISO 27001)** | ✅ **Implementado** | Aislamiento por base de datos dedicada por cliente, cabeceras `Cache-Control: no-store, private` en respuestas autenticadas, Service Worker sin caché de HTML ni datos de sesión, credenciales externas cifradas con `APP_KEY`, adjuntos privados servidos solo a roles financieros. | `ServiceWorkerCacheSecurityTest`, `AiOptInTest`, `SupplierInvoiceOcrAndAttachmentsTest` |

---

## 5. Procedimientos operativos para auditoría o inspección del SENIAT

### 5.1 Qué entregar ante una inspección fiscal (exportable desde GEME en minutos)
Con perfil **Admin** o **Contable**, el comercio puede extraer de inmediato:
1. **Libro Electrónico de Ventas y Libro de Compras por período** (`/fiscal-ledger`): vista tabular en Bolívares con totales netos, verificación visual de cadena **SHA-256 íntegra** y descarga del archivo **XML** (`LibroVentas_AAAA-MM_RIF.xml` / `LibroCompras_AAAA-MM_RIF.xml`).
2. **Resumen anual de impuestos** (`/fiscal-ledger/tax-report`): consolidado mensual en Bolívares de compras, ventas, IVA débito/crédito, retenciones y diferencia neta de IVA.
3. **Libro de Entradas y Salidas de Inventario — Art. 177 RLISR** (`/libro-inventario`): reporte mensual en unidades, USD y Bolívares con cierres mensuales.
4. **Bandeja de Documentos Fiscales y Relación de Contingencias** (`/fiscal-documents` y `/fiscal-documents/contingency-report`): trazabilidad de facturas emitidas, errores, reintentos y soporte PDF de facturas emitidas en talonario durante contingencias.
5. **Registro de Auditoría** (`audit_logs`): historial de anulaciones, cambios de medio de emisión fiscal, registros de contingencia y cambios de configuración.
6. **Respaldo íntegro de base de datos** (`/backup/database`): exportación completa para archivo histórico o auditoría externa.

### 5.2 Procedimiento en caso de contingencia (falla eléctrica o de internet)
1. Si la imprenta digital no responde durante una venta, el TPV **no bloquea el cobro**: la venta se guarda y el documento queda en estado `pending` o `error` con reintento automático.
2. Si la falla es prolongada y el comercio emite factura en **talonario físico autorizado**, el personal autorizado (Admin/Supervisor/Contable) registra en `/fiscal-documents` el **N.º de factura** y **N.º de control** del talonario (estado `contingency`).
3. El sistema actualiza automáticamente la orden y el Libro de Ventas con esos números, deja trazabilidad en `AuditLog` y muestra el recordatorio de vencimiento (cierre del día siguiente).
4. Desde el botón **Imprimir / PDF contingencia** (`/fiscal-documents/contingency-report`), se genera la relación formal en PDF para remitir al SENIAT o a la imprenta digital y se marca como remitida (`reported_at` auditado).

---

## 6. Plan de cierre antes del 19 de abril de 2027

| Fase | Acción | Responsable | Fecha objetivo |
|---|---|---|---|
| **1. Validación legal** | Revisar este dossier junto con el texto íntegro de la **G.O. 43.484 (SNAT/2026/00093)** con un asesor tributario en Venezuela y confirmar formatos definitivos de libros/PDF de contingencia. | Dirección + Asesor tributario | Ene. 2027 |
| **2. Selección de imprenta digital** | Elegir 1–2 imprentas digitales autorizadas por el SENIAT con API documentada, entorno *sandbox*, soporte de NC/ND y consulta de estado idempotente. | Quorix Tech | Ene. 2027 |
| **3. Driver productivo + NC/ND fiscales** | Implementar el driver `FiscalProvider` real (credenciales cifradas, selector `test`/`production`, descarga del PDF oficial de la imprenta y emisión de Notas de Crédito/Débito fiscales). | Desarrollo GEME | Feb. 2027 |
| **4. Activación de `schedule:run` en producción** | Configurar la ejecución cada minuto de `php artisan schedule:run` en CapRover (cubre `fiscal:process-pending` y `bcv:sync`). | Operaciones / Infraestructura | Feb. 2027 |
| **5. Piloto y pase a producción** | Pruebas integrales en entorno de pruebas de la imprenta, piloto en `tienda.quorixtech.eu` y actualización de las instancias cliente antes de la fecha legal. | Quorix Tech + Clientes | Mar. – Abr. 2027 (antes del 19-04-2027) |

---

## 7. Evidencia técnica de verificación automatizada

Ejecución verificada sobre el commit `5f6d57a` (`php artisan test`): **235 pruebas pasadas, 0 fallos (1.647 aserciones)**, incluyendo las suites fiscales y de control:

- `tests/Feature/SeniatComplianceFixesTest.php` — resta de Notas de Crédito y conversión a Bs. en XML/Libro/Resumen, preservación de tasa histórica y RIF, campos formales del ticket, cadena SHA-256 en órdenes/NC/libro con detección de manipulación, reporte de contingencia, planificador y Módulo 11 de RIF.
- `tests/Feature/FiscalEmissionTest.php` — cola de emisión, no duplicación, reintentos, contingencia con vencimiento y remisión, payload SNAT/2026/00093, permisos y ticket.
- `tests/Feature/SaleVoidTest.php` — anulación inmutable, reverso de inventario/caja, Nota de Crédito y bloqueo sobre facturas fiscales reales emitidas.
- `tests/Feature/SalesLedgerAmountsTest.php` — desglose de base imponible, exento, IVA y total en libro de ventas.
- `tests/Feature/DeliveryNoteTest.php` — separación fiscal de notas de entrega y conversión a factura con tasa del día.
- `tests/Feature/InventoryBookTest.php` — Libro de Entradas y Salidas de Inventario (Art. 177 RLISR) en unidades, USD y Bs.
- `tests/Feature/OperationModeTest.php` — separación Modo Pre-fiscal vs. Modo Fiscal y formalización.
- `tests/Feature/BcvSettingsTest.php` — sincronización automática e histórico de tasas BCV.
