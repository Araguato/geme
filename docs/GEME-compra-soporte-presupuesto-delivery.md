# GEME — Compra según soporte, nota de entrega restringida y presupuesto en línea

| | |
|---|---|
| **Fecha** | 15 de diciembre de 2026 |
| **Estado** | Implementado en `C:\geme`, sin commit. Pendiente: `php artisan migrate`, pruebas y revisión |
| **Base** | `Araguato/geme`, rama master |

## 1. Compra según soporte

- Migración `2026_12_15_000000_add_support_type_to_supplier_invoices`: columna `support_type` (`factura` por defecto, `nota_entrega`, `ticket`, `sin_soporte`).
- Formulario de factura de proveedor: selector "Soporte recibido" con ayuda contextual.
- `PurchaseService::saveInvoiceWithItems`: el inventario entra siempre; solo con `factura` se registra el asiento en el libro de compras (`FiscalLedgerService::recordPurchase`). Con ticket o sin papel, la compra queda fuera del libro fiscal. Si al editar cambia el soporte, el asiento anterior se retira y se recalcula la cadena de integridad.
- Cuando llegue la factura de una compra marcada `nota_entrega`, se edita la compra, se cambia el soporte a `factura` y se completan número y control; el asiento entra con esa edición.

## 2. Nota de entrega restringida a gerencia

- `PosController`: si `document_kind = nota_entrega` y el usuario no es admin ni supervisor, la venta se rechaza con mensaje claro.
- `pos/index.blade.php`: la opción "Nota de entrega (sin factura)" solo se muestra a admin y supervisor. El resto vende con el documento que fija la configuración.
- Queda igual que el criterio de reembolsos del RMA (`REFUND_ROLES = ['admin','supervisor']`).

## 3. Presupuesto en línea

- Migración `2026_12_15_000100_add_presupuesto_to_orders`: columna `orders.is_presupuesto` (boolean, por defecto false).
- Checkout público: dos botones, "Enviar pedido" y "Solo pedir presupuesto". El presupuesto se guarda como pedido web con `is_presupuesto = true`, número `PRES-XXXXXXXX`, mismo cálculo de total y misma verificación de disponibilidad, sin compromiso de compra.
- Pantalla de confirmación pública: indica que es solo un presupuesto.
- Personal (Pedidos y encargos): los presupuestos aparecen con la insignia "Presupuesto"; la ficha muestra un aviso y el botón "Convertir en pedido" (`POST pedidos/{order}/convertir`), que verifica disponibilidad, quita la marca y queda auditado (`presupuesto_convertido`).
- Mientras es presupuesto: no admite abonos ni entrega; al convertir, fluye como cualquier encargo (confirmación de teléfono, abonos, entrega como venta).

## 4. Venta en línea y delivery (ya existían, verificado)

- Venta en línea: catálogo público con carrito, checkout sin cuenta, confirmación y enlace por WhatsApp. Enlace visible en el layout público.
- Delivery: el checkout ya pedía `delivery_method` (retiro o entrega a domicilio con dirección, ciudad, fecha deseada e instrucciones), guardado en `delivery_infos` con estado. No existe módulo de reparto (repartidor, zonas, costo de envío); la entrega es administrativa.

## 5. Pruebas y despliegue

1. `php artisan migrate --force`
2. Revisar: registrar una compra con soporte "Solo ticket" y verificar que no entra al libro de compras; vender en caja como cajero (sin opción de nota de entrega) y como admin; enviar un presupuesto web y convertirlo.
3. Ampliar `tests/Feature` (FiscalLedger, Pos, Preorder) con los tres casos antes de desplegar.

## 6. Ajustes tras la primera corrida de pruebas (15-12-2026)

- `submit` del checkout pasó a `nullable` con valor por defecto `pedido` (las pruebas y cualquier cliente antiguo que publique el formulario siguen funcionando).
- `DeliveryNoteTest`: las ventas con nota de entrega ahora las hace un supervisor, y `test_cashier_cannot_invoice_or_list_delivery_notes` verifica además que el cajero no pueda vender con nota de entrega por la ruta directa (renombrado a `test_cashier_cannot_sell_with_delivery_note_nor_invoice_or_list_them`).
- Fallos ajenos a este cambio, de entorno local: `ZipArchive` no encontrado (habilitar la extensión `zip` de PHP en php.ini) y `fiscal:repair-sales-ledger` no encontrado por el test (`RepairSalesLedger.php` existe en `app/Console/Commands`; verificar `php artisan list | Select-String repair`).
