<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\Print3dCalculatorController;
use App\Http\Controllers\Print3dSettingsController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\RecipeController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\RmaController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SupplierInvoiceController;
use App\Http\Controllers\SupplierPaymentController;
use App\Http\Controllers\AccountsPayableDashboardController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\ErrorReportController;
use App\Http\Controllers\LicenseController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ExpenseCategoryController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\CashShiftController;
use App\Http\Controllers\WarehouseController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\UnitConversionAdminController;
use App\Http\Controllers\RecurringSupplierInvoiceController;
use App\Http\Controllers\HelpCenterController;
use App\Http\Controllers\FiscalDocumentController;
use App\Http\Controllers\FiscalLedgerController;
use App\Http\Controllers\PartyController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PayrollPeriodController;
use App\Http\Controllers\PayrollRunController;
use App\Http\Controllers\PayrollEntryController;
use App\Http\Controllers\PublicOrderController;
use App\Http\Controllers\PublicPagoMovilController;
use App\Http\Controllers\PreorderController;
use App\Http\Controllers\CustomerRegistrationController;
use App\Http\Controllers\LoginLogController;
use App\Http\Controllers\SalesLocationController;
use App\Http\Controllers\AccountingDashboardController;
use App\Http\Controllers\InventoryDashboardController;
use App\Http\Controllers\SalesReportController;
use App\Http\Controllers\AiSettingsController;
use App\Http\Controllers\MailSettingsController;
use App\Http\Controllers\MarketingController;
use App\Http\Controllers\OrderVoidController;
use App\Http\Controllers\DeliveryNoteController;
use App\Http\Controllers\SupplierInvoiceOcrController;
use App\Http\Controllers\SupplierInvoiceProductController;
use App\Http\Controllers\InventoryBookController;
use App\Http\Controllers\TvDisplayController;
use App\Http\Controllers\WebcastController;
use Illuminate\Support\Facades\Route;

// Grupos de roles (misma matriz que el menú en resources/views/layout.blade.php)
$staff = 'role:admin|supervisor|contable|cajero|vendedor|almacenista|despachador';
$sales = 'role:admin|supervisor|cajero|vendedor';
$inventory = 'role:admin|supervisor|almacenista';
$management = 'role:admin|supervisor';
$finance = 'role:admin|supervisor|contable';
$adminOnly = 'role:admin';
$warranty = 'role:admin|supervisor|cajero|vendedor|almacenista';

Route::get('/', function () {
    return view('welcome');
});

// Catálogo público para clientes
Route::get('catalogo', [CatalogController::class, 'index'])->name('catalog.index');
Route::get('catalogo/feed/meta.csv', [CatalogController::class, 'metaFeed'])->name('catalog.feed.meta');
Route::get('catalogo/barcode/{barcode}', [CatalogController::class, 'showByBarcode'])->name('catalog.showByBarcode');
Route::get('catalogo/{product}', [CatalogController::class, 'show'])->name('catalog.show');

// Pantalla Smart TV dinámica (desactivada por defecto; activable por tienda en /settings/tv)
Route::get('tv', [TvDisplayController::class, 'show'])->name('tv.show');
Route::get('tv/data', [TvDisplayController::class, 'data'])->name('tv.data');

// Sala interactiva de Webcast (video en vivo + chat sin registro; desactivada por defecto)
Route::get('webcast', [WebcastController::class, 'show'])->name('webcast.show');
Route::get('webcast/state', [WebcastController::class, 'state'])->name('webcast.state');
Route::post('webcast/messages', [WebcastController::class, 'storeMessage'])
    ->middleware('throttle:webcast-chat')->name('webcast.messages.store');

// Páginas legales
Route::get('terminos', function () {
    return view('legal.terms');
})->name('legal.terms');

Route::get('privacidad', function () {
    return view('legal.privacy');
})->name('legal.privacy');

// Registro de clientes (protegido con Cloudflare Turnstile)
Route::get('registro-cliente', [CustomerRegistrationController::class, 'create'])->name('customer.register');
Route::post('registro-cliente', [CustomerRegistrationController::class, 'store'])->name('customer.register.store');

// Registro de logins (solo admin)
Route::middleware(['auth', $adminOnly])->get('admin/login-logs', [LoginLogController::class, 'index'])->name('login-logs.index');

// Ubicaciones de venta (admin)
Route::middleware(['auth', $adminOnly])->resource('admin/sales-locations', SalesLocationController::class)->names('sales-locations');

// Pedidos en línea: sin cuenta; el personal confirma cada pedido
Route::get('pedido', [PublicOrderController::class, 'index'])->name('public.order.index');
Route::post('pedido/carrito', [PublicOrderController::class, 'addToCart'])->name('public.cart.add');
Route::get('pedido/carrito', [PublicOrderController::class, 'cart'])->name('public.cart');
Route::post('pedido/carrito/quitar', [PublicOrderController::class, 'removeFromCart'])->name('public.cart.remove');
Route::get('pedido/checkout', [PublicOrderController::class, 'checkout'])->name('public.checkout');
Route::post('pedido', [PublicOrderController::class, 'store'])
    ->middleware('throttle:public-orders')->name('public.order.store');
Route::get('pedido/confirmado', [PublicOrderController::class, 'success'])->name('public.order.success');

// Portal público de reporte/comprobación de Pago Móvil (sin cuenta; valida pedido + cédula/RIF)
Route::get('pagar', [PublicPagoMovilController::class, 'lookup'])->name('public.pagomovil.lookup');
Route::post('pagar/buscar', [PublicPagoMovilController::class, 'find'])
    ->middleware('throttle:public-payments')->name('public.pagomovil.find');
Route::get('pagar/{orderNumber}', [PublicPagoMovilController::class, 'show'])->name('public.pagomovil.show');
Route::post('pagar/{orderNumber}', [PublicPagoMovilController::class, 'store'])
    ->middleware('throttle:public-payments')->name('public.pagomovil.store');

Route::get('/license', [LicenseController::class, 'show'])->name('license.show');
Route::post('/license', [LicenseController::class, 'activate'])->name('license.activate');

// Dashboard Jetstream
Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified', $staff])->name('dashboard');

// Rutas para cualquier usuario autenticado
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Inicio según el rol (TPV, almacén, finanzas o panel general)
    Route::get('/', fn () => redirect()->route(auth()->user()->homeRouteName()));
    Route::get('inicio', fn () => redirect()->route(auth()->user()->homeRouteName()))->name('home');

    // Reporte de errores / problemas
    Route::get('error-report', [ErrorReportController::class, 'create'])->name('error-report.create');
    Route::post('error-report', [ErrorReportController::class, 'store'])->name('error-report.store');
});

// Personal (cualquier rol interno)
Route::middleware(['auth', $staff])->group(function () {
    Route::get('staff', function () {
        return redirect()->route('dashboard');
    })->name('staff.home');

    Route::get('ayuda', [HelpCenterController::class, 'index'])->name('help.index');

    // Consulta de productos (solo lectura)
    Route::get('products/search', [ProductController::class, 'search'])->name('products.search');
    Route::get('products/api-search', [ProductController::class, 'apiSearch'])->name('products.api-search');
});

// Ventas: TPV y caja
Route::middleware(['auth', $sales])->group(function () {
    Route::get('pos', [PosController::class, 'index'])->name('pos.index');
    Route::post('pos', [PosController::class, 'store'])->name('pos.store');
    Route::get('pos/ticket/{order}', [PosController::class, 'ticket'])->name('pos.ticket');
    Route::get('cash-shifts', [CashShiftController::class, 'index'])->name('cash-shifts.index');
    Route::post('cash-shifts/open', [CashShiftController::class, 'open'])->name('cash-shifts.open');
    Route::post('cash-shifts/close', [CashShiftController::class, 'close'])->name('cash-shifts.close');

    // Alta rápida de clientes desde el TPV
    Route::get('parties/create', [PartyController::class, 'create'])->name('parties.create');
    Route::post('parties', [PartyController::class, 'store'])->name('parties.store');
});

// Pedidos y encargos: seguimiento, abonos y entrega
Route::middleware(['auth', $sales])->group(function () {
    Route::get('pedidos', [PreorderController::class, 'index'])->name('preorders.index');
    Route::get('pedidos/nuevo', [PreorderController::class, 'create'])->name('preorders.create');
    Route::post('pedidos', [PreorderController::class, 'store'])->name('preorders.store');
    Route::get('pedidos/{order}', [PreorderController::class, 'show'])->name('preorders.show');
    Route::put('pedidos/{order}', [PreorderController::class, 'update'])->name('preorders.update');
    Route::post('pedidos/{order}/telefono', [PreorderController::class, 'confirmPhone'])->name('preorders.phone');
    Route::post('pedidos/{order}/abonos', [PreorderController::class, 'payment'])->name('preorders.payment');
    Route::post('pedidos/{order}/pagomovil/{report}/aprobar', [PreorderController::class, 'approvePagoMovil'])->name('preorders.pagomovil.approve');
    Route::post('pedidos/{order}/pagomovil/{report}/rechazar', [PreorderController::class, 'rejectPagoMovil'])->name('preorders.pagomovil.reject');
    Route::post('pedidos/{order}/entregar', [PreorderController::class, 'deliver'])->name('preorders.deliver');
    Route::post('pedidos/{order}/convertir', [PreorderController::class, 'convert'])->name('preorders.convert');
    Route::post('pedidos/{order}/cancelar', [PreorderController::class, 'cancel'])->name('preorders.cancel');
});
Route::middleware(['auth', $management])->group(function () {
    Route::post('pedidos-ajustes', [PreorderController::class, 'settings'])->name('preorders.settings');
});

// Garantías y devoluciones (RMA). El reembolso lo limita RmaService a admin y supervisor.
Route::middleware(['auth', $warranty])->group(function () {
    Route::get('garantias', [RmaController::class, 'index'])->name('rma.index');
    Route::get('garantias/nueva', [RmaController::class, 'create'])->name('rma.create');
    Route::post('garantias', [RmaController::class, 'store'])->name('rma.store');
    Route::get('garantias/{rma}', [RmaController::class, 'show'])->name('rma.show');
    Route::get('garantias/{rma}/comprobante', [RmaController::class, 'receipt'])->name('rma.receipt');
    Route::post('garantias/{rma}/revision', [RmaController::class, 'review'])->name('rma.review');
    Route::post('garantias/{rma}/proveedor', [RmaController::class, 'sendToSupplier'])->name('rma.supplier');
    Route::post('garantias/{rma}/proveedor-respuesta', [RmaController::class, 'supplierReturn'])->name('rma.supplier-return');
    Route::post('garantias/{rma}/resolver', [RmaController::class, 'resolve'])->name('rma.resolve');
    Route::post('garantias/{rma}/entregar', [RmaController::class, 'deliver'])->name('rma.deliver');
    Route::post('garantias/{rma}/cancelar', [RmaController::class, 'cancel'])->name('rma.cancel');
    Route::post('ventas/linea/{item}/seriales', [RmaController::class, 'storeSerials'])->name('order-items.serials');
});

// Anulación de ventas (nota de crédito): solo gerencia
Route::middleware(['auth', $management])->group(function () {
    Route::post('pos/ticket/{order}/anular', [OrderVoidController::class, 'store'])->name('orders.void');
});

// Notas de entrega: listado y conversión a factura (gerencia y contabilidad)
Route::middleware(['auth', $finance])->group(function () {
    Route::get('notas-entrega', [DeliveryNoteController::class, 'index'])->name('delivery-notes.index');
    Route::post('notas-entrega/{order}/facturar', [DeliveryNoteController::class, 'invoice'])->name('delivery-notes.invoice');
});

// Libro de entradas y salidas de inventario (art. 177 RLISR): consulta para inventario y contabilidad;
// el cierre lo validan admin/supervisor/contable dentro del controlador y la reapertura solo admin
Route::middleware(['auth', 'role:admin|supervisor|contable|almacenista'])->group(function () {
    Route::get('libro-inventario', [InventoryBookController::class, 'index'])->name('inventory-book.index');
    Route::get('libro-inventario/imprimir', [InventoryBookController::class, 'print'])->name('inventory-book.print');
    Route::get('libro-inventario/csv', [InventoryBookController::class, 'csv'])->name('inventory-book.csv');
    Route::get('libro-inventario/csv-detalle', [InventoryBookController::class, 'csvDetail'])->name('inventory-book.csv-detail');
    Route::post('libro-inventario/cerrar', [InventoryBookController::class, 'close'])->name('inventory-book.close');
    Route::post('libro-inventario/cierres/{closure}/reabrir', [InventoryBookController::class, 'reopen'])->name('inventory-book.reopen');
});

// Inventario: catálogo, stock y depósitos
Route::middleware(['auth', $inventory])->group(function () {
    Route::resource('categories', CategoryController::class)->except(['show']);
    Route::patch('categories/{category}/toggle-catalog', [CategoryController::class, 'toggleCatalog'])->name('categories.toggle-catalog');
    Route::get('products/prices/edit', [ProductController::class, 'bulkPriceEdit'])->name('products.prices.edit');
    Route::post('products/prices/update', [ProductController::class, 'bulkPriceUpdate'])->name('products.prices.update');
    Route::resource('products', ProductController::class)->except(['show']);
    Route::patch('products/{product}/toggle-catalog', [ProductController::class, 'toggleCatalog'])->name('products.toggle-catalog');
    Route::get('products/{product}/label', [ProductController::class, 'label'])->name('products.label');
    Route::get('products/labels/bulk', [ProductController::class, 'bulkLabels'])->name('products.labels.bulk');
    Route::resource('units', UnitController::class)->except(['show']);
    Route::resource('unit-conversions', UnitConversionAdminController::class)->except(['show']);

    // Recetas de productos preparados
    Route::get('products/{product}/recipe', [RecipeController::class, 'edit'])->name('products.recipe.edit');
    Route::put('products/{product}/recipe', [RecipeController::class, 'update'])->name('products.recipe.update');

    // Panel de inicio del almacenista
    Route::get('almacen', [InventoryDashboardController::class, 'index'])->name('inventory.dashboard');

    // Inventario: stock actual, ajustes y movimientos (kardex)
    Route::get('stock', [StockController::class, 'index'])->name('stock.index');
    Route::get('stock/adjust', [StockController::class, 'adjustForm'])->name('stock.adjust.form');
    Route::post('stock/adjust', [StockController::class, 'adjust'])->name('stock.adjust');
    Route::get('stock/{product}/movements', [StockController::class, 'movements'])->name('stock.movements');

    // Sitios / Depósitos
    Route::resource('warehouses', WarehouseController::class)->except(['show']);
    Route::resource('locations', LocationController::class)->except(['show']);

    // Impresión 3D: guardar producto con receta y descontar consumo/merma (módulo opcional)
    Route::post('impresion-3d/guardar-producto', [Print3dCalculatorController::class, 'saveProduct'])->name('print3d.save-product');
    Route::post('impresion-3d/descontar-stock', [Print3dCalculatorController::class, 'deductStock'])->name('print3d.deduct-stock');
});

// Calculadora / cotizador de Impresión 3D (módulo opcional; accesible también a vendedores)
Route::middleware(['auth', 'role:admin|supervisor|almacenista|vendedor'])->group(function () {
    Route::get('impresion-3d/calculadora', [Print3dCalculatorController::class, 'index'])->name('print3d.calculator');
    Route::post('impresion-3d/parse-slicer', [Print3dCalculatorController::class, 'parseSlicer'])
        ->middleware('throttle:20,1')->name('print3d.parse-slicer');
});

// Finanzas: cuentas por pagar, gastos, SENIAT e informes (admin, supervisor y contable)
Route::middleware(['auth', $finance])->group(function () {
    Route::get('contabilidad', [AccountingDashboardController::class, 'index'])->name('accounting.dashboard');

    // Informe de ventas por vendedor / categoría
    Route::get('reports/sales', [SalesReportController::class, 'index'])->name('reports.sales');
    Route::get('reports/sales/export', [SalesReportController::class, 'export'])->name('reports.sales.export');

    // Buscar/crear productos y leer foto/PDF desde el formulario de factura (antes del resource: {supplier_invoice} capturaría «products»/«extract»)
    Route::get('supplier-invoices/products/search', [SupplierInvoiceProductController::class, 'search'])->name('supplier-invoices.products.search');
    Route::post('supplier-invoices/products', [SupplierInvoiceProductController::class, 'store'])->name('supplier-invoices.products.store');
    Route::post('supplier-invoices/extract', [SupplierInvoiceOcrController::class, 'extract'])->name('supplier-invoices.extract');
    Route::resource('supplier-invoices', SupplierInvoiceController::class)->except(['destroy']);
    Route::get('supplier-invoices/{supplierInvoice}/attachments/{attachment}', [SupplierInvoiceOcrController::class, 'showAttachment'])
        ->name('supplier-invoices.attachments.show');
    Route::post('supplier-invoices/{supplierInvoice}/payments', [SupplierPaymentController::class, 'store'])
        ->name('supplier-invoices.payments.store');

    Route::resource('recurring-supplier-invoices', RecurringSupplierInvoiceController::class)->except(['show']);
    Route::post('recurring-supplier-invoices/generate', [RecurringSupplierInvoiceController::class, 'generate'])
        ->name('recurring-supplier-invoices.generate');

    Route::get('supplier-ap/dashboard', [AccountsPayableDashboardController::class, 'index'])->name('supplier-ap.dashboard');

    // Tasa BCV
    Route::get('settings/bcv', [SettingController::class, 'editBcv'])->name('settings.bcv.edit');
    Route::post('settings/bcv', [SettingController::class, 'updateBcv'])->name('settings.bcv.update');
    Route::post('settings/bcv/sync', [SettingController::class, 'syncBcv'])->name('settings.bcv.sync');
    Route::post('settings/bcv/auto-sync', [SettingController::class, 'toggleBcvAutoSync'])->name('settings.bcv.auto-sync');

    // Finanzmodul: gastos y consumos (solo si está activado en settings)
    Route::get('finances', [ExpenseController::class, 'index'])->name('finances.index');
    Route::get('finances/create', [ExpenseController::class, 'create'])->name('finances.create');
    Route::post('finances', [ExpenseController::class, 'store'])->name('finances.store');
    Route::get('finances/{expense}/edit', [ExpenseController::class, 'edit'])->name('finances.edit');
    Route::put('finances/{expense}', [ExpenseController::class, 'update'])->name('finances.update');
    Route::delete('finances/{expense}', [ExpenseController::class, 'destroy'])->name('finances.destroy');

    // Finanzreports
    Route::get('finances/reports/monthly', [ExpenseController::class, 'monthlyReport'])->name('finances.reports.monthly');

    // Libro electrónico SENIAT (Compras / Ventas)
    Route::get('fiscal-ledger', [FiscalLedgerController::class, 'index'])->name('fiscal-ledger.index');
    Route::get('fiscal-ledger/tax-report', [FiscalLedgerController::class, 'taxReport'])->name('fiscal-ledger.tax-report');
    Route::get('fiscal-ledger/export-xml', [FiscalLedgerController::class, 'exportXml'])->name('fiscal-ledger.export-xml');

    // Documentos fiscales por medio autorizado (SNAT/2026/00093)
    Route::get('fiscal-documents', [FiscalDocumentController::class, 'index'])->name('fiscal-documents.index');
    Route::get('fiscal-documents/contingency-report', [FiscalDocumentController::class, 'contingencyReport'])->name('fiscal-documents.contingency-report');
    Route::post('fiscal-documents/process', [FiscalDocumentController::class, 'processPending'])->name('fiscal-documents.process');
    Route::post('fiscal-documents/{document}/retry', [FiscalDocumentController::class, 'retry'])->name('fiscal-documents.retry');
    Route::post('fiscal-documents/{document}/report', [FiscalDocumentController::class, 'report'])->name('fiscal-documents.report');
    Route::post('fiscal-documents/report-all', [FiscalDocumentController::class, 'reportAll'])->name('fiscal-documents.report-all');
    Route::post('fiscal-documents/{document}/contingency', [FiscalDocumentController::class, 'contingency'])->name('fiscal-documents.contingency');

    // Categorías de gastos
    Route::get('finances/categories', [ExpenseCategoryController::class, 'index'])->name('finances.categories.index');
    Route::get('finances/categories/create', [ExpenseCategoryController::class, 'create'])->name('finances.categories.create');
    Route::post('finances/categories', [ExpenseCategoryController::class, 'store'])->name('finances.categories.store');
    Route::get('finances/categories/{category}/edit', [ExpenseCategoryController::class, 'edit'])->name('finances.categories.edit');
    Route::put('finances/categories/{category}', [ExpenseCategoryController::class, 'update'])->name('finances.categories.update');
    Route::delete('finances/categories/{category}', [ExpenseCategoryController::class, 'destroy'])->name('finances.categories.destroy');
});

// Marketing / CRM (admin y supervisor): datos personales de clientes
Route::middleware(['auth', $management])->group(function () {
    Route::get('marketing', [MarketingController::class, 'index'])->name('marketing.index');
    Route::get('marketing/exportar', [MarketingController::class, 'export'])->name('marketing.export');
    Route::post('marketing/importar', [MarketingController::class, 'importContacts'])->name('marketing.import');
    Route::post('marketing/grupos', [MarketingController::class, 'storeGroup'])->name('marketing.groups.store');
    Route::delete('marketing/grupos/{group}', [MarketingController::class, 'destroyGroup'])->name('marketing.groups.destroy');
    Route::post('marketing/clientes/lote', [MarketingController::class, 'bulkAction'])->name('marketing.customers.bulk');
    Route::get('marketing/clientes/{party}', [MarketingController::class, 'show'])->name('marketing.customers.show');
    Route::post('marketing/clientes/{party}/consentimiento', [MarketingController::class, 'consent'])->name('marketing.customers.consent');
    Route::post('marketing/clientes/{party}/grupos', [MarketingController::class, 'syncCustomerGroups'])->name('marketing.customers.groups');
});

// Nómina (admin y supervisor)
Route::middleware(['auth', $management])->group(function () {
    Route::resource('payroll-periods', PayrollPeriodController::class)->except(['show', 'destroy']);
    Route::resource('payroll-runs', PayrollRunController::class)->except(['show', 'destroy']);
    Route::post('payroll-runs/{payroll_run}/generate', [PayrollRunController::class, 'generate'])->name('payroll-runs.generate');
    Route::post('payroll-runs/{payroll_run}/recalculate', [PayrollRunController::class, 'recalculate'])->name('payroll-runs.recalculate');
    Route::resource('payroll-entries', PayrollEntryController::class)->only(['index', 'show', 'edit', 'update']);

});

// Administración (solo admin)
Route::middleware(['auth', $adminOnly])->group(function () {
    Route::resource('users', UserController::class)->only(['index', 'create', 'store', 'edit', 'update']);
    Route::resource('suppliers', SupplierController::class)->except(['show', 'destroy']);
    Route::resource('employees', EmployeeController::class)->except(['show', 'destroy']);

    // Apariencia / tema visual
    Route::get('settings/appearance', [SettingController::class, 'editAppearance'])->name('settings.appearance.edit');
    Route::post('settings/appearance', [SettingController::class, 'updateAppearance'])->name('settings.appearance.update');

    // Pantalla Smart TV (vitrina dinámica opcional por tienda)
    Route::get('settings/tv', [TvDisplayController::class, 'edit'])->name('settings.tv.edit');
    Route::post('settings/tv', [TvDisplayController::class, 'update'])->name('settings.tv.update');

    // Módulo opcional de Impresión 3D (desactivado por defecto)
    Route::get('settings/print3d', [Print3dSettingsController::class, 'edit'])->name('settings.print3d.edit');
    Route::post('settings/print3d', [Print3dSettingsController::class, 'update'])->name('settings.print3d.update');
    Route::post('settings/print3d/printers', [Print3dSettingsController::class, 'storePrinter'])->name('settings.print3d.printers.store');
    Route::put('settings/print3d/printers/{printer}', [Print3dSettingsController::class, 'updatePrinter'])->name('settings.print3d.printers.update');
    Route::delete('settings/print3d/printers/{printer}', [Print3dSettingsController::class, 'destroyPrinter'])->name('settings.print3d.printers.destroy');

    // Sala Webcast interactiva (video en vivo + chat público sin clave)
    Route::get('settings/webcast', [WebcastController::class, 'edit'])->name('settings.webcast.edit');
    Route::get('settings/webcast/studio', [WebcastController::class, 'studio'])->name('settings.webcast.studio');
    Route::post('settings/webcast', [WebcastController::class, 'update'])->name('settings.webcast.update');
    Route::post('settings/webcast/messages/{message}/pin', [WebcastController::class, 'pinMessage'])->name('settings.webcast.messages.pin');
    Route::post('settings/webcast/messages/{message}/hide', [WebcastController::class, 'hideMessage'])->name('settings.webcast.messages.hide');
    Route::post('settings/webcast/messages/clear', [WebcastController::class, 'clearMessages'])->name('settings.webcast.messages.clear');

    // Configuración de finanzas (activar/desactivar módulo de costos)
    Route::get('settings/finances', [SettingController::class, 'editFinances'])->name('settings.finances.edit');
    Route::post('settings/finances', [SettingController::class, 'updateFinances'])->name('settings.finances.update');

    // Inteligencia artificial (opcional, desactivada por defecto)
    Route::get('settings/ai', [AiSettingsController::class, 'edit'])->name('settings.ai.edit');
    Route::post('settings/ai', [AiSettingsController::class, 'update'])->name('settings.ai.update');
    Route::post('settings/ai/disable', [AiSettingsController::class, 'disable'])->name('settings.ai.disable');
    Route::post('settings/ai/test', [AiSettingsController::class, 'test'])->middleware('throttle:6,1')->name('settings.ai.test');

    // Correo SMTP propio de la tienda
    Route::get('settings/mail', [MailSettingsController::class, 'edit'])->name('settings.mail.edit');
    Route::post('settings/mail', [MailSettingsController::class, 'update'])->name('settings.mail.update');
    Route::post('settings/mail/disable', [MailSettingsController::class, 'disable'])->name('settings.mail.disable');
    Route::post('settings/mail/test', [MailSettingsController::class, 'test'])->middleware('throttle:3,1')->name('settings.mail.test');

    // Medio de emisión fiscal (desactivado por defecto)
    Route::get('settings/fiscal', [FiscalDocumentController::class, 'edit'])->name('settings.fiscal.edit');
    Route::post('settings/fiscal', [FiscalDocumentController::class, 'update'])->name('settings.fiscal.update');

    // Datos fiscales de la empresa (SENIAT)
    Route::get('settings/company', [SettingController::class, 'editCompany'])->name('settings.company.edit');
    Route::post('settings/company', [SettingController::class, 'updateCompany'])->name('settings.company.update');

    // Idioma y moneda
    Route::get('settings/localization', [SettingController::class, 'editLocalization'])->name('settings.localization.edit');
    Route::post('settings/localization', [SettingController::class, 'updateLocalization'])->name('settings.localization.update');

    // Backup
    Route::get('backup/database', [BackupController::class, 'create'])->name('backup.database');

    // Importación / exportación de productos
    Route::get('catalog/transfer', [\App\Http\Controllers\CatalogTransferController::class, 'index'])->name('catalog.transfer');
    Route::get('catalog/export', [\App\Http\Controllers\CatalogTransferController::class, 'export'])->name('catalog.export');
    Route::post('catalog/import', [\App\Http\Controllers\CatalogTransferController::class, 'import'])->name('catalog.import')->middleware('throttle:10,1');
    Route::redirect('products/export/csv', '/catalog/transfer')->name('products.export.csv');
    Route::redirect('products/import', '/catalog/transfer')->name('products.import.form');
});

require __DIR__.'/auth.php';