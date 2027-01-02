@extends('layout')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1>Nuevo producto</h1>
    <button class="btn btn-sm btn-outline-secondary" onclick="startProductFormTour()">
        <i class="bi bi-question-circle"></i> Tour del formulario
    </button>
</div>

@if($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
<form action="{{ route('products.store') }}" method="POST" class="mt-3" enctype="multipart/form-data" id="productForm">
    @csrf
    <div class="mb-3" id="prod-category">
        <label class="form-label">Categoría</label>
        <select name="category_id" class="form-select" required>
            <option value="">Seleccione...</option>
            @foreach($categories as $category)
                <option value="{{ $category->id }}">{{ $category->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="mb-3" id="prod-name">
        <label class="form-label">Nombre</label>
        <input type="text" name="name" class="form-control" required>
    </div>
    <div class="mb-3" id="prod-sku">
        <label class="form-label">Código / SKU interno (opcional)</label>
        <input type="text" name="sku" class="form-control" value="{{ old('sku') }}" placeholder="Ej: HNY-0248, HMB-CASA">
        <div class="form-text">Código interno o de proveedor para inventario y catálogos. El código de barras (EAN/UPC) va en la sección Barcodes de abajo.</div>
    </div>
    <div class="mb-3" id="prod-description">
        <label class="form-label">Descripción</label>
        <textarea name="description" class="form-control"></textarea>
    </div>
    <div class="mb-3" id="prod-description-zh">
        <label class="form-label">Descripción en chino simplificado (editable, se traduce automáticamente si se deja vacío)</label>
        <textarea name="description_zh" class="form-control"></textarea>
    </div>
    <div class="border rounded p-3 mb-3" id="prod-location">
        <h5 class="mb-3">Ubicación logística</h5>
        <div class="row g-3">
            <div class="col-md-6" id="prod-warehouse">
                <label class="form-label">Almacén / Bodega</label>
                <select name="warehouse_id" id="warehouse_id" class="form-select">
                    <option value="">Sin asignar</option>
                    @foreach($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" @selected(old('warehouse_id', $defaultWarehouseId) == $warehouse->id)>{{ $warehouse->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6" id="prod-location-select">
                <label class="form-label">Ubicación</label>
                <select name="location_id" id="location_id" class="form-select">
                    <option value="">Sin asignar</option>
                    @foreach($locations as $location)
                        <option value="{{ $location->id }}" data-warehouse="{{ $location->warehouse_id }}" data-aisle="{{ $location->aisle }}" data-shelf="{{ $location->shelf }}" data-rack="{{ $location->rack }}" data-bin="{{ $location->bin }}" data-section="{{ $location->section }}" @selected(old('location_id', $defaultLocationId) == $location->id)>
                            {{ $location->name }}@if($location->warehouse) ({{ $location->warehouse->name }})@endif
                        </option>
                    @endforeach
                </select>
            </div>
        </div>
        <div id="location-details" class="mt-3 small text-muted" style="display: none;"></div>
    </div>
    <div class="mb-3" id="prod-image">
        <label class="form-label">Imagen principal</label>
        <input type="file" name="image" class="form-control" accept="image/*">
        <div class="form-text">Opcional. JPG, PNG o WEBP, máximo 5 MB.</div>
    </div>
    <div class="mb-3" id="prod-gallery">
        <label class="form-label">Imágenes adicionales (galería)</label>
        <input type="file" name="images[]" class="form-control" accept="image/*" multiple>
        <div class="form-text">Puedes seleccionar varias imágenes. JPG, PNG o WEBP, máximo 5 MB cada una.</div>
    </div>
    <div class="border rounded p-3 mb-3" id="prod-pricing">
        <h5 class="mb-3">Precio &amp; Impuestos</h5>
        <div class="row g-3">
            <div class="col-md-4" id="prod-cost">
                <label class="form-label">Costo ($)</label>
                <input type="number" step="0.000001" min="0" name="cost" id="cost" class="form-control" value="{{ old('cost') }}">
            </div>
            <div class="col-md-4" id="prod-margin">
                <label class="form-label">Margen de ganancia (%)</label>
                <input type="number" step="0.01" min="0" name="markup_percent" id="markup_percent" class="form-control" value="{{ old('markup_percent') }}">
            </div>
            <div class="col-md-4" id="prod-price">
                <label class="form-label">Precio de venta ($)</label>
                <input type="number" step="0.01" min="0" name="price" id="price" class="form-control" value="{{ old('price') }}" required>
            </div>
        </div>
        <div class="form-check mt-3" id="prod-tax">
            <input class="form-check-input" type="checkbox" name="is_tax_inclusive" id="is_tax_inclusive" {{ old('is_tax_inclusive', true) ? 'checked' : '' }}>
            <label class="form-check-label" for="is_tax_inclusive">Precio incluye impuesto</label>
        </div>
        <div class="form-check mt-2" id="prod-service">
            <input class="form-check-input" type="checkbox" name="is_service" id="is_service" {{ old('is_service') ? 'checked' : '' }}>
            <label class="form-check-label" for="is_service">Servicio (no usa stock)</label>
        </div>
        <div class="form-check mt-2" id="prod-price-change">
            <input class="form-check-input" type="checkbox" name="is_price_change_allowed" id="is_price_change_allowed" {{ old('is_price_change_allowed') ? 'checked' : '' }}>
            <label class="form-check-label" for="is_price_change_allowed">Cambio de precio permitido</label>
        </div>
        <div class="row g-2 mt-2 align-items-end" id="prod-warranty">
            <div class="col-sm-5 col-md-4">
                <label class="form-label" for="warranty_months">Garantía (meses)</label>
                <input type="number" min="0" max="120" step="1" name="warranty_months" id="warranty_months" class="form-control" value="{{ old('warranty_months') }}" placeholder="Usa la de la categoría">
                <div class="form-text">Vacío: la de la categoría. 0: sin garantía.</div>
            </div>
            <div class="col-sm-7 col-md-8">
                <div class="form-check mb-4">
                    <input class="form-check-input" type="checkbox" name="requires_serial" id="requires_serial" value="1" {{ old('requires_serial') ? 'checked' : '' }}>
                    <label class="form-check-label" for="requires_serial">Requiere serial/IMEI al vender (uno por unidad)</label>
                </div>
            </div>
        </div>
    </div>

    <div class="border rounded p-3 mb-3" id="prod-barcodes">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h5 class="mb-0">Códigos de barras (EAN / UPC / Code-128)</h5>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="add-barcode-row">Agregar barcode</button>
        </div>
        <div class="table-responsive">
            <table class="table table-sm mb-0" id="barcodes-table">
                <thead>
                <tr>
                    <th style="width: 240px;">Barcode</th>
                    <th style="width: 220px;">Etiqueta (opcional)</th>
                    <th style="width: 160px;">Multiplicador</th>
                    <th style="width: 70px;"></th>
                </tr>
                </thead>
                <tbody>
                @php($rows = old('barcodes', [['barcode' => '', 'label' => '', 'multiplier' => 1]]))
                @php($rows = count($rows) ? $rows : [['barcode' => '', 'label' => '', 'multiplier' => 1]])
                @foreach($rows as $i => $row)
                    <tr>
                        <td>
                            <input type="text" name="barcodes[{{ $i }}][barcode]" class="form-control form-control-sm font-monospace barcode-input" maxlength="50" autocomplete="off" value="{{ $row['barcode'] ?? '' }}" placeholder="Escanea o escribe el código">
                        </td>
                        <td>
                            <input type="text" name="barcodes[{{ $i }}][label]" class="form-control form-control-sm" maxlength="50" value="{{ $row['label'] ?? '' }}" placeholder="unidad / caja">
                        </td>
                        <td>
                            <input type="number" step="0.001" min="0.001" name="barcodes[{{ $i }}][multiplier]" class="form-control form-control-sm" value="{{ $row['multiplier'] ?? 1 }}">
                        </td>
                        <td class="text-end">
                            <button type="button" class="btn btn-sm btn-outline-danger remove-barcode-row">X</button>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="form-text">Escanea directamente el código del empaque (Enter no envía el formulario). Usa multiplicador 1 para unidad, o 6, 12, 24 para caja/bulto.</div>
    </div>
    <div class="border rounded p-3 mb-3" id="prod-variants">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h5 class="mb-0">Variantes</h5>
        </div>
        <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" name="has_variants" id="has_variants" {{ old('has_variants') ? 'checked' : '' }}>
            <label class="form-check-label" for="has_variants">Este producto tiene variantes (color, tamaño, modelo, etc.)</label>
        </div>
        <div id="variants-section" style="display: {{ old('has_variants') ? 'block' : 'none' }};">
            <div id="variant-attributes-container" class="mb-3">
                @php($attrs = old('variant_attributes', [['name' => '', 'values' => '']]))
                @foreach($attrs as $i => $attr)
                <div class="row g-2 variant-attribute-row mb-2" data-index="{{ $i }}">
                    <div class="col-md-4">
                        <input type="text" name="variant_attributes[{{ $i }}][name]" class="form-control form-control-sm" value="{{ $attr['name'] ?? '' }}" placeholder="Atributo (ej: Color)">
                    </div>
                    <div class="col-md-6">
                        <input type="text" name="variant_attributes[{{ $i }}][values]" class="form-control form-control-sm" value="{{ $attr['values'] ?? '' }}" placeholder="Valores separados por coma (ej: Rojo, Azul, Negro)">
                    </div>
                    <div class="col-md-2">
                        <button type="button" class="btn btn-sm btn-outline-danger w-100 remove-variant-attr">Quitar</button>
                    </div>
                </div>
                @endforeach
            </div>
            <button type="button" class="btn btn-sm btn-outline-secondary mb-3" id="add-variant-attribute">+ Agregar atributo</button>
            <button type="button" class="btn btn-sm btn-primary mb-3" id="generate-variants">Generar combinaciones</button>

            <div id="generated-variants" style="display: none;">
                <h6 class="mb-2">Variantes generadas</h6>
                <div class="table-responsive">
                    <table class="table table-sm mb-0" id="variants-table">
                        <thead>
                            <tr>
                                <th>Variante</th>
                                <th style="width: 180px;">SKU</th>
                                <th style="width: 130px;">Precio</th>
                                <th style="width: 100px;">Stock</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
                <div class="form-text">El precio base del producto padre se usa como default.</div>
            </div>
        </div>
    </div>

    <div class="border rounded p-3 mb-3" id="prod-inventory">
        <h5 class="mb-3">Inventario y tipo de producto</h5>
        <div class="row">
            <div class="col-md-6" id="prod-type-checks">
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" name="is_stock_tracked" id="is_stock_tracked">
                    <label class="form-check-label" for="is_stock_tracked">Controla inventario</label>
                </div>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" name="is_prepared" id="is_prepared">
                    <label class="form-check-label" for="is_prepared">Es producto preparado (tiene receta)</label>
                </div>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" name="is_raw_material" id="is_raw_material">
                    <label class="form-check-label" for="is_raw_material">Es insumo / materia prima (no se vende directo)</label>
                </div>
            </div>
            <div class="col-md-6" id="prod-units">
                <div class="mb-2">
                    <label class="form-label" for="stock_unit_id">Unidad de inventario</label>
                    <select name="stock_unit_id" id="stock_unit_id" class="form-select">
                        <option value="">Sin unidad específica</option>
                        @foreach($units as $unit)
                            <option value="{{ $unit->id }}">{{ $unit->name }}@if($unit->category) ({{ $unit->category }})@endif</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label" for="base_unit_id">Unidad base para recetas (opcional)</label>
                    <select name="base_unit_id" id="base_unit_id" class="form-select">
                        <option value="">Sin unidad específica</option>
                        @foreach($units as $unit)
                            <option value="{{ $unit->id }}">{{ $unit->name }}@if($unit->category) ({{ $unit->category }})@endif</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label" for="default_unit">Unidad por defecto (texto libre, legado)</label>
                    <select name="default_unit" id="default_unit" class="form-select">
                        <option value="">Sin unidad específica</option>
                        <option value="unidad">Unidad</option>
                        <option value="kg">Kilogramo (kg)</option>
                        <option value="g">Gramo (g)</option>
                        <option value="l">Litro (l)</option>
                        <option value="ml">Mililitro (ml)</option>
                    </select>
                </div>
            </div>
        </div>
    </div>
    <div class="form-check mb-2" id="prod-active">
        <input class="form-check-input" type="checkbox" name="is_active" id="is_active" checked>
        <label class="form-check-label" for="is_active">Activo (disponible en TPV)</label>
    </div>
    <div class="form-check mb-3" id="prod-catalog">
        <input class="form-check-input" type="checkbox" name="show_in_catalog" id="show_in_catalog" value="1" checked>
        <label class="form-check-label" for="show_in_catalog">Visible en catálogo público, pedidos en línea y WhatsApp Business</label>
    </div>
    <button type="submit" class="btn btn-primary">Guardar</button>
    @include('products._location_warning')
    <a href="{{ route('products.index') }}" class="btn btn-secondary">Cancelar</a>
</form>

<script>
    (function() {
        const table = document.getElementById('barcodes-table');
        const addBtn = document.getElementById('add-barcode-row');

        if (table && addBtn) {
            function renumber() {
                const rows = Array.from(table.querySelectorAll('tbody tr'));
                rows.forEach((tr, idx) => {
                    tr.querySelectorAll('input[name^="barcodes["]').forEach((input) => {
                        input.name = input.name.replace(/barcodes\[\d+\]/, 'barcodes[' + idx + ']');
                    });
                });
            }

            addBtn.addEventListener('click', function() {
                const tbody = table.querySelector('tbody');
                const idx = tbody.querySelectorAll('tr').length;
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td><input type="text" name="barcodes[${idx}][barcode]" class="form-control form-control-sm font-monospace barcode-input" maxlength="50" autocomplete="off" placeholder="Escanea o escribe el código"></td>
                    <td><input type="text" name="barcodes[${idx}][label]" class="form-control form-control-sm" maxlength="50" placeholder="unidad / caja"></td>
                    <td><input type="number" step="0.001" min="0.001" name="barcodes[${idx}][multiplier]" class="form-control form-control-sm" value="1"></td>
                    <td class="text-end"><button type="button" class="btn btn-sm btn-outline-danger remove-barcode-row">X</button></td>
                `;
                tbody.appendChild(tr);
                tr.querySelector('.barcode-input')?.focus();
            });

            // Los lectores USB de código de barras envían Enter al terminar: evitar que eso envíe el formulario
            table.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' && e.target.classList.contains('barcode-input')) {
                    e.preventDefault();
                    e.target.value = e.target.value.trim();
                    const nextLabel = e.target.closest('tr')?.querySelector('input[name$="[label]"]');
                    if (nextLabel) nextLabel.focus();
                }
            });

            table.addEventListener('click', function(e) {
                const btn = e.target.closest('.remove-barcode-row');
                if (!btn) return;
                const tr = btn.closest('tr');
                if (tr) tr.remove();
                renumber();
            });
        }

        // Reglas de costo / margen / precio
        const costInput = document.getElementById('cost');
        const marginInput = document.getElementById('markup_percent');
        const priceInput = document.getElementById('price');

        function parseNumber(input) {
            const v = parseFloat(input.value.replace(',', '.'));
            return isNaN(v) ? null : v;
        }

        function recalcPriceFromCostAndMargin() {
            if (!costInput || !marginInput || !priceInput) return;
            const cost = parseNumber(costInput);
            const margin = parseNumber(marginInput);
            if (cost === null || margin === null) return;
            if (cost < 0 || margin < 0) return;
            const price = cost * (1 + margin / 100);
            priceInput.value = price.toFixed(2);
        }

        function recalcMarginFromCostAndPrice() {
            if (!costInput || !marginInput || !priceInput) return;
            const cost = parseNumber(costInput);
            const price = parseNumber(priceInput);
            if (cost === null || price === null) return;
            if (cost <= 0) return;
            const margin = (price / cost - 1) * 100;
            marginInput.value = margin.toFixed(2);
        }

        if (costInput && marginInput && priceInput) {
            costInput.addEventListener('input', recalcPriceFromCostAndMargin);
            marginInput.addEventListener('input', recalcPriceFromCostAndMargin);
            priceInput.addEventListener('input', recalcMarginFromCostAndPrice);
        }

        // Variantes
        const hasVariantsCheckbox = document.getElementById('has_variants');
        const variantsSection = document.getElementById('variants-section');
        const variantAttrsContainer = document.getElementById('variant-attributes-container');
        const addVariantAttrBtn = document.getElementById('add-variant-attribute');
        const generateVariantsBtn = document.getElementById('generate-variants');
        const generatedVariantsDiv = document.getElementById('generated-variants');
        const variantsTableBody = document.querySelector('#variants-table tbody');

        if (hasVariantsCheckbox && variantsSection) {
            hasVariantsCheckbox.addEventListener('change', function() {
                variantsSection.style.display = this.checked ? 'block' : 'none';
            });
        }

        function renumberVariantAttrs() {
            const rows = Array.from(variantAttrsContainer.querySelectorAll('.variant-attribute-row'));
            rows.forEach((row, idx) => {
                row.dataset.index = idx;
                row.querySelectorAll('input').forEach((input) => {
                    input.name = input.name.replace(/variant_attributes\[\d+\]/, 'variant_attributes[' + idx + ']');
                });
            });
        }

        if (addVariantAttrBtn && variantAttrsContainer) {
            addVariantAttrBtn.addEventListener('click', function() {
                const idx = variantAttrsContainer.querySelectorAll('.variant-attribute-row').length;
                const div = document.createElement('div');
                div.className = 'row g-2 variant-attribute-row mb-2';
                div.dataset.index = idx;
                div.innerHTML = `
                    <div class="col-md-4">
                        <input type="text" name="variant_attributes[${idx}][name]" class="form-control form-control-sm" placeholder="Atributo (ej: Color)">
                    </div>
                    <div class="col-md-6">
                        <input type="text" name="variant_attributes[${idx}][values]" class="form-control form-control-sm" placeholder="Valores separados por coma (ej: Rojo, Azul, Negro)">
                    </div>
                    <div class="col-md-2">
                        <button type="button" class="btn btn-sm btn-outline-danger w-100 remove-variant-attr">Quitar</button>
                    </div>
                `;
                variantAttrsContainer.appendChild(div);
            });

            variantAttrsContainer.addEventListener('click', function(e) {
                const btn = e.target.closest('.remove-variant-attr');
                if (!btn) return;
                const row = btn.closest('.variant-attribute-row');
                if (row) {
                    row.remove();
                    renumberVariantAttrs();
                }
            });
        }

        function cartesianProduct(arrays) {
            return arrays.reduce((a, b) => a.flatMap(d => b.map(e => [d, e].flat())));
        }

        if (generateVariantsBtn && variantsTableBody) {
            generateVariantsBtn.addEventListener('click', function() {
                const rows = variantAttrsContainer.querySelectorAll('.variant-attribute-row');
                const attrs = [];
                rows.forEach(row => {
                    const name = row.querySelector('input[name$="[name]"]')?.value.trim();
                    const values = row.querySelector('input[name$="[values]"]')?.value.split(',').map(v => v.trim()).filter(v => v);
                    if (name && values.length) {
                        attrs.push({ name, values });
                    }
                });

                if (attrs.length === 0) {
                    alert('Define al menos un atributo con valores.');
                    return;
                }

                const combinations = cartesianProduct(attrs.map(a => a.values.map(v => [a.name, v])));
                variantsTableBody.innerHTML = '';

                const basePrice = parseFloat(document.getElementById('price')?.value) || 0;

                combinations.forEach((combo, idx) => {
                    const attrsObj = {};
                    const labels = [];
                    combo.forEach(([name, value]) => {
                        attrsObj[name] = value;
                        labels.push(value);
                    });
                    const tr = document.createElement('tr');
                    tr.innerHTML = `
                        <td>
                            <input type="hidden" name="variants[${idx}][variant_attributes]" value='${JSON.stringify(attrsObj)}'>
                            <span class="small">${labels.join(' / ')}</span>
                        </td>
                        <td><input type="text" name="variants[${idx}][sku]" class="form-control form-control-sm" placeholder="SKU"></td>
                        <td><input type="number" step="0.01" min="0" name="variants[${idx}][price]" class="form-control form-control-sm" value="${basePrice.toFixed(2)}"></td>
                        <td><input type="number" min="0" name="variants[${idx}][stock_quantity]" class="form-control form-control-sm" value="0"></td>
                    `;
                    variantsTableBody.appendChild(tr);
                });

                generatedVariantsDiv.style.display = 'block';
            });
        }

        const warehouseSelect = document.getElementById('warehouse_id');
        const locationSelect = document.getElementById('location_id');
        const locationDetailsEl = document.getElementById('location-details');

        function filterProductLocations() {
            if (!warehouseSelect || !locationSelect) return;
            const warehouseId = warehouseSelect.value;
            let visibleCount = 0;
            Array.from(locationSelect.options).forEach(option => {
                if (!option.value) return;
                const matches = !warehouseId || option.dataset.warehouse === warehouseId;
                option.hidden = !matches;
                option.disabled = !matches;
                option.style.display = matches ? '' : 'none';
                if (matches) visibleCount++;
            });
            const selectedOption = locationSelect.options[locationSelect.selectedIndex];
            if (selectedOption && selectedOption.value && selectedOption.hidden) {
                locationSelect.value = '';
            }
            showLocationDetails(warehouseId && visibleCount === 0);
        }

        function showLocationDetails(noLocationsForWarehouse = false) {
            if (!locationSelect || !locationDetailsEl) return;
            const option = locationSelect.options[locationSelect.selectedIndex];
            if (option && option.value && warehouseSelect && !warehouseSelect.value && option.dataset.warehouse) {
                warehouseSelect.value = option.dataset.warehouse;
                filterProductLocations();
                return;
            }
            if (!option || !option.value) {
                if (noLocationsForWarehouse) {
                    locationDetailsEl.innerHTML = '<span class="text-warning-emphasis"><i class="bi bi-exclamation-triangle me-1"></i>Este depósito aún no tiene ubicaciones internas. Crea una en <a href="{{ route('warehouses.index') }}">Sitios / Depósitos</a>.</span>';
                    locationDetailsEl.style.display = 'block';
                } else {
                    locationDetailsEl.style.display = 'none';
                    locationDetailsEl.textContent = '';
                }
                return;
            }
            const parts = [];
            if (option.dataset.aisle) parts.push('Pasillo: ' + option.dataset.aisle);
            if (option.dataset.shelf) parts.push('Estante: ' + option.dataset.shelf);
            if (option.dataset.rack) parts.push('Anaquel: ' + option.dataset.rack);
            if (option.dataset.bin) parts.push('Cajón: ' + option.dataset.bin);
            if (option.dataset.section) parts.push('Vitrina/Sección: ' + option.dataset.section);
            locationDetailsEl.textContent = parts.join(' | ') || 'Sin detalles';
            locationDetailsEl.style.display = 'block';
        }

        warehouseSelect?.addEventListener('change', filterProductLocations);
        locationSelect?.addEventListener('change', () => showLocationDetails(false));
        window.filterProductLocations = filterProductLocations;
        window.showLocationDetails = showLocationDetails;

        filterProductLocations();
    })();

    function startProductFormTour() {
        if (typeof introJs === 'undefined') return;
        introJs()
            .setOptions({
                steps: [
                    { element: '#prod-category', intro: 'Selecciona la categoría del producto. Antes debes crear categorías desde el menú correspondiente.' },
                    { element: '#prod-name', intro: 'Nombre del producto como lo verán en el catálogo y el TPV.' },
                    { element: '#prod-sku', intro: 'Código interno o SKU. Es opcional pero útil para reportes y etiquetas.' },
                    { element: '#prod-description', intro: 'Descripción del producto. Se traducirá automáticamente al chino si dejas vacío el campo de abajo.' },
                    { element: '#prod-description-zh', intro: 'Descripción en chino. Si la dejas vacía, se genera automáticamente desde la descripción principal.' },
                    { element: '#prod-location', intro: 'Aquí asignas el depósito y la ubicación exacta del producto. La ubicación se filtra según el depósito seleccionado.' },
                    { element: '#prod-image', intro: 'Opcional: sube una imagen del producto para el catálogo público.' },
                    { element: '#prod-pricing', intro: 'Define costo, margen y precio de venta. Si pones costo y margen, el precio se calcula automáticamente.' },
                    { element: '#prod-barcodes', intro: 'Agrega códigos de barras para escanear en el TPV. El multiplicador sirve para empaques (ej: caja de 6 unidades).' },
                    { element: '#prod-inventory', intro: 'Indica si el producto controla stock, si es preparado o materia prima, y selecciona sus unidades.' },
                    { element: '#prod-active', intro: 'Desactiva productos que ya no vendes. No se eliminan, solo dejan de aparecer en el TPV y catálogo.' }
                ],
                nextLabel: 'Siguiente',
                prevLabel: 'Anterior',
                skipLabel: 'Saltar',
                doneLabel: 'Listo',
                showProgress: true,
                showBullets: true,
            })
            .start();
    }
</script>
@endsection
