@extends('layout')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h1 class="mb-0"><i class="bi bi-calculator"></i> Calculadora de Costos — Impresión 3D</h1>
        <div class="text-muted small">
            Calcula costos reales con tu inventario de filamento/resina, amortización de impresoras y tasa BCV.
        </div>
    </div>
    <div class="d-flex gap-2">
        @if(auth()->user()?->hasRole('admin'))
            <a href="{{ route('settings.print3d.edit') }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-gear"></i> Impresoras y tarifas
            </a>
        @endif
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif
@if($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="row g-4">
    {{-- COLUMNA IZQUIERDA: ENTRADAS --}}
    <div class="col-lg-8">
        {{-- Carga opcional de archivo del laminador --}}
        <div class="card mb-3 border-primary-subtle">
            <div class="card-body py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div>
                    <strong class="small"><i class="bi bi-file-earmark-code"></i> Atajo opcional (.gcode / .3mf)</strong>
                    <div class="small text-muted">Sube el archivo exportado de Creality Print, Creality Slicer, Bambu Studio, OrcaSlicer, PrusaSlicer o Cura para llenar tiempo y gramos automáticamente.</div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <input type="file" id="slicerFileInput" class="form-control form-control-sm" accept=".gcode,.gco,.g,.3mf" style="max-width: 260px;">
                    <span id="slicerStatus" class="small text-muted"></span>
                </div>
            </div>
        </div>

        {{-- 1. Pieza, Impresora y Tiempo --}}
        <div class="card mb-3">
            <div class="card-header"><strong>1. Pieza, impresora y tiempo de impresión</strong></div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="quote_title">Nombre de la pieza / trabajo</label>
                        <input type="text" id="quote_title" class="form-control" placeholder="Ej: Soporte teléfono personalizado" oninput="recalculate()">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="printer_id">Impresora 3D</label>
                        <select id="printer_id" class="form-select" onchange="onPrinterChange()">
                            <option value="">Sin perfil de impresora (solo material/mano de obra)</option>
                            @foreach($printers as $printer)
                                <option value="{{ $printer->id }}" @selected($loop->first)>
                                    {{ $printer->name }} (${{ number_format($printer->machineCostPerHour(), 3) }}/h · {{ $printer->power_watts }}W)
                                </option>
                            @endforeach
                        </select>
                        @if($printers->isEmpty() && auth()->user()?->hasRole('admin'))
                            <div class="form-text"><a href="{{ route('settings.print3d.edit') }}">Agrega tus impresoras</a> para incluir amortización y mantenimiento.</div>
                        @endif
                    </div>

                    <div class="col-4 col-md-3">
                        <label class="form-label" for="print_hours">Horas</label>
                        <input type="number" id="print_hours" class="form-control" min="0" step="1" value="2" oninput="recalculate()">
                    </div>
                    <div class="col-4 col-md-3">
                        <label class="form-label" for="print_minutes">Minutos</label>
                        <input type="number" id="print_minutes" class="form-control" min="0" max="59" step="1" value="30" oninput="recalculate()">
                    </div>
                    <div class="col-4 col-md-3">
                        <label class="form-label" for="batch_qty">Piezas en el lote</label>
                        <input type="number" id="batch_qty" class="form-control" min="1" step="1" value="1" oninput="recalculate()">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="failure_percent">Merma / fallos (%)</label>
                        <input type="number" id="failure_percent" class="form-control" min="0" max="100" step="0.5"
                               value="{{ $printers->first()?->default_failure_percent ?? $config['default_failure_percent'] }}" oninput="recalculate()">
                    </div>
                </div>
            </div>
        </div>

        {{-- 2. Filamentos / Resinas --}}
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong>2. Filamento / Resina (conectado al inventario)</strong>
                <button type="button" class="btn btn-sm btn-outline-primary" onclick="addMaterialRow()">+ Agregar filamento / color</button>
            </div>
            <div class="card-body">
                <div id="materialsContainer" class="d-flex flex-column gap-2"></div>
                <div class="small text-muted mt-2">
                    Tip: carga tus bobinas en <strong>Inventario → Productos</strong> marcando <em>Materia prima</em> (en <code>KG</code> o <code>G</code>) para que aparezcan aquí con su costo real y stock disponible.
                </div>
            </div>
        </div>

        {{-- 3. Mano de obra, insumos extra y embalaje --}}
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <strong>3. Mano de obra, accesorios y embalaje</strong>
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="addExtraRow()">+ Agregar accesorio / herraje</button>
            </div>
            <div class="card-body">
                <div class="row g-3 mb-3">
                    <div class="col-6 col-md-3">
                        <label class="form-label" for="prep_minutes">Preparación (min)</label>
                        <input type="number" id="prep_minutes" class="form-control" min="0" step="1" value="10" oninput="recalculate()">
                        <div class="form-text">Laminar, nivelar, iniciar.</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label" for="prep_hourly_rate">Tarifa prep. ($/h)</label>
                        <input type="number" id="prep_hourly_rate" class="form-control" min="0" step="0.01" value="{{ $config['prep_hourly_rate'] }}" oninput="recalculate()">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label" for="post_minutes">Post-proceso (min)</label>
                        <input type="number" id="post_minutes" class="form-control" min="0" step="1" value="10" oninput="recalculate()">
                        <div class="form-text">Soportes, lijado, armado.</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label" for="post_hourly_rate">Tarifa post ($/h)</label>
                        <input type="number" id="post_hourly_rate" class="form-control" min="0" step="0.01" value="{{ $config['post_hourly_rate'] }}" oninput="recalculate()">
                    </div>
                </div>

                <div id="extrasContainer" class="d-flex flex-column gap-2 mb-3"></div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="packaging_usd">Embalaje / bolsa / caja ($)</label>
                        <input type="number" id="packaging_usd" class="form-control" min="0" step="0.01" value="{{ $config['default_packaging_usd'] }}" oninput="recalculate()">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="other_usd">Otros gastos / comisiones ($)</label>
                        <input type="number" id="other_usd" class="form-control" min="0" step="0.01" value="0" oninput="recalculate()">
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- COLUMNA DERECHA: RESUMEN EN VIVO Y ACCIONES --}}
    <div class="col-lg-4">
        <div class="card sticky-top shadow-sm" style="top: 1rem;">
            <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
                <strong>Resumen de costos y precio</strong>
                @if($bcvRate > 0)
                    <span class="badge bg-light text-dark">BCV: {{ number_format($bcvRate, 2, ',', '.') }}</span>
                @endif
            </div>
            <div class="card-body">
                <table class="table table-sm mb-3">
                    <tbody>
                        <tr>
                            <td>Filamento / resina neto (<span id="sum_grams">0</span> g)</td>
                            <td class="text-end" id="sum_material_net">$ 0.00</td>
                        </tr>
                        <tr>
                            <td>Merma / fallos (<span id="sum_failure_pct">0</span>%)</td>
                            <td class="text-end" id="sum_wastage">$ 0.00</td>
                        </tr>
                        <tr>
                            <td>
                                Electricidad
                                <span class="text-muted small">
                                    @if($config['electricity_mode'] === 'monthly')
                                        (mensual)
                                    @elseif($config['electricity_mode'] === 'kwh')
                                        (kWh)
                                    @else
                                        (incluida en fijos)
                                    @endif
                                </span>
                            </td>
                            <td class="text-end" id="sum_electricity">$ 0.00</td>
                        </tr>
                        <tr>
                            <td>Amortización + mantenimiento</td>
                            <td class="text-end" id="sum_machine">$ 0.00</td>
                        </tr>
                        <tr>
                            <td>Mano de obra</td>
                            <td class="text-end" id="sum_labor">$ 0.00</td>
                        </tr>
                        <tr>
                            <td>Accesorios, embalaje y otros</td>
                            <td class="text-end" id="sum_extras">$ 0.00</td>
                        </tr>
                        <tr class="table-light fw-bold">
                            <td>Costo total del lote</td>
                            <td class="text-end" id="sum_total_cost">$ 0.00</td>
                        </tr>
                        <tr class="fw-bold">
                            <td>Costo unitario</td>
                            <td class="text-end text-primary" id="sum_unit_cost">$ 0.00</td>
                        </tr>
                    </tbody>
                </table>

                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-bold" for="markup_percent">Margen (%)</label>
                        <input type="number" id="markup_percent" class="form-control" min="0" step="1"
                               value="{{ $config['default_markup_percent'] }}" oninput="onMarkupInput()">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-bold" for="final_unit_price">Precio unitario ($)</label>
                        <input type="number" id="final_unit_price" class="form-control fw-bold" min="0" step="0.01"
                               value="0.00" oninput="onManualPriceInput()">
                    </div>
                </div>

                <div class="p-3 rounded bg-success-subtle border border-success-subtle mb-3">
                    <div class="d-flex justify-content-between align-items-baseline">
                        <span class="small fw-semibold">Precio sugerido (<span id="sum_batch_label">1 pieza</span>):</span>
                        <span class="fs-4 fw-bold text-success" id="sum_total_price">$ 0.00</span>
                    </div>
                    @if($bcvRate > 0)
                        <div class="d-flex justify-content-between small text-muted">
                            <span>Equivalente BCV:</span>
                            <strong id="sum_total_price_bs">Bs. 0,00</strong>
                        </div>
                    @endif
                    <div class="d-flex justify-content-between small mt-1">
                        <span>Ganancia neta estimada:</span>
                        <strong class="text-success" id="sum_profit">$ 0.00</strong>
                    </div>
                </div>

                <div class="d-grid gap-2">
                    <button type="button" class="btn btn-outline-success" onclick="copyWhatsAppQuote()">
                        <i class="bi bi-whatsapp"></i> Copiar presupuesto para WhatsApp
                    </button>

                    @if($canManageInventory)
                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#saveProductModal" onclick="prepareSaveProductModal()">
                            <i class="bi bi-box-arrow-in-down"></i> Guardar como Producto + Receta
                        </button>
                        <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deductStockModal" onclick="prepareDeductStockModal()">
                            <i class="bi bi-scissors"></i> Descontar consumo / fallo de stock
                        </button>
                    @endif
                </div>
                <div id="copyFeedback" class="small text-success text-center mt-2" style="display:none;"></div>
            </div>
        </div>
    </div>
</div>

@if($canManageInventory)
{{-- MODAL 1: GUARDAR COMO PRODUCTO + RECETA --}}
<div class="modal fade" id="saveProductModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form action="{{ route('print3d.save-product') }}" method="POST" class="modal-content" id="saveProductForm">
            @csrf
            <div id="saveProductHiddenFields"></div>
            <div class="modal-header">
                <h5 class="modal-title">Guardar como Producto con Receta 3D</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">
                    El producto se guardará como <strong>preparado</strong> con su costo y precio calculados, y su receta descontará automáticamente el filamento (+ % merma) y accesorios al vender en el TPV.
                </p>
                <div class="mb-3">
                    <label class="form-label">¿Crear nuevo o actualizar uno existente?</label>
                    <select name="existing_product_id" id="modal_existing_product_id" class="form-select" onchange="toggleNewProductFields()">
                        <option value="">+ Crear producto nuevo</option>
                        @foreach($existingPrepared as $prod)
                            <option value="{{ $prod->id }}" data-name="{{ $prod->name }}" data-category="{{ $prod->category_id }}">
                                Actualizar: {{ $prod->name }} (${{ number_format($prod->price, 2) }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div id="newProductFields">
                    <div class="mb-3">
                        <label class="form-label">Categoría</label>
                        <select name="category_id" id="modal_category_id" class="form-select" required>
                            <option value="">Seleccione...</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}">{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Nombre del producto</label>
                        <input type="text" name="product_name" id="modal_product_name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">SKU (opcional)</label>
                        <input type="text" name="sku" class="form-control" placeholder="Ej: 3D-SOPORTE-01">
                    </div>
                    <div class="form-check mb-3">
                        <input type="checkbox" name="show_in_catalog" id="modal_show_in_catalog" class="form-check-input" value="1" checked>
                        <label for="modal_show_in_catalog" class="form-check-label">Mostrar en catálogo público</label>
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label">Precio de venta unitario ($)</label>
                    <input type="number" step="0.01" min="0" name="final_price" id="modal_final_price" class="form-control" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Guardar producto y receta</button>
            </div>
        </form>
    </div>
</div>

{{-- MODAL 2: DESCONTAR CONSUMO O FALLO DEL INVENTARIO --}}
<div class="modal fade" id="deductStockModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form action="{{ route('print3d.deduct-stock') }}" method="POST" class="modal-content" id="deductStockForm">
            @csrf
            <div id="deductStockHiddenFields"></div>
            <div class="modal-header">
                <h5 class="modal-title">Descontar filamento / insumos del stock</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">
                    Úsalo para rebajar del inventario el material gastado en una impresión única (sin crear producto) o registrar una impresión fallida como <strong>merma</strong> en el Kardex.
                </p>
                <div class="mb-3">
                    <label class="form-label">Motivo de salida</label>
                    <select name="deduct_mode" class="form-select" required>
                        <option value="production">Consumo de impresión / pieza personalizada (Autoconsumo)</option>
                        <option value="waste">Impresión fallida / desperdicio (Merma)</option>
                    </select>
                </div>
                <div class="form-check mb-3">
                    <input type="checkbox" name="include_wastage" id="modal_include_wastage" class="form-check-input" value="1">
                    <label for="modal_include_wastage" class="form-check-label">
                        Incluir también el % de merma/soportes configurado (desmarcado = solo gramos netos indicados)
                    </label>
                </div>
                <div class="mb-2">
                    <label class="form-label">Nota / referencia para el Kardex</label>
                    <input type="text" name="deduct_notes" id="modal_deduct_notes" class="form-control" placeholder="Ej: Prototipo cliente Juan / fallo corte eléctrico">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-danger">Confirmar descuento</button>
            </div>
        </form>
    </div>
</div>
@endif

<script>
    const PRINT3D_CONFIG = @json($config);
    const PRINT3D_PRINTERS = @json($printersPayload);
    const PRINT3D_MATERIALS = @json($materials->values());
    const PRINT3D_BCV_RATE = {{ (float) $bcvRate }};
    let manualPriceLocked = false;
    let materialRowSeq = 0;
    let extraRowSeq = 0;

    function money(v) {
        return '$ ' + (Number(v) || 0).toFixed(2);
    }

    function moneyBs(v) {
        return 'Bs. ' + (Number(v) || 0).toLocaleString('es-VE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function getSelectedPrinter() {
        const id = Number(document.getElementById('printer_id').value || 0);
        return PRINT3D_PRINTERS.find(p => Number(p.id) === id) || null;
    }

    function onPrinterChange() {
        const printer = getSelectedPrinter();
        if (printer && printer.default_failure_percent !== undefined) {
            document.getElementById('failure_percent').value = printer.default_failure_percent;
        }
        recalculate();
    }

    function buildMaterialOptions(selectedId = '') {
        let html = '<option value="">Manual (ingresar precio bobina)</option>';
        PRINT3D_MATERIALS.forEach(m => {
            const stockLabel = m.stock_grams > 0 ? ` · Stock: ${m.stock_grams} ${m.measure_label}` : ' · Sin stock';
            const costLabel = m.cost_per_gram > 0 ? ` · $${(m.cost_per_gram * 1000).toFixed(2)}/kg` : '';
            const rawTag = m.is_raw_material ? '★ ' : '';
            html += `<option value="${m.id}" ${String(selectedId) === String(m.id) ? 'selected' : ''}>${rawTag}${escapeHtml(m.name)}${costLabel}${stockLabel}</option>`;
        });
        return html;
    }

    function escapeHtml(str) {
        return String(str || '').replace(/[&<>"']/g, s => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[s]));
    }

    function addMaterialRow(preset = {}) {
        const idx = materialRowSeq++;
        const container = document.getElementById('materialsContainer');
        const div = document.createElement('div');
        div.className = 'row g-2 align-items-end border rounded p-2 material-row';
        div.dataset.idx = idx;
        div.innerHTML = `
            <div class="col-md-5">
                <label class="form-label small mb-1">Filamento / Resina</label>
                <select class="form-select form-select-sm mat-product" onchange="onMaterialProductChange(this)">
                    ${buildMaterialOptions(preset.product_id || '')}
                </select>
            </div>
            <div class="col-4 col-md-2">
                <label class="form-label small mb-1">Gramos / ml</label>
                <input type="number" class="form-control form-control-sm mat-grams" min="0" step="0.1" value="${preset.grams ?? 50}" oninput="recalculate()">
            </div>
            <div class="col-4 col-md-2 mat-manual-wrap">
                <label class="form-label small mb-1">Precio bobina ($)</label>
                <input type="number" class="form-control form-control-sm mat-spool-price" min="0" step="0.01" value="${preset.spool_price ?? 22}" oninput="recalculate()">
            </div>
            <div class="col-4 col-md-2 mat-manual-wrap">
                <label class="form-label small mb-1">Peso bobina (g)</label>
                <input type="number" class="form-control form-control-sm mat-spool-weight" min="1" step="1" value="${preset.spool_weight ?? 1000}" oninput="recalculate()">
            </div>
            <div class="col-8 col-md-4 mat-inv-info small text-muted" style="display:none;"></div>
            <div class="col-12 col-md-1 text-end">
                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" onclick="removeRow(this, '.material-row')" title="Quitar">&times;</button>
            </div>
        `;
        container.appendChild(div);
        onMaterialProductChange(div.querySelector('.mat-product'));
    }

    function onMaterialProductChange(selectEl) {
        const row = selectEl.closest('.material-row');
        const pid = Number(selectEl.value || 0);
        const mat = PRINT3D_MATERIALS.find(m => Number(m.id) === pid);
        const manualWraps = row.querySelectorAll('.mat-manual-wrap');
        const invInfo = row.querySelector('.mat-inv-info');

        if (mat) {
            manualWraps.forEach(el => el.style.display = 'none');
            invInfo.style.display = '';
            invInfo.innerHTML = `Costo: <strong>$${(mat.cost_per_gram * 1000).toFixed(2)}/kg</strong> ($${mat.cost_per_gram.toFixed(4)}/${mat.measure_label})<br>Disponible: <strong>${mat.stock_grams} ${mat.measure_label}</strong>`;
        } else {
            manualWraps.forEach(el => el.style.display = '');
            invInfo.style.display = 'none';
        }
        recalculate();
    }

    function addExtraRow(preset = {}) {
        const idx = extraRowSeq++;
        const container = document.getElementById('extrasContainer');
        const div = document.createElement('div');
        div.className = 'row g-2 align-items-end border rounded p-2 extra-row';
        div.dataset.idx = idx;
        div.innerHTML = `
            <div class="col-md-5">
                <label class="form-label small mb-1">Accesorio / herraje</label>
                <select class="form-select form-select-sm ext-product" onchange="onExtraProductChange(this)">
                    <option value="">Manual (texto libre)</option>
                    ${PRINT3D_MATERIALS.map(m => `<option value="${m.id}">${escapeHtml(m.name)} ($${Number(m.unit_cost).toFixed(2)}/${m.unit_code})</option>`).join('')}
                </select>
            </div>
            <div class="col-md-3 ext-name-wrap">
                <label class="form-label small mb-1">Descripción</label>
                <input type="text" class="form-control form-control-sm ext-name" placeholder="Ej: Imán / argolla" value="${escapeHtml(preset.name || '')}">
            </div>
            <div class="col-5 col-md-1">
                <label class="form-label small mb-1">Cant.</label>
                <input type="number" class="form-control form-control-sm ext-qty" min="0" step="0.1" value="${preset.quantity ?? 1}" oninput="recalculate()">
            </div>
            <div class="col-5 col-md-2">
                <label class="form-label small mb-1">Costo u. ($)</label>
                <input type="number" class="form-control form-control-sm ext-cost" min="0" step="0.01" value="${preset.unit_cost ?? 0.50}" oninput="recalculate()">
            </div>
            <div class="col-2 col-md-1 text-end">
                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" onclick="removeRow(this, '.extra-row')" title="Quitar">&times;</button>
            </div>
        `;
        container.appendChild(div);
        recalculate();
    }

    function onExtraProductChange(selectEl) {
        const row = selectEl.closest('.extra-row');
        const pid = Number(selectEl.value || 0);
        const mat = PRINT3D_MATERIALS.find(m => Number(m.id) === pid);
        const nameWrap = row.querySelector('.ext-name-wrap');
        if (mat) {
            row.querySelector('.ext-cost').value = Number(mat.unit_cost || 0).toFixed(2);
            nameWrap.style.display = 'none';
        } else {
            nameWrap.style.display = '';
        }
        recalculate();
    }

    function removeRow(btn, selector) {
        const rows = document.querySelectorAll(selector);
        if (selector === '.material-row' && rows.length <= 1) return;
        btn.closest(selector).remove();
        recalculate();
    }

    function collectCalculationState() {
        const printer = getSelectedPrinter();
        const batchQty = Math.max(1, parseInt(document.getElementById('batch_qty').value, 10) || 1);
        const printHours = Math.max(0, parseFloat(document.getElementById('print_hours').value) || 0);
        const printMinutes = Math.max(0, parseFloat(document.getElementById('print_minutes').value) || 0);
        const totalPrintHours = printHours + (printMinutes / 60);
        const failurePercent = Math.min(100, Math.max(0, parseFloat(document.getElementById('failure_percent').value) || 0));

        const materials = [];
        let materialNetCost = 0;
        let totalGrams = 0;

        document.querySelectorAll('.material-row').forEach(row => {
            const productId = row.querySelector('.mat-product').value;
            const grams = Math.max(0, parseFloat(row.querySelector('.mat-grams').value) || 0);
            const invMat = productId ? PRINT3D_MATERIALS.find(m => String(m.id) === String(productId)) : null;

            let costPerGram = 0;
            let spoolPrice = '';
            let spoolWeight = 1000;
            if (invMat) {
                costPerGram = Number(invMat.cost_per_gram) || 0;
            } else {
                spoolPrice = Math.max(0, parseFloat(row.querySelector('.mat-spool-price').value) || 0);
                spoolWeight = Math.max(1, parseFloat(row.querySelector('.mat-spool-weight').value) || 1000);
                costPerGram = spoolPrice / spoolWeight;
            }

            materialNetCost += grams * costPerGram;
            totalGrams += grams;
            materials.push({
                product_id: productId || '',
                name: invMat ? invMat.name : 'Filamento',
                grams,
                grams_per_stock_unit: invMat ? invMat.grams_per_stock_unit : 1000,
                spool_price: invMat ? '' : spoolPrice,
                spool_weight_grams: spoolWeight,
            });
        });

        const wastageCost = materialNetCost * (failurePercent / 100);
        const materialTotalCost = materialNetCost + wastageCost;

        // Electricidad
        let electricityPerHour = 0;
        if (PRINT3D_CONFIG.electricity_mode === 'monthly') {
            electricityPerHour = (Number(PRINT3D_CONFIG.monthly_electricity_usd) || 0) / Math.max(1, Number(PRINT3D_CONFIG.monthly_print_hours) || 1);
        } else if (PRINT3D_CONFIG.electricity_mode === 'kwh') {
            const watts = printer ? Number(printer.power_watts || 0) : 120;
            electricityPerHour = (watts / 1000) * (Number(PRINT3D_CONFIG.kwh_price_usd) || 0);
        }
        const electricityCost = totalPrintHours * electricityPerHour;
        const machineCost = printer ? totalPrintHours * Number(printer.machine_cost_per_hour || 0) : 0;

        // Mano de obra
        const prepMinutes = Math.max(0, parseFloat(document.getElementById('prep_minutes').value) || 0);
        const prepRate = Math.max(0, parseFloat(document.getElementById('prep_hourly_rate').value) || 0);
        const postMinutes = Math.max(0, parseFloat(document.getElementById('post_minutes').value) || 0);
        const postRate = Math.max(0, parseFloat(document.getElementById('post_hourly_rate').value) || 0);
        const laborCost = ((prepMinutes / 60) * prepRate) + ((postMinutes / 60) * postRate);

        // Extras
        const extras = [];
        let extrasItemsCost = 0;
        document.querySelectorAll('.extra-row').forEach(row => {
            const productId = row.querySelector('.ext-product').value;
            const qty = Math.max(0, parseFloat(row.querySelector('.ext-qty').value) || 0);
            const unitCost = Math.max(0, parseFloat(row.querySelector('.ext-cost').value) || 0);
            const name = row.querySelector('.ext-name').value.trim();
            extrasItemsCost += qty * unitCost;
            if (qty > 0) {
                extras.push({ product_id: productId || '', name, quantity: qty, unit_cost: unitCost });
            }
        });

        const packagingUsd = Math.max(0, parseFloat(document.getElementById('packaging_usd').value) || 0);
        const otherUsd = Math.max(0, parseFloat(document.getElementById('other_usd').value) || 0);
        const extrasTotalCost = extrasItemsCost + packagingUsd + otherUsd;

        const totalCost = materialTotalCost + electricityCost + machineCost + laborCost + extrasTotalCost;
        const unitCost = totalCost / batchQty;

        return {
            printer_id: printer ? printer.id : '',
            batch_qty: batchQty,
            print_hours: printHours,
            print_minutes: printMinutes,
            failure_percent: failurePercent,
            prep_minutes: prepMinutes,
            prep_hourly_rate: prepRate,
            post_minutes: postMinutes,
            post_hourly_rate: postRate,
            packaging_usd: packagingUsd,
            other_usd: otherUsd,
            materials,
            extras,
            totalGrams,
            materialNetCost,
            wastageCost,
            electricityCost,
            machineCost,
            laborCost,
            extrasTotalCost,
            totalCost,
            unitCost,
        };
    }

    function onMarkupInput() {
        manualPriceLocked = false;
        recalculate();
    }

    function onManualPriceInput() {
        manualPriceLocked = true;
        const state = collectCalculationState();
        const manualPrice = Math.max(0, parseFloat(document.getElementById('final_unit_price').value) || 0);
        if (state.unitCost > 0) {
            const impliedMarkup = Math.max(0, ((manualPrice / state.unitCost) - 1) * 100);
            document.getElementById('markup_percent').value = impliedMarkup.toFixed(1);
        }
        renderSummary(state, manualPrice);
    }

    function recalculate() {
        const state = collectCalculationState();
        const markup = Math.max(0, parseFloat(document.getElementById('markup_percent').value) || 0);
        const unitPrice = manualPriceLocked
            ? Math.max(0, parseFloat(document.getElementById('final_unit_price').value) || 0)
            : Number((state.unitCost * (1 + markup / 100)).toFixed(2));

        if (!manualPriceLocked) {
            document.getElementById('final_unit_price').value = unitPrice.toFixed(2);
        }
        renderSummary(state, unitPrice);
    }

    function renderSummary(state, unitPrice) {
        const totalPrice = unitPrice * state.batch_qty;
        const profit = totalPrice - state.totalCost;

        document.getElementById('sum_grams').textContent = state.totalGrams.toFixed(1);
        document.getElementById('sum_failure_pct').textContent = state.failure_percent.toFixed(1);
        document.getElementById('sum_material_net').textContent = money(state.materialNetCost);
        document.getElementById('sum_wastage').textContent = money(state.wastageCost);
        document.getElementById('sum_electricity').textContent = money(state.electricityCost);
        document.getElementById('sum_machine').textContent = money(state.machineCost);
        document.getElementById('sum_labor').textContent = money(state.laborCost);
        document.getElementById('sum_extras').textContent = money(state.extrasTotalCost);
        document.getElementById('sum_total_cost').textContent = money(state.totalCost);
        document.getElementById('sum_unit_cost').textContent = money(state.unitCost);
        document.getElementById('sum_batch_label').textContent = state.batch_qty === 1 ? '1 pieza' : `${state.batch_qty} piezas`;
        document.getElementById('sum_total_price').textContent = money(totalPrice);
        document.getElementById('sum_profit').textContent = money(profit);

        const bsEl = document.getElementById('sum_total_price_bs');
        if (bsEl && PRINT3D_BCV_RATE > 0) {
            bsEl.textContent = moneyBs(totalPrice * PRINT3D_BCV_RATE);
        }
    }

    function copyWhatsAppQuote() {
        const state = collectCalculationState();
        const unitPrice = Math.max(0, parseFloat(document.getElementById('final_unit_price').value) || 0);
        const totalPrice = unitPrice * state.batch_qty;
        const title = document.getElementById('quote_title').value.trim() || 'Pieza impresa en 3D';
        const header = PRINT3D_CONFIG.whatsapp_header || 'Cotización de Impresión 3D';

        const lines = [
            `*${header}*`,
            `• Trabajo: ${title}`,
            `• Cantidad: ${state.batch_qty} ${state.batch_qty === 1 ? 'unidad' : 'unidades'}`,
        ];
        if (state.batch_qty > 1) {
            lines.push(`• Precio unitario: ${money(unitPrice)}`);
        }
        lines.push(`• *Total: ${money(totalPrice)}*`);
        if (PRINT3D_BCV_RATE > 0) {
            lines.push(`• Referencia BCV: ${moneyBs(totalPrice * PRINT3D_BCV_RATE)}`);
        }

        const text = lines.join('\n');
        navigator.clipboard.writeText(text).then(() => {
            const fb = document.getElementById('copyFeedback');
            fb.textContent = 'Presupuesto copiado al portapapeles listo para pegar en WhatsApp.';
            fb.style.display = 'block';
            setTimeout(() => fb.style.display = 'none', 3500);
        });
    }

    function appendCalculationHiddenInputs(container) {
        const state = collectCalculationState();
        const markup = Math.max(0, parseFloat(document.getElementById('markup_percent').value) || 0);
        container.innerHTML = '';

        const add = (name, value) => {
            if (value === undefined || value === null) return;
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = String(value);
            container.appendChild(input);
        };

        add('printer_id', state.printer_id);
        add('batch_qty', state.batch_qty);
        add('print_hours', state.print_hours);
        add('print_minutes', state.print_minutes);
        add('failure_percent', state.failure_percent);
        add('markup_percent', markup);
        add('prep_minutes', state.prep_minutes);
        add('prep_hourly_rate', state.prep_hourly_rate);
        add('post_minutes', state.post_minutes);
        add('post_hourly_rate', state.post_hourly_rate);
        add('packaging_usd', state.packaging_usd);
        add('other_usd', state.other_usd);

        state.materials.forEach((m, i) => {
            add(`materials[${i}][product_id]`, m.product_id);
            add(`materials[${i}][name]`, m.name);
            add(`materials[${i}][grams]`, m.grams);
            add(`materials[${i}][grams_per_stock_unit]`, m.grams_per_stock_unit);
            if (m.spool_price !== '') add(`materials[${i}][spool_price]`, m.spool_price);
            add(`materials[${i}][spool_weight_grams]`, m.spool_weight_grams);
        });

        state.extras.forEach((e, i) => {
            add(`extras[${i}][product_id]`, e.product_id);
            add(`extras[${i}][name]`, e.name);
            add(`extras[${i}][quantity]`, e.quantity);
            add(`extras[${i}][unit_cost]`, e.unit_cost);
        });
    }

    function prepareSaveProductModal() {
        appendCalculationHiddenInputs(document.getElementById('saveProductHiddenFields'));
        const title = document.getElementById('quote_title').value.trim();
        if (title && !document.getElementById('modal_product_name').value) {
            document.getElementById('modal_product_name').value = title;
        }
        document.getElementById('modal_final_price').value = (parseFloat(document.getElementById('final_unit_price').value) || 0).toFixed(2);
        toggleNewProductFields();
    }

    function toggleNewProductFields() {
        const existing = document.getElementById('modal_existing_product_id').value;
        const wrap = document.getElementById('newProductFields');
        const cat = document.getElementById('modal_category_id');
        const name = document.getElementById('modal_product_name');
        if (existing) {
            wrap.style.display = 'none';
            cat.required = false;
            name.required = false;
        } else {
            wrap.style.display = '';
            cat.required = true;
            name.required = true;
        }
    }

    function prepareDeductStockModal() {
        appendCalculationHiddenInputs(document.getElementById('deductStockHiddenFields'));
        const title = document.getElementById('quote_title').value.trim();
        if (title && !document.getElementById('modal_deduct_notes').value) {
            document.getElementById('modal_deduct_notes').value = title;
        }
    }

    // Lector opcional .gcode / .3mf
    document.getElementById('slicerFileInput').addEventListener('change', async function () {
        const file = this.files[0];
        if (!file) return;
        const status = document.getElementById('slicerStatus');
        status.textContent = 'Leyendo...';

        const fd = new FormData();
        fd.append('slicer_file', file);

        try {
            const resp = await fetch('{{ route('print3d.parse-slicer') }}', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                body: fd,
            });
            const json = await resp.json();
            if (!resp.ok || !json.ok) {
                status.textContent = json.message || 'No se pudieron leer metadatos.';
                return;
            }
            const d = json.data;
            if (d.hours !== null) document.getElementById('print_hours').value = d.hours;
            if (d.minutes !== null) document.getElementById('print_minutes').value = d.minutes;
            if (d.grams !== null) {
                const firstGrams = document.querySelector('.material-row .mat-grams');
                if (firstGrams) firstGrams.value = d.grams;
            }
            const titleEl = document.getElementById('quote_title');
            if (!titleEl.value && d.filename) {
                titleEl.value = d.filename.replace(/\.(gcode|gco|g|3mf)$/i, '');
            }
            status.textContent = `Listo (${d.hours ?? 0}h ${d.minutes ?? 0}m · ${d.grams ?? '?'} g)`;
            recalculate();
        } catch (err) {
            status.textContent = 'Error al leer el archivo.';
        }
    });

    // Inicializar primera fila de filamento (priorizando la primera materia prima disponible)
    const firstRaw = PRINT3D_MATERIALS.find(m => m.is_raw_material);
    addMaterialRow({ product_id: firstRaw ? firstRaw.id : '', grams: 50 });
</script>
@endsection
