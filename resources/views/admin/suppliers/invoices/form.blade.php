@extends('layout')

@section('content')
    <h1>{{ $mode === 'edit' ? 'Editar factura de proveedor' : 'Nueva factura de proveedor' }}</h1>

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @php
        $unitOptionsHtml = collect($unitOptions)->map(fn ($u) => '<option value="' . e($u['value']) . '">' . e($u['label']) . '</option>')->implode('');
        $taxOptionsHtml = collect($taxOptions)->map(fn ($label, $rate) => '<option value="' . e($rate) . '"' . ((string) $rate === (string) \App\Http\Controllers\SupplierInvoiceController::DEFAULT_TAX_RATE ? ' selected' : '') . '>' . e($label) . '</option>')->implode('');

        $items = old('items', $invoice->relationLoaded('items')
            ? $invoice->items->map(fn ($item) => [
                'product_id' => $item->product_id,
                'description' => $item->description,
                'unit' => $item->unit,
                'unit_factor' => $item->unit_factor,
                'quantity' => $item->quantity,
                'unit_cost' => $item->unit_cost,
                'tax_rate' => $item->tax_rate,
                'tax_amount' => $item->tax_amount,
                'subtotal' => $item->subtotal,
                'total' => $item->total,
            ])->toArray()
            : []);

        if (empty($items)) {
            $items = [[]];
        }
    @endphp

    <form action="{{ $mode === 'edit' ? route('supplier-invoices.update', $invoice) : route('supplier-invoices.store') }}" method="POST" enctype="multipart/form-data" class="mt-3" id="supplier-invoice-form">
        @csrf
        @if($mode === 'edit')
            @method('PUT')
        @endif
        <input type="hidden" name="temp_attachment_token" id="temp-attachment-token" value="{{ old('temp_attachment_token') }}">

        <div class="card border-primary-subtle bg-light mb-4">
            <div class="card-body py-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <div>
                        <strong class="d-block">Foto o PDF del documento (respaldo contable{{ !empty($ocrEnabled) ? ' + lectura local' : '' }})</strong>
                        <small class="text-muted">Se guarda en almacenamiento privado solo para tu tienda.{{ !empty($ocrEnabled) ? ' La lectura automática solo pre-llena el formulario: tú siempre revisas antes de guardar.' : '' }}</small>
                    </div>
                </div>
                <div class="row g-2 align-items-center">
                    <div class="col-md-7">
                        <input type="file" name="attachment" id="invoice-attachment-input" class="form-control form-control-sm"
                               accept=".pdf,image/jpeg,image/png,image/webp" capture="environment">
                    </div>
                    @if(!empty($ocrEnabled))
                        <div class="col-md-5 d-flex gap-2">
                            <button type="button" class="btn btn-sm btn-outline-primary" id="ocr-extract-btn">Leer y pre-llenar</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary d-none" id="ocr-express-btn" title="Deja todos los renglones sin vínculo a inventario (solo Cuenta por Pagar)">Modo CxP Express</button>
                        </div>
                    @endif
                </div>
                <div id="ocr-status" class="mt-2 d-none"></div>
                @if($invoice->exists && $invoice->relationLoaded('attachments') && $invoice->attachments->isNotEmpty())
                    <div class="small text-muted mt-2">
                        Adjuntos actuales:
                        @foreach($invoice->attachments as $att)
                            <a href="{{ route('supplier-invoices.attachments.show', [$invoice, $att]) }}" target="_blank" class="me-2">{{ $att->filename }}</a>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        @if($errors->has('invoice_number'))
            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" name="confirm_duplicate" id="confirm-duplicate" value="1" @checked(old('confirm_duplicate'))>
                <label class="form-check-label text-danger" for="confirm-duplicate">
                    Permitir número de factura duplicado (confirmar que es un documento distinto)
                </label>
            </div>
        @endif

        <div class="row g-3 mb-3">
            <div class="col-md-5">
                <label class="form-label">Proveedor *</label>
                <select name="supplier_id" class="form-select" required>
                    <option value="">Seleccione...</option>
                    @foreach($suppliers as $supplier)
                        @php($party = $supplier->party)
                        <option value="{{ $supplier->id }}"
                            @selected(old('supplier_id', $selectedSupplierId) == $supplier->id)>
                            {{ $party?->name ?? 'Proveedor #'.$supplier->id }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Fecha de emisión *</label>
                <input type="date" name="date" id="invoice-date" class="form-control" required
                       value="{{ old('date', optional($invoice->date)->format('Y-m-d') ?? now()->format('Y-m-d')) }}">
            </div>
            <div class="col-md-3">
                <label class="form-label">Vencimiento</label>
                <input type="date" name="due_date" class="form-control"
                       value="{{ old('due_date', optional($invoice->due_date)->format('Y-m-d')) }}">
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-3">
                <label class="form-label">N° factura</label>
                <input type="text" name="invoice_number" class="form-control"
                       value="{{ old('invoice_number', $invoice->invoice_number) }}">
            </div>
            <div class="col-md-3">
                <label class="form-label">N° control</label>
                <input type="text" name="control_number" class="form-control"
                       value="{{ old('control_number', $invoice->control_number) }}">
            </div>
            <div class="col-md-2">
                <label class="form-label">Tipo documento</label>
                @php($docType = old('doc_type', $invoice->doc_type ?? 'FC'))
                <select name="doc_type" class="form-select">
                    <option value="FC" @selected($docType === 'FC')>Factura (FC)</option>
                    <option value="ND" @selected($docType === 'ND')>Nota de débito (ND)</option>
                    <option value="NC" @selected($docType === 'NC')>Nota de crédito (NC)</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Documento afectado</label>
                <input type="text" name="affected_document" class="form-control"
                       value="{{ old('affected_document', $invoice->affected_document) }}"
                       placeholder="Aplica para ND/NC">
            </div>
            <div class="col-md-3">
                <label class="form-label">Soporte recibido <x-help title="Soporte recibido" text="Qué papel entregó el proveedor. La mercancía entra al inventario siempre; solo la factura entra al libro de compras. El ticket o la ausencia de papel quedan en la lista de compras sin soporte para el contador." /></label>
                @php($supportType = old('support_type', $invoice->support_type ?? 'factura'))
                <select name="support_type" class="form-select">
                    <option value="factura" @selected($supportType === 'factura')>Factura</option>
                    <option value="nota_entrega" @selected($supportType === 'nota_entrega')>Nota de entrega (factura pendiente)</option>
                    <option value="ticket" @selected($supportType === 'ticket')>Solo ticket / punto de venta</option>
                    <option value="sin_soporte" @selected($supportType === 'sin_soporte')>Sin papel</option>
                </select>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-2">
                <label class="form-label">Moneda <x-help title="Moneda de la factura" text="Elige la moneda en que viene impresa la factura. Si es Bs, indica la tasa de emisión y el sistema calcula el equivalente en USD para el inventario." /></label>
                @php($cur = old('currency', $invoice->currency ?? 'USD'))
                <select name="currency" id="invoice-currency" class="form-select">
                    <option value="USD" @selected($cur === 'USD')>USD</option>
                    <option value="VES" @selected($cur === 'VES')>Bs</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Monto en USD</label>
                <input type="number" name="amount_usd" step="0.01" min="0" class="form-control"
                       value="{{ old('amount_usd', $invoice->amount_usd) }}">
            </div>
            <div class="col-md-3">
                <label class="form-label">Monto en Bs</label>
                <input type="number" name="amount_bs" step="0.01" min="0" class="form-control"
                       value="{{ old('amount_bs', $invoice->amount_bs) }}">
                <div class="form-text">Se convierte con la tasa de emisión (BCV hoy: {{ number_format($bcvRate, 6, ",", ".") }})</div>
            </div>
            <div class="col-md-2">
                <label class="form-label">Retenciones</label>
                <input type="number" name="withholding_amount" step="0.01" min="0" class="form-control"
                       value="{{ old('withholding_amount', $invoice->withholding_amount) }}">
            </div>
            <div class="col-md-2">
                <label class="form-label">Estado</label>
                @php($st = old('status', $invoice->status ?? 'pendiente'))
                <select name="status" class="form-select">
                    <option value="pendiente" @selected($st === 'pendiente')>Pendiente</option>
                    <option value="parcial" @selected($st === 'parcial')>Parcial</option>
                    <option value="pagada" @selected($st === 'pagada')>Pagada</option>
                </select>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <label class="form-label">Tasa BCV de la fecha de emisión <x-help title="Tasa de la fecha de emisión" text="Es la tasa del día en que el proveedor emitió la factura o nota de débito, no la fecha en que cargas la cuenta por pagar. Se toma del histórico BCV y no cambia la tasa del TPV." /></label>
                <div class="input-group">
                    <input type="number" name="bcv_rate_at_issue" id="invoice-rate" step="0.000001" min="0" class="form-control"
                           value="{{ old('bcv_rate_at_issue', $invoice->bcv_rate_at_issue ?: $bcvRate) }}">
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="apply-date-rate" title="Buscar la tasa BCV vigente para la fecha de emisión">Usar BCV de fecha</button>
                </div>
                <div class="form-text" id="rate-hint">Solo vale para este documento: no cambia la tasa del TPV ni los precios de venta.</div>
            </div>
            <div class="col-md-3">
                <label class="form-label">Fuente de la tasa</label>
                <input type="text" name="currency_rate_source" class="form-control"
                       value="{{ old('currency_rate_source', $invoice->currency_rate_source) }}"
                       placeholder="Ej: BCV, Monitor, Convenida">
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label">Notas</label>
            <textarea name="notes" class="form-control" rows="3">{{ old('notes', $invoice->notes) }}</textarea>
        </div>

        <hr class="my-4">

        <h2 class="h5 mb-3">Renglones de la factura</h2>

        <div class="row mb-3">
            <div class="col-md-5">
                <label class="form-label">Depósito que recibe la mercancía <x-help title="Depósito" text="Almacén donde entra la mercancía. El stock y el costo se registran en este depósito." /></label>
                <select name="warehouse_id" class="form-select">
                    <option value="">Almacén principal</option>
                    @foreach($warehouses as $warehouse)
                        @continue($warehouse->code === 'MAIN')
                        <option value="{{ $warehouse->id }}" @selected(old('warehouse_id', $selectedWarehouseId ?? null) == $warehouse->id)>{{ $warehouse->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-bordered align-middle" id="invoice-items-table">
                <thead class="table-light">
                <tr>
                    <th style="min-width: 200px;">Producto</th>
                    <th>Descripción</th>
                    <th style="width: 150px;">Unidad / piezas por unidad <x-help title="Compra en una unidad, venta en otra" text="Si compras por kilo y vendes por pieza, escribe cuántas piezas trae cada kilo. El stock entra en piezas y el costo se reparte entre ellas." /></th>
                    <th style="width: 130px;">Cantidad</th>
                    <th style="width: 150px;">Costo unitario <span class="cur-label"></span> <x-help title="Costo sin IVA" text="Escribe el precio de la factura sin IVA. El IVA se agrega aparte con la columna IVA %; si lo incluyes aquí se cuenta dos veces." /></th>
                    <th style="width: 130px;">IVA %</th>
                    <th style="width: 150px;">Impuesto</th>
                    <th style="width: 150px;">Subtotal</th>
                    <th style="width: 150px;">Total</th>
                    <th style="width: 60px;"></th>
                </tr>
                </thead>
                <tbody id="invoice-items-body">
                @foreach($items as $index => $row)
                    <tr>
                        <td>
                            @php($selected = $prefetchedProducts->get((int) ($row['product_id'] ?? 0)))
                            <input type="hidden" name="items[{{ $index }}][product_id]" class="product-id" value="{{ $row['product_id'] ?? '' }}">
                            <div class="input-group input-group-sm">
                                <input type="text" class="form-control product-search" autocomplete="off"
                                       placeholder="Buscar por nombre, SKU o código…"
                                       value="{{ $selected ? $selected->name . ($selected->sku ? ' (' . $selected->sku . ')' : '') : '' }}"
                                       data-selected-label="{{ $selected ? $selected->name . ($selected->sku ? ' (' . $selected->sku . ')' : '') : '' }}">
                                <button type="button" class="btn btn-outline-secondary product-clear" tabindex="-1" title="Quitar producto">&times;</button>
                            </div>
                        </td>
                        <td>
                            <input type="text" name="items[{{ $index }}][description]" class="form-control form-control-sm"
                                   value="{{ $row['description'] ?? '' }}">
                        </td>
                        <td>
                            @php($rowUnit = $row['unit'] ?? 'unidad')
                            <select name="items[{{ $index }}][unit]" class="form-select form-select-sm">
                                @php($unitKnown = collect($unitOptions)->contains('value', $rowUnit))
                                @unless($unitKnown)
                                    <option value="{{ $rowUnit }}" selected>{{ $rowUnit }}</option>
                                @endunless
                                @foreach($unitOptions as $u)
                                    <option value="{{ $u['value'] }}" @selected($rowUnit === $u['value'])>{{ $u['label'] }}</option>
                                @endforeach
                            </select>
                            @php($rowFactor = (float) ($row['unit_factor'] ?? 1))
                            <input type="number" name="items[{{ $index }}][unit_factor]" step="0.0001" min="0.0001"
                                   class="form-control form-control-sm mt-1" placeholder="piezas por unidad (1 = igual)"
                                   title="Piezas de venta que trae cada unidad comprada. Ej.: 31 barras por kilo"
                                   value="{{ $rowFactor > 0 && $rowFactor != 1.0 ? $rowFactor : '' }}">
                            <div class="form-text stock-note"></div>
                        </td>
                        <td>
                            <input type="number" name="items[{{ $index }}][quantity]" step="0.0001" min="0.0001" required
                                   class="form-control form-control-sm"
                                   value="{{ $row['quantity'] ?? '' }}">
                        </td>
                        <td>
                            <input type="number" name="items[{{ $index }}][unit_cost]" step="0.000001" min="0.000001" required
                                   class="form-control form-control-sm"
                                   value="{{ $row['unit_cost'] ?? '' }}">
                        </td>
                        <td>
                            @php($rowRate = (isset($row['tax_rate']) && $row['tax_rate'] !== '') ? (float) $row['tax_rate'] : (float) \App\Http\Controllers\SupplierInvoiceController::DEFAULT_TAX_RATE)
                            <select name="items[{{ $index }}][tax_rate]" class="form-select form-select-sm">
                                @unless(array_key_exists((string) (int) $rowRate, $taxOptions) && (float) (int) $rowRate === $rowRate)
                                    <option value="{{ $rowRate }}" selected>{{ rtrim(rtrim(number_format($rowRate, 2, '.', ''), '0'), '.') }} %</option>
                                @endunless
                                @foreach($taxOptions as $rate => $label)
                                    <option value="{{ $rate }}" @selected((float) $rate === $rowRate)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td>
                            <input type="number" name="items[{{ $index }}][tax_amount]" step="0.01" min="0"
                                   class="form-control form-control-sm"
                                   value="{{ $row['tax_amount'] ?? '' }}">
                        </td>
                        <td>
                            <input type="number" name="items[{{ $index }}][subtotal]" step="0.01" min="0"
                                   class="form-control form-control-sm"
                                   value="{{ $row['subtotal'] ?? '' }}">
                        </td>
                        <td>
                            <input type="number" name="items[{{ $index }}][total]" step="0.01" min="0"
                                   class="form-control form-control-sm"
                                   value="{{ $row['total'] ?? '' }}">
                        </td>
                        <td class="text-center">
                            <button type="button" class="btn btn-sm btn-outline-danger remove-item-row" title="Eliminar renglón">&times;</button>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        <div class="d-flex justify-content-between align-items-start mb-4">
            <div>
                <button type="button" class="btn btn-outline-secondary" id="add-item-row">Agregar renglón</button>
                <div class="small text-muted mt-2">Subtotal, impuesto y total del renglón se calculan al indicar cantidad, costo e IVA %; puedes corregirlos a mano.</div>
            </div>
            <table class="table table-sm table-borderless w-auto mb-0">
                <tr><td class="text-end text-muted">Subtotal</td><td class="text-end fw-semibold" id="sum-subtotal">0.00</td></tr>
                <tr><td class="text-end text-muted">IVA</td><td class="text-end fw-semibold" id="sum-tax">0.00</td></tr>
                <tr><td class="text-end">Total <span class="cur-label"></span></td><td class="text-end fw-bold fs-5" id="sum-total">0.00</td></tr>
                <tr id="sum-usd-row" class="d-none"><td class="text-end text-muted">Equivale a USD</td><td class="text-end fw-semibold" id="sum-usd">0.00</td></tr>
            </table>
        </div>

        <button type="submit" class="btn btn-primary">Guardar</button>
        <a href="{{ route('supplier-invoices.index') }}" class="btn btn-secondary">Cancelar</a>
    </form>

    <div class="modal fade" id="quick-product-modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" id="quick-product-form" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title">Crear producto nuevo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger d-none" id="quick-product-error"></div>
                    <div class="row g-2">
                        <div class="col-12">
                            <label class="form-label">Nombre *</label>
                            <input type="text" name="name" class="form-control" maxlength="255" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Categoría *</label>
                            <select name="category_id" class="form-select" required>
                                <option value="">— Seleccione —</option>
                                @foreach($categories as $category)
                                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Código / SKU interno</label>
                            <input type="text" name="sku" class="form-control" maxlength="50" placeholder="Ej: HNY-0248">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Barcode (EAN / UPC)</label>
                            <input type="text" name="barcode" class="form-control font-monospace" maxlength="50" autocomplete="off" placeholder="Escanea o escribe el EAN">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Unidad</label>
                            <select name="default_unit" class="form-select">
                                <option value="">—</option>
                                @foreach($unitOptions as $u)
                                    <option value="{{ $u['value'] }}" @selected($u['value'] === 'unidad')>{{ $u['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Costo</label>
                            <input type="number" name="cost" class="form-control" step="0.000001" min="0">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Precio de venta</label>
                            <input type="number" name="price" class="form-control" step="0.01" min="0" placeholder="= costo">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">IVA %</label>
                            <select name="tax_rate" class="form-select">
                                @foreach($taxOptions as $rate => $label)
                                    <option value="{{ $rate }}" @selected((string) $rate === '16')>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-8 d-flex align-items-end">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="is_stock_tracked" id="quick-stock" checked>
                                <label class="form-check-label" for="quick-stock">Controlar inventario (la compra suma stock)</label>
                            </div>
                        </div>
                    </div>
                    <div class="form-text mt-2">Si dejas el precio vacío se usa el costo; revísalo después en Productos.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="quick-product-save">Crear y usar</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    (function () {
        const itemsBody = document.getElementById('invoice-items-body');
        const addButton = document.getElementById('add-item-row');
        let rowIndex = {{ count($items) }};

        const unitOptionsHtml = @json($unitOptionsHtml);
        const taxOptionsHtml = @json($taxOptionsHtml);

        function buildRow(index) {
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td>
                    <input type="hidden" name="items[${index}][product_id]" class="product-id" value="">
                    <div class="input-group input-group-sm">
                        <input type="text" class="form-control product-search" autocomplete="off" placeholder="Buscar por nombre, SKU o código…" data-selected-label="">
                        <button type="button" class="btn btn-outline-secondary product-clear" tabindex="-1" title="Quitar producto">&times;</button>
                    </div>
                </td>
                <td><input type="text" name="items[${index}][description]" class="form-control form-control-sm"></td>
                <td><select name="items[${index}][unit]" class="form-select form-select-sm">${unitOptionsHtml}</select>
                    <input type="number" name="items[${index}][unit_factor]" step="0.0001" min="0.0001" class="form-control form-control-sm mt-1" placeholder="piezas por unidad (1 = igual)" title="Piezas de venta que trae cada unidad comprada. Ej.: 31 barras por kilo">
                    <div class="form-text stock-note"></div></td>
                <td><input type="number" name="items[${index}][quantity]" step="0.0001" min="0.0001" required class="form-control form-control-sm"></td>
                <td><input type="number" name="items[${index}][unit_cost]" step="0.000001" min="0.000001" required class="form-control form-control-sm"></td>
                <td><select name="items[${index}][tax_rate]" class="form-select form-select-sm">${taxOptionsHtml}</select></td>
                <td><input type="number" name="items[${index}][tax_amount]" step="0.01" min="0" class="form-control form-control-sm"></td>
                <td><input type="number" name="items[${index}][subtotal]" step="0.01" min="0" class="form-control form-control-sm"></td>
                <td><input type="number" name="items[${index}][total]" step="0.01" min="0" class="form-control form-control-sm"></td>
                <td class="text-center">
                    <button type="button" class="btn btn-sm btn-outline-danger remove-item-row" title="Eliminar renglón">&times;</button>
                </td>
            `;
            return tr;
        }

        addButton?.addEventListener('click', () => {
            const row = buildRow(rowIndex++);
            itemsBody.appendChild(row);
        });

        itemsBody?.addEventListener('click', (event) => {
            if (event.target.classList.contains('remove-item-row')) {
                const rows = itemsBody.querySelectorAll('tr');
                if (rows.length > 1) {
                    event.target.closest('tr').remove();
                } else {
                    const inputs = event.target.closest('tr').querySelectorAll('input, select');
                    inputs.forEach((input) => input.value = '');
                }
            }
        });


        // ---------- Cálculo del renglón y resumen ----------
        const num = (el) => {
            if (!el || el.value === '') return null;
            const n = parseFloat(el.value);
            return Number.isFinite(n) ? n : null;
        };
        const round2 = (n) => Math.round((n + Number.EPSILON) * 100) / 100;
        const fmt = (n) => n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

        function updateSummary() {
            let sub = 0, tax = 0, tot = 0;
            itemsBody.querySelectorAll('tr').forEach((tr) => {
                sub += num(field(tr, 'subtotal')) || 0;
                tax += num(field(tr, 'tax_amount')) || 0;
                tot += num(field(tr, 'total')) || 0;
            });
            document.getElementById('sum-subtotal').textContent = fmt(sub);
            document.getElementById('sum-tax').textContent = fmt(tax);
            document.getElementById('sum-total').textContent = fmt(tot);

            // Factura en Bs: equivalente en USD con la tasa de la fecha de emisión
            const rate = num(document.getElementById('invoice-rate')) || 0;
            const inBs = document.getElementById('invoice-currency').value === 'VES';
            document.getElementById('sum-usd-row').classList.toggle('d-none', !inBs);
            document.getElementById('sum-usd').textContent = rate > 0 ? fmt(tot / rate) : '—';
            document.querySelectorAll('.cur-label').forEach((el) => { el.textContent = inBs ? '(Bs)' : '(USD)'; });
            itemsBody.querySelectorAll('tr').forEach(updateStockNote);
        }

        // La tasa se sugiere según la fecha de emisión (histórico BCV); nunca deja silenciosamente la tasa de hoy para una fecha pasada sin histórico
        const rateHistory = @json($rateHistory ?? []);
        const todayIso = @json(now()->toDateString());
        const dateInput = document.getElementById('invoice-date');
        const rateInput = document.getElementById('invoice-rate');
        const applyDateRateBtn = document.getElementById('apply-date-rate');
        let rateEdited = {{ $invoice->exists ? 'true' : 'false' }};
        rateInput.addEventListener('input', () => { rateEdited = true; updateSummary(); });
        document.getElementById('invoice-currency').addEventListener('change', updateSummary);

        function applyRateForIssueDate(forceApply) {
            const hint = document.getElementById('rate-hint');
            const selectedDate = dateInput.value;
            const dates = Object.keys(rateHistory).filter((d) => d <= selectedDate).sort();

            if (!dates.length) {
                if (forceApply || !rateEdited) {
                    if (selectedDate && selectedDate < todayIso) {
                        rateInput.value = '';
                        updateSummary();
                    }
                    hint.className = 'form-text text-warning fw-semibold';
                    hint.textContent = 'No hay tasa BCV guardada para ' + selectedDate + ': escríbela tal como figura en la factura/ND o importa el histórico en Configuración → Tasa BCV.';
                }
                return;
            }

            const matchedDate = dates[dates.length - 1];
            const matchedRate = rateHistory[matchedDate];

            if (!forceApply && rateEdited) {
                if (Math.abs((parseFloat(rateInput.value) || 0) - matchedRate) > 0.000001) {
                    hint.className = 'form-text text-info';
                    hint.textContent = 'En el histórico BCV la tasa vigente para ' + selectedDate + ' es ' + matchedRate + ' (del ' + matchedDate + '). Pulsa "Usar BCV de fecha" si deseas aplicarla.';
                }
                return;
            }

            rateInput.value = matchedRate;
            hint.className = 'form-text';
            hint.textContent = matchedDate === selectedDate
                ? 'Tasa BCV del ' + matchedDate + ' (fecha de emisión). Solo vale para este documento: no cambia la tasa del TPV.'
                : 'Tasa BCV vigente para ' + selectedDate + ' (última hábil publicada el ' + matchedDate + '). No cambia la tasa del TPV.';
            updateSummary();
        }

        dateInput.addEventListener('change', () => applyRateForIssueDate(false));
        applyDateRateBtn?.addEventListener('click', () => {
            rateEdited = false;
            applyRateForIssueDate(true);
        });

        // Lo que entra al inventario: piezas y costo por pieza (en USD)
        function updateStockNote(tr) {
            const note = tr.querySelector('.stock-note');
            if (!note) return;
            const f = num(field(tr, 'unit_factor'));
            const q = num(field(tr, 'quantity'));
            const c = num(field(tr, 'unit_cost'));
            if (!f || f === 1 || !q || !c) { note.textContent = ''; return; }
            const rate = num(document.getElementById('invoice-rate')) || 0;
            const inBs = document.getElementById('invoice-currency').value === 'VES';
            const usd = inBs ? (rate > 0 ? c / rate : null) : c;
            note.textContent = 'Entran ' + (q * f).toLocaleString('en-US', { maximumFractionDigits: 2 }) + ' piezas'
                + (usd !== null ? ' a ' + (usd / f).toFixed(4) + ' USD c/u' : '');
        }

        function recalcRow(tr) {
            const q = num(field(tr, 'quantity'));
            const c = num(field(tr, 'unit_cost'));
            updateStockNote(tr);
            if (q === null || c === null) { updateSummary(); return; }
            const rate = num(field(tr, 'tax_rate')) || 0;
            const sub = round2(q * c);
            const tax = round2(sub * rate / 100);
            field(tr, 'subtotal').value = sub.toFixed(2);
            field(tr, 'tax_amount').value = tax.toFixed(2);
            field(tr, 'total').value = round2(sub + tax).toFixed(2);
            updateSummary();
        }

        itemsBody.addEventListener('input', (e) => {
            const name = e.target.name || '';
            const tr = e.target.closest('tr');
            if (!tr) return;
            if (/\[(quantity|unit_cost|tax_rate|unit_factor)\]$/.test(name)) {
                recalcRow(tr);
            } else if (/\[(subtotal|tax_amount)\]$/.test(name)) {
                // Corrección manual: el total sigue a subtotal + impuesto
                const sub = num(field(tr, 'subtotal')) || 0;
                const tax = num(field(tr, 'tax_amount')) || 0;
                field(tr, 'total').value = round2(sub + tax).toFixed(2);
                updateSummary();
            } else if (/\[total\]$/.test(name)) {
                updateSummary();
            }
        });

        itemsBody.addEventListener('click', (e) => {
            if (e.target.classList.contains('remove-item-row')) setTimeout(updateSummary, 0);
        });

        // ---------- Buscador de productos y creación rápida ----------
        const form = document.getElementById('supplier-invoice-form');
        const csrf = form.querySelector('input[name="_token"]').value;
        const searchUrl = @json(route('supplier-invoices.products.search'));
        const createUrl = @json(route('supplier-invoices.products.store'));

        const panel = document.createElement('div');
        panel.className = 'list-group shadow d-none';
        panel.style.cssText = 'position:fixed;z-index:2000;max-height:280px;overflow:auto';
        document.body.appendChild(panel);

        let activeInput = null;
        let timer = null;
        let seq = 0;
        let highlighted = -1;

        const rowOf = (el) => el.closest('tr');
        const field = (tr, name) => tr.querySelector(`[name$="[${name}]"]`);

        function closePanel() {
            panel.classList.add('d-none');
            panel.innerHTML = '';
            highlighted = -1;
        }

        function placePanel() {
            if (!activeInput) return;
            const r = activeInput.getBoundingClientRect();
            panel.style.left = r.left + 'px';
            panel.style.top = (r.bottom + 2) + 'px';
            panel.style.width = Math.max(r.width, 320) + 'px';
        }

        function labelOf(p) {
            return p.name + (p.sku ? ' (' + p.sku + ')' : '');
        }

        function chooseProduct(tr, p) {
            const input = tr.querySelector('.product-search');
            field(tr, 'product_id').value = p.id;
            input.value = labelOf(p);
            input.dataset.selectedLabel = input.value;
            input.classList.remove('is-invalid');
            const setIfEmpty = (name, value) => {
                const el = field(tr, name);
                if (el && value !== null && value !== undefined && value !== '' && el.value === '') el.value = value;
            };
            setIfEmpty('description', p.name);
            const costInput = field(tr, 'unit_cost');
            setIfEmpty('unit_cost', p.suggested_cost);
            if (costInput) {
                costInput.title = p.suggested_cost ? 'Sugerido: ' + p.cost_source : '';
                // Sin costo conocido se deja vacío (obligatorio): el precio de venta es solo referencia
                costInput.placeholder = p.suggested_cost ? '' : (p.price ? 'venta ' + Number(p.price).toFixed(2) : 'costo');
            }
            // Unidad e IVA son menús: se ajustan solo si el producto trae un valor que exista en la lista
            const pick = (name, value) => {
                const el = field(tr, name);
                if (!el || value === null || value === undefined || value === '') return;
                const wanted = String(value).toLowerCase();
                const opt = Array.from(el.options).find((o) => o.value.toLowerCase() === wanted
                    || o.textContent.trim().toLowerCase().startsWith(wanted));
                if (opt) el.value = opt.value;
            };
            pick('unit', (Number(p.purchase_unit_factor) > 0 && p.purchase_unit) ? p.purchase_unit : p.default_unit);
            if (Number(p.purchase_unit_factor) > 0 && Number(p.purchase_unit_factor) !== 1) setIfEmpty('unit_factor', Number(p.purchase_unit_factor));
            if (Number(p.tax_rate) > 0) pick('tax_rate', Number(p.tax_rate));
            recalcRow(tr);
            closePanel();
            const next = (costInput && costInput.value === '' && field(tr, 'quantity').value !== '') ? costInput : field(tr, 'quantity');
            (next || input).focus();
        }

        function renderResults(tr, products, term) {
            panel.innerHTML = '';
            products.forEach((p) => {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'list-group-item list-group-item-action py-1';
                const cost = p.suggested_cost
                    ? ' · costo ' + Number(p.suggested_cost).toFixed(2) + ' (' + p.cost_source + ')'
                    : ' · sin costo previo' + (p.price ? ', venta ' + Number(p.price).toFixed(2) : '');
                b.innerHTML = '<div class="fw-semibold"></div><div class="small text-muted"></div>';
                b.firstChild.textContent = p.name;
                b.lastChild.textContent = (p.sku ? 'SKU ' + p.sku : 'sin SKU')
                    + (p.barcode && p.barcode !== p.sku ? ' · EAN ' + p.barcode : '')
                    + (p.default_unit ? ' · ' + p.default_unit : '') + cost;
                b.addEventListener('mousedown', (e) => { e.preventDefault(); chooseProduct(tr, p); });
                panel.appendChild(b);
            });
            const create = document.createElement('button');
            create.type = 'button';
            create.className = 'list-group-item list-group-item-action py-2 text-primary';
            create.textContent = term ? '+ Crear producto nuevo «' + term + '»' : '+ Crear producto nuevo';
            create.addEventListener('mousedown', (e) => { e.preventDefault(); closePanel(); openCreateModal(tr, term); });
            panel.appendChild(create);
            if (!products.length) {
                const none = document.createElement('div');
                none.className = 'list-group-item small text-muted py-1';
                none.textContent = term ? 'Sin resultados para «' + term + '».' : 'Escribe para buscar…';
                panel.insertBefore(none, create);
            }
            panel.classList.remove('d-none');
            placePanel();
            highlighted = -1;
        }

        async function runSearch(input) {
            const tr = rowOf(input);
            const term = input.value.trim();
            const mine = ++seq;
            try {
                const currency = (form.querySelector('[name="currency"]') || {}).value === 'VES' ? 'VES' : 'USD';
                const res = await fetch(searchUrl + '?q=' + encodeURIComponent(term) + '&currency=' + currency, { headers: { 'Accept': 'application/json' } });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const data = await res.json();
                if (mine !== seq || activeInput !== input) return;
                renderResults(tr, data.products || [], term);
            } catch (e) {
                panel.innerHTML = '<div class="list-group-item small text-danger">No se pudo buscar. Revisa la conexión.</div>';
                panel.classList.remove('d-none');
                placePanel();
            }
        }

        itemsBody.addEventListener('focusin', (e) => {
            if (!e.target.classList.contains('product-search')) return;
            activeInput = e.target;
            runSearch(e.target);
        });

        itemsBody.addEventListener('input', (e) => {
            if (!e.target.classList.contains('product-search')) return;
            const input = e.target;
            activeInput = input;
            // Escribir de nuevo invalida el producto elegido
            if (input.value !== input.dataset.selectedLabel) {
                field(rowOf(input), 'product_id').value = '';
            }
            clearTimeout(timer);
            timer = setTimeout(() => runSearch(input), 200);
        });

        itemsBody.addEventListener('keydown', (e) => {
            if (!e.target.classList.contains('product-search') || panel.classList.contains('d-none')) return;
            const items = Array.from(panel.querySelectorAll('button'));
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                highlighted = (highlighted + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
                items.forEach((b, i) => b.classList.toggle('active', i === highlighted));
            } else if (e.key === 'Enter') {
                e.preventDefault();
                const target = items[highlighted >= 0 ? highlighted : 0];
                if (target) target.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true }));
            } else if (e.key === 'Escape') {
                closePanel();
            }
        });

        itemsBody.addEventListener('focusout', (e) => {
            if (e.target.classList.contains('product-search')) setTimeout(closePanel, 150);
        });

        itemsBody.addEventListener('click', (e) => {
            if (!e.target.classList.contains('product-clear')) return;
            const tr = rowOf(e.target);
            const input = tr.querySelector('.product-search');
            field(tr, 'product_id').value = '';
            input.value = '';
            input.dataset.selectedLabel = '';
            input.focus();
        });

        window.addEventListener('scroll', placePanel, true);
        window.addEventListener('resize', placePanel);

        // Aviso si un renglón tiene texto en el buscador pero no se eligió ningún producto
        form.addEventListener('submit', (e) => {
            const loose = Array.from(itemsBody.querySelectorAll('tr')).filter((tr) => {
                const input = tr.querySelector('.product-search');
                return input && input.value.trim() !== '' && !field(tr, 'product_id').value;
            });
            if (loose.length && !confirm('Hay ' + loose.length + ' renglón(es) con texto pero sin producto elegido: se guardarán sin entrada de inventario. ¿Guardar de todos modos?')) {
                e.preventDefault();
                loose[0].querySelector('.product-search').classList.add('is-invalid');
                loose[0].querySelector('.product-search').focus();
            }
        });

        // ---------- Modal: crear producto ----------
        const modalEl = document.getElementById('quick-product-modal');
        const modal = new bootstrap.Modal(modalEl);
        const qForm = document.getElementById('quick-product-form');
        const qError = document.getElementById('quick-product-error');
        let modalRow = null;

        function openCreateModal(tr, term) {
            modalRow = tr;
            qForm.reset();
            qError.classList.add('d-none');
            const cleanTerm = (term || '').trim();
            if (/^\d{8,14}$/.test(cleanTerm)) {
                qForm.elements.barcode.value = cleanTerm;
                qForm.elements.name.value = '';
            } else {
                qForm.elements.name.value = cleanTerm;
            }
            const unit = field(tr, 'unit'); const cost = field(tr, 'unit_cost'); const tax = field(tr, 'tax_rate');
            if (unit && unit.value) qForm.elements.default_unit.value = unit.value;
            if (cost && cost.value) qForm.elements.cost.value = cost.value;
            if (tax && tax.value) qForm.elements.tax_rate.value = String(parseFloat(tax.value));
            modal.show();
        }

        qForm.elements.barcode?.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                qForm.elements.barcode.value = qForm.elements.barcode.value.trim();
            }
        });

        modalEl.addEventListener('shown.bs.modal', () => qForm.elements.name.focus());

        qForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            qError.classList.add('d-none');
            const payload = Object.fromEntries(new FormData(qForm).entries());
            payload.is_stock_tracked = qForm.elements.is_stock_tracked.checked ? 1 : 0;
            const btn = document.getElementById('quick-product-save');
            btn.disabled = true;
            try {
                const res = await fetch(createUrl, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify(payload),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const msgs = data.errors ? Object.values(data.errors).flat() : [data.message || 'No se pudo crear el producto.'];
                    qError.innerHTML = '';
                    msgs.forEach((m) => { const d = document.createElement('div'); d.textContent = m; qError.appendChild(d); });
                    if (data.existing) {
                        const use = document.createElement('button');
                        use.type = 'button';
                        use.className = 'btn btn-sm btn-outline-primary mt-2';
                        use.textContent = 'Usar el existente';
                        use.addEventListener('click', () => { modal.hide(); chooseProduct(modalRow, data.existing); });
                        qError.appendChild(use);
                    }
                    qError.classList.remove('d-none');
                    return;
                }
                modal.hide();
                chooseProduct(modalRow, data.product);
            } catch (err) {
                qError.textContent = 'No se pudo crear el producto. Revisa la conexión.';
                qError.classList.remove('d-none');
            } finally {
                btn.disabled = false;
            }
        });
        updateSummary();

        // ---------- Lectura local de foto o PDF (OCR / PDF Nivel 0) ----------
        const ocrBtn = document.getElementById('ocr-extract-btn');
        const expressBtn = document.getElementById('ocr-express-btn');
        const ocrFileInput = document.getElementById('invoice-attachment-input');
        const ocrStatus = document.getElementById('ocr-status');
        const tempTokenInput = document.getElementById('temp-attachment-token');
        const extractUrl = @json(route('supplier-invoices.extract'));

        function setOcrBanner(type, html) {
            if (!ocrStatus) return;
            ocrStatus.className = 'alert alert-' + type + ' py-2 px-3 small mb-0 mt-2';
            ocrStatus.innerHTML = html;
            ocrStatus.classList.remove('d-none');
        }

        function escHtml(str) {
            const d = document.createElement('div');
            d.textContent = str == null ? '' : String(str);
            return d.innerHTML;
        }

        expressBtn?.addEventListener('click', () => {
            itemsBody.querySelectorAll('tr').forEach((tr) => {
                field(tr, 'product_id').value = '';
                const s = tr.querySelector('.product-search');
                if (s) { s.value = ''; s.dataset.selectedLabel = ''; }
                tr.classList.remove('table-success', 'table-warning', 'table-info');
            });
            setOcrBanner('secondary', '<strong>Modo CxP Express aplicado:</strong> se limpiaron los vínculos de inventario. Puedes revisar totales y guardar solo la Cuenta por Pagar.');
        });

        ocrBtn?.addEventListener('click', async () => {
            const file = ocrFileInput?.files?.[0];
            if (!file) {
                setOcrBanner('warning', 'Selecciona primero una foto o PDF de la factura.');
                return;
            }

            ocrBtn.disabled = true;
            setOcrBanner('info', 'Leyendo documento en servidor local (sin salir de tu red)…');

            try {
                const fd = new FormData();
                fd.append('file', file);
                const res = await fetch(extractUrl, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: fd,
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    setOcrBanner('danger', escHtml(data.message || 'No se pudo leer el documento. Puedes cargarlo manualmente.'));
                    return;
                }

                if (data.temp_attachment_token && tempTokenInput) {
                    tempTokenInput.value = data.temp_attachment_token;
                    ocrFileInput.value = '';
                }

                const ext = data.extracted || {};

                // Encabezado
                if (data.supplier_match?.id) {
                    const supSel = form.querySelector('[name="supplier_id"]');
                    if (supSel) supSel.value = String(data.supplier_match.id);
                }
                if (ext.invoice_number) form.querySelector('[name="invoice_number"]').value = ext.invoice_number;
                if (ext.control_number) form.querySelector('[name="control_number"]').value = ext.control_number;
                if (ext.support_type) form.querySelector('[name="support_type"]').value = ext.support_type;
                if (ext.date) {
                    dateInput.value = ext.date;
                    rateEdited = false;
                    applyRateForIssueDate(false);
                }
                if (ext.due_date) form.querySelector('[name="due_date"]').value = ext.due_date;
                if (ext.currency) form.querySelector('[name="currency"]').value = ext.currency === 'VES' ? 'VES' : 'USD';
                if (ext.total_neto_doc != null) {
                    const amtField = ext.currency === 'VES' ? 'amount_bs' : 'amount_usd';
                    form.querySelector(`[name="${amtField}"]`).value = Number(ext.total_neto_doc).toFixed(2);
                }

                // Renglones
                const items = Array.isArray(ext.items) ? ext.items : [];
                if (items.length > 0) {
                    itemsBody.innerHTML = '';
                    items.forEach((it) => {
                        const tr = buildRow(rowIndex++);
                        if (it.match_status === 'green') tr.classList.add('table-success');
                        else if (it.match_status === 'yellow') tr.classList.add('table-warning');
                        else if (it.match_status === 'blue') tr.classList.add('table-info');

                        if (it.product_id) {
                            field(tr, 'product_id').value = String(it.product_id);
                            const ps = tr.querySelector('.product-search');
                            if (ps) {
                                ps.value = it.product_label || '';
                                ps.dataset.selectedLabel = ps.value;
                            }
                        }
                        field(tr, 'description').value = it.full_description || it.description || '';
                        if (it.suggested_unit) {
                            const uEl = field(tr, 'unit');
                            const opt = Array.from(uEl.options).find((o) => o.value === it.suggested_unit);
                            if (opt) uEl.value = opt.value;
                        }
                        if (it.suggested_unit_factor && Number(it.suggested_unit_factor) > 1) {
                            field(tr, 'unit_factor').value = Number(it.suggested_unit_factor);
                        }
                        if (it.quantity != null) field(tr, 'quantity').value = it.quantity;
                        if (it.unit_cost != null) field(tr, 'unit_cost').value = it.unit_cost;
                        if (it.tax_rate != null) {
                            const tEl = field(tr, 'tax_rate');
                            const rateStr = String(Number(it.tax_rate));
                            const opt = Array.from(tEl.options).find((o) => Number(o.value) === Number(rateStr));
                            if (opt) tEl.value = opt.value;
                        }

                        const badges = [];
                        if (it.match_source === 'alias') badges.push('Alias aprendido');
                        else if (it.match_source === 'fuzzy') badges.push('Sugerido (revisar)');
                        else if (it.match_source === 'new') badges.push('Sin vínculo en catálogo');
                        if (it.pack_size_hint && Number(it.pack_size_hint) > 1) badges.push('Empaque detectado: ×' + it.pack_size_hint);
                        if (it.warning) badges.push('Aviso: ' + it.warning);

                        if (badges.length) {
                            const note = document.createElement('div');
                            note.className = 'small text-muted mt-1';
                            note.textContent = badges.join(' · ');
                            field(tr, 'description').after(note);
                        }

                        itemsBody.appendChild(tr);
                        recalcRow(tr);
                    });
                    expressBtn?.classList.remove('d-none');
                }

                updateSummary();

                const parts = [];
                if (data.duplicate_invoice) {
                    const dup = data.duplicate_invoice;
                    const msg = dup.is_note_upgrade
                        ? `<strong>Nota de entrega previa detectada (#${dup.id}):</strong> ya existe «${escHtml(dup.invoice_number)}» como nota de entrega. <a href="${escHtml(dup.edit_url)}" class="alert-link">Edítala aquí</a> para actualizarla a Factura Fiscal sin duplicar la deuda.`
                        : `<strong>Posible duplicado (#${dup.id}):</strong> ya existe «${escHtml(dup.invoice_number)}» (${escHtml(dup.supplier_name)}). <a href="${escHtml(dup.show_url)}" class="alert-link">Ver documento existente</a>.`;
                    parts.push('<div class="mb-1 text-danger">' + msg + '</div>');
                }
                parts.push(
                    `<strong>Lectura completada (${escHtml(ext.source_mode || data.driver)} · ${data.elapsed_ms || 0} ms):</strong> `
                    + `${ext.items_math_ok || 0}/${ext.items_count || 0} renglones cuadrados`
                    + (ext.totals_match ? ' · Total verificado.' : ' · Revisa los renglones en amarillo.')
                    + (data.supplier_match ? ` · Proveedor detectado: <strong>${escHtml(data.supplier_match.name)}</strong>.` : ' · Selecciona el proveedor.')
                    + ` Archivo adjuntado listo para guardar.`
                );
                setOcrBanner(data.duplicate_invoice ? 'warning' : (ext.totals_match ? 'success' : 'warning'), parts.join(''));
            } catch (err) {
                setOcrBanner('danger', 'No se pudo contactar con el servicio local de lectura. Puedes llenar la factura manualmente.');
            } finally {
                ocrBtn.disabled = false;
            }
        });
    })();
</script>
@endpush
