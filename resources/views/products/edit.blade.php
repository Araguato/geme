@extends('layout')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1>Editar producto</h1>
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
<form action="{{ route('products.update', $product) }}" method="POST" class="mt-3" enctype="multipart/form-data" id="productForm">
    @csrf
    @method('PUT')
    <div class="mb-3" id="prod-category">
        <label class="form-label">Categoría</label>
        <select name="category_id" class="form-select" required>
            @foreach($categories as $category)
                <option value="{{ $category->id }}" {{ $product->category_id == $category->id ? 'selected' : '' }}>{{ $category->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="mb-3" id="prod-name">
        <label class="form-label">Nombre</label>
        <input type="text" name="name" class="form-control" value="{{ $product->name }}" required>
    </div>
    <div class="mb-3" id="prod-sku">
        <label class="form-label">Código / SKU interno (opcional)</label>
        <input type="text" name="sku" class="form-control" value="{{ old('sku', $product->sku) }}" placeholder="Ej: HNY-0248, HMB-CASA">
        <div class="form-text">Código interno o de proveedor para inventario y catálogos. El código de barras (EAN/UPC) va en la sección Barcodes de abajo.</div>
    </div>
    <div class="mb-3" id="prod-description">
        <label class="form-label">Descripción</label>
        <textarea name="description" class="form-control">{{ $product->description }}</textarea>
    </div>
    <div class="mb-3" id="prod-description-zh">
        <label class="form-label">Descripción en chino simplificado (editable, se traduce automáticamente si se deja vacío)</label>
        <textarea name="description_zh" class="form-control">{{ $product->description_zh }}</textarea>
    </div>
    <div class="border rounded p-3 mb-3" id="prod-location">
        <h5 class="mb-3">Ubicación logística</h5>
        <div class="row g-3">
            <div class="col-md-6" id="prod-warehouse">
                <label class="form-label">Almacén / Bodega</label>
                <select name="warehouse_id" id="warehouse_id" class="form-select">
                    <option value="" {{ $product->warehouse_id ? '' : 'selected' }}>Sin asignar</option>
                    @foreach($warehouses as $warehouse)
                        <option value="{{ $warehouse->id }}" {{ $product->warehouse_id == $warehouse->id ? 'selected' : '' }}>{{ $warehouse->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6" id="prod-location-select">
                <label class="form-label">Ubicación</label>
                <select name="location_id" id="location_id" class="form-select">
                    <option value="" {{ $product->location_id ? '' : 'selected' }}>Sin asignar</option>
                    @foreach($locations as $location)
                        <option value="{{ $location->id }}" data-warehouse="{{ $location->warehouse_id }}" data-aisle="{{ $location->aisle }}" data-shelf="{{ $location->shelf }}" data-rack="{{ $location->rack }}" data-bin="{{ $location->bin }}" data-section="{{ $location->section }}" {{ $product->location_id == $location->id ? 'selected' : '' }}>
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
        <div class="form-text">Opcional. Si subes una imagen, se agregará a la galería y se marcará como principal.</div>
    </div>
    <div class="mb-3" id="prod-gallery">
        <label class="form-label">Imágenes adicionales (galería)</label>
        <input type="file" name="images[]" class="form-control" accept="image/*" multiple>
        <div class="form-text">Puedes seleccionar varias imágenes. JPG, PNG o WEBP, máximo 5 MB cada una.</div>
    </div>

    @if($product->images->count() > 0)
        <div class="mb-3 border rounded p-3">
            <label class="form-label d-block">Galería actual</label>
            <div class="row g-3">
                @foreach($product->images as $image)
                    <div class="col-md-3 col-sm-4">
                        <div class="card h-100">
                            <img src="{{ asset('storage/' . $image->path) }}" class="card-img-top" style="height: 120px; object-fit: cover;" alt="">
                            <div class="card-body p-2">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="main_image_id" id="main_{{ $image->id }}" value="{{ $image->id }}" {{ $image->is_main ? 'checked' : '' }}>
                                    <label class="form-check-label" for="main_{{ $image->id }}">Principal</label>
                                </div>
                                <div class="form-check mt-1">
                                    <input class="form-check-input" type="checkbox" name="delete_images[]" id="delete_{{ $image->id }}" value="{{ $image->id }}">
                                    <label class="form-check-label text-danger" for="delete_{{ $image->id }}">Eliminar</label>
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
    <div class="border rounded p-3 mb-3" id="prod-pricing">
        <h5 class="mb-3">Precio &amp; Impuestos</h5>
        <div class="row g-3">
            <div class="col-md-4" id="prod-cost">
                <label class="form-label">Costo ($)</label>
                <input type="number" step="0.000001" min="0" name="cost" id="cost" class="form-control" value="{{ old('cost', $product->cost) }}">
            </div>
            <div class="col-md-4" id="prod-margin">
                <label class="form-label">Margen de ganancia (%)</label>
                <input type="number" step="0.01" min="0" name="markup_percent" id="markup_percent" class="form-control" value="{{ old('markup_percent', $product->markup_percent) }}">
            </div>
            <div class="col-md-4" id="prod-price">
                <label class="form-label">Precio de venta ($)</label>
                <input type="number" step="0.01" min="0" name="price" id="price" class="form-control" value="{{ old('price', $product->price) }}" required>
            </div>
        </div>
        <div class="form-check mt-3" id="prod-tax">
            <input class="form-check-input" type="checkbox" name="is_tax_inclusive" id="is_tax_inclusive" {{ old('is_tax_inclusive', $product->is_tax_inclusive) ? 'checked' : '' }}>
            <label class="form-check-label" for="is_tax_inclusive">Precio incluye impuesto</label>
        </div>
        <div class="form-check mt-2" id="prod-service">
            <input class="form-check-input" type="checkbox" name="is_service" id="is_service" {{ old('is_service', $product->is_service) ? 'checked' : '' }}>
            <label class="form-check-label" for="is_service">Servicio (no usa stock)</label>
        </div>
        <div class="form-check mt-2" id="prod-price-change">
            <input class="form-check-input" type="checkbox" name="is_price_change_allowed" id="is_price_change_allowed" {{ old('is_price_change_allowed', $product->is_price_change_allowed) ? 'checked' : '' }}>
            <label class="form-check-label" for="is_price_change_allowed">Cambio de precio permitido</label>
        </div>
        <div class="row g-2 mt-2 align-items-end" id="prod-warranty">
            <div class="col-sm-5 col-md-4">
                <label class="form-label" for="warranty_months">Garantía (meses)</label>
                <input type="number" min="0" max="120" step="1" name="warranty_months" id="warranty_months" class="form-control" value="{{ old('warranty_months', $product->warranty_months) }}" placeholder="Usa la de la categoría">
                <div class="form-text">Vacío: la de la categoría. 0: sin garantía.</div>
            </div>
            <div class="col-sm-7 col-md-8">
                <div class="form-check mb-4">
                    <input class="form-check-input" type="checkbox" name="requires_serial" id="requires_serial" value="1" {{ old('requires_serial', $product->requires_serial) ? 'checked' : '' }}>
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
                @php($rows = old('barcodes', ($product->barcodes ?? collect())->map(fn($b) => ['barcode' => $b->barcode, 'label' => $b->label, 'multiplier' => $b->multiplier])->values()->all()))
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
    @if($product->isVariant())
        <div class="alert alert-info">
            <i class="bi bi-info-circle"></i> Esta es una variante de <a href="{{ route('products.edit', $product->parent) }}">{{ $product->parent->name }}</a>.
        </div>
    @else
    {{-- Sección de variantes disponible para cualquier producto que no sea hijo --}}
    @php($hasVariantAttrs = $product->variantAttributes->count() > 0 || $product->isParent())
    <div class="border rounded p-3 mb-3" id="prod-variants">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="mb-0">Variantes (sub-productos)</h5>
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" id="has-variants-toggle" {{ $hasVariantAttrs ? 'checked' : '' }}>
                <label class="form-check-label" for="has-variants-toggle">Este producto tiene variantes</label>
            </div>
        </div>

        <div id="variants-section-content" style="{{ $hasVariantAttrs ? '' : 'display: none;' }}">
            {{-- Atributos definidos --}}
            <div class="mb-3">
                <label class="form-label fw-semibold">Atributos de variante</label>
                <div id="variant-attributes-container" class="mb-2">
                    @forelse($product->variantAttributes as $attr)
                        <div class="row g-2 variant-attribute-row mb-2" data-index="{{ $loop->index }}">
                            <div class="col-md-4">
                                <input type="text" name="variant_attributes[{{ $loop->index }}][name]" class="form-control form-control-sm" value="{{ $attr->attribute_name }}" placeholder="Atributo (ej: Color)">
                            </div>
                            <div class="col-md-6">
                                <input type="text" name="variant_attributes[{{ $loop->index }}][values]" class="form-control form-control-sm" value="{{ implode(', ', $attr->values) }}" placeholder="Valores separados por coma">
                            </div>
                            <div class="col-md-2">
                                <button type="button" class="btn btn-sm btn-outline-danger w-100 remove-variant-attr">Quitar</button>
                            </div>
                        </div>
                    @empty
                        <div class="row g-2 variant-attribute-row mb-2" data-index="0">
                            <div class="col-md-4">
                                <input type="text" name="variant_attributes[0][name]" class="form-control form-control-sm" placeholder="Atributo (ej: Color)">
                            </div>
                            <div class="col-md-6">
                                <input type="text" name="variant_attributes[0][values]" class="form-control form-control-sm" placeholder="Valores separados por coma">
                            </div>
                            <div class="col-md-2">
                                <button type="button" class="btn btn-sm btn-outline-danger w-100 remove-variant-attr">Quitar</button>
                            </div>
                        </div>
                    @endforelse
                </div>
                <button type="button" class="btn btn-sm btn-outline-secondary" id="add-variant-attribute">+ Agregar atributo</button>
            </div>

            {{-- Variantes existentes (editables inline) --}}
            <div class="table-responsive mb-3">
                <table class="table table-sm mb-0" id="variants-table">
                    <thead>
                        <tr>
                            <th>Variante</th>
                            <th style="width: 150px;">SKU</th>
                            <th style="width: 110px;">Precio</th>
                            <th style="width: 90px;">Stock</th>
                            <th style="width: 50px;"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($product->variants as $variant)
                            <tr data-variant-id="{{ $variant->id }}">
                                <td>
                                    @foreach($variant->variant_attributes ?? [] as $attr => $val)
                                        <span class="badge bg-secondary me-1">{{ $attr }}: {{ $val }}</span>
                                    @endforeach
                                    <input type="hidden" name="update_variants[{{ $variant->id }}][variant_attributes]" value='{{ json_encode($variant->variant_attributes) }}'>
                                </td>
                                <td><input type="text" name="update_variants[{{ $variant->id }}][sku]" class="form-control form-control-sm" value="{{ $variant->sku }}"></td>
                                <td><input type="number" step="0.01" min="0" name="update_variants[{{ $variant->id }}][price]" class="form-control form-control-sm" value="{{ number_format($variant->price, 2, '.', '') }}"></td>
                                <td><input type="number" min="0" step="any" name="update_variants[{{ $variant->id }}][stock_quantity]" class="form-control form-control-sm" value="{{ (float) $variant->stock_quantity }}"><input type="hidden" name="update_variants[{{ $variant->id }}][stock_quantity_original]" value="{{ (float) $variant->stock_quantity }}"></td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-outline-danger delete-variant" data-id="{{ $variant->id }}" title="Eliminar variante">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Agregar nueva variante --}}
            <div class="border rounded p-3 bg-light" id="add-variant-box">
                <h6 class="mb-2">Agregar nueva variante</h6>
                <div class="row g-2 align-items-end" id="new-variant-row">
                    <div class="col-md-3">
                        <label class="form-label small">Atributos</label>
                        <div id="new-variant-attrs">
                            @foreach($product->variantAttributes as $attr)
                                <select class="form-select form-select-sm mb-1 new-variant-attr" data-attr-name="{{ $attr->attribute_name }}">
                                    <option value="">{{ $attr->attribute_name }}...</option>
                                    @foreach($attr->values as $val)
                                        <option value="{{ $val }}">{{ $val }}</option>
                                    @endforeach
                                </select>
                            @endforeach
                        </div>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small">SKU</label>
                        <input type="text" id="new-variant-sku" class="form-control form-control-sm" placeholder="SKU">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small">Precio</label>
                        <input type="number" step="0.01" min="0" id="new-variant-price" class="form-control form-control-sm" value="{{ number_format($product->price, 2, '.', '') }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small">Stock</label>
                        <input type="number" min="0" id="new-variant-stock" class="form-control form-control-sm" value="0">
                    </div>
                    <div class="col-md-3">
                        <button type="button" class="btn btn-sm btn-primary" id="btn-add-variant">
                            <i class="bi bi-plus-lg"></i> Agregar variante
                        </button>
                    </div>
                </div>
            </div>
        </div>

        {{-- Hidden inputs para nuevas variantes --}}
        <div id="new-variants-hidden"></div>
    </div>
    @endif

    <div class="border rounded p-3 mb-3" id="prod-inventory">
        <h5 class="mb-3">Inventario y tipo de producto</h5>
        <div class="row">
            <div class="col-md-6" id="prod-type-checks">
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" name="is_stock_tracked" id="is_stock_tracked" {{ $product->is_stock_tracked ? 'checked' : '' }}>
                    <label class="form-check-label" for="is_stock_tracked">Controla inventario</label>
                </div>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" name="is_prepared" id="is_prepared" {{ $product->is_prepared ? 'checked' : '' }}>
                    <label class="form-check-label" for="is_prepared">Es producto preparado (tiene receta)</label>
                </div>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" name="is_raw_material" id="is_raw_material" {{ $product->is_raw_material ? 'checked' : '' }}>
                    <label class="form-check-label" for="is_raw_material">Es insumo / materia prima (no se vende directo)</label>
                </div>
            </div>
            <div class="col-md-6" id="prod-units">
                <div class="mb-2">
                    <label class="form-label" for="default_unit">Unidad por defecto</label>
                    <select name="default_unit" id="default_unit" class="form-select">
                        <option value="" {{ $product->default_unit ? '' : 'selected' }}>Sin unidad específica</option>
                        <option value="unidad" {{ $product->default_unit === 'unidad' ? 'selected' : '' }}>Unidad</option>
                        <option value="kg" {{ $product->default_unit === 'kg' ? 'selected' : '' }}>Kilogramo (kg)</option>
                        <option value="g" {{ $product->default_unit === 'g' ? 'selected' : '' }}>Gramo (g)</option>
                        <option value="l" {{ $product->default_unit === 'l' ? 'selected' : '' }}>Litro (l)</option>
                        <option value="ml" {{ $product->default_unit === 'ml' ? 'selected' : '' }}>Mililitro (ml)</option>
                    </select>
                </div>
                @if($product->is_prepared)
                    <div class="mt-3">
                        <a href="{{ route('products.recipe.edit', $product) }}" class="btn btn-sm btn-outline-light">
                            Definir / editar receta
                        </a>
                    </div>
                @endif
            </div>
        </div>
    </div>
    <div class="form-check mb-2" id="prod-active">
        <input class="form-check-input" type="checkbox" name="is_active" id="is_active" {{ $product->is_active ? 'checked' : '' }}>
        <label class="form-check-label" for="is_active">Activo (disponible en TPV)</label>
    </div>
    <div class="form-check mb-3" id="prod-catalog">
        <input class="form-check-input" type="checkbox" name="show_in_catalog" id="show_in_catalog" value="1" {{ ($product->show_in_catalog ?? true) ? 'checked' : '' }}>
        <label class="form-check-label" for="show_in_catalog">Visible en catálogo público, pedidos en línea y WhatsApp Business</label>
    </div>
    <button type="submit" class="btn btn-primary">Actualizar</button>
    @include('products._location_warning')
    <a href="{{ route('products.index') }}" class="btn btn-secondary">Cancelar</a>
    <a href="{{ route('products.label', $product) }}" target="_blank" class="btn btn-outline-info">Imprimir etiqueta</a>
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
            costInput.addEventListener('change', recalcPriceFromCostAndMargin);
            marginInput.addEventListener('change', recalcPriceFromCostAndMargin);
            priceInput.addEventListener('change', recalcMarginFromCostAndPrice);
        }

        // Toggle de sección de variantes
        const hasVariantsToggle = document.getElementById('has-variants-toggle');
        const variantsSectionContent = document.getElementById('variants-section-content');
        if (hasVariantsToggle && variantsSectionContent) {
            hasVariantsToggle.addEventListener('change', function() {
                variantsSectionContent.style.display = hasVariantsToggle.checked ? 'block' : 'none';
            });
        }

        // Variantes - atributos dinámicos
        const variantAttrsContainer = document.getElementById('variant-attributes-container');
        const addVariantAttrBtn = document.getElementById('add-variant-attribute');

        function renumberVariantAttrs() {
            if (!variantAttrsContainer) return;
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
                        <input type="text" name="variant_attributes[${idx}][values]" class="form-control form-control-sm" placeholder="Valores separados por coma">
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

        // Agregar nueva variante inline
        const btnAddVariant = document.getElementById('btn-add-variant');
        const newVariantsHidden = document.getElementById('new-variants-hidden');
        const variantsTableBody = document.querySelector('#variants-table tbody');
        let newVariantIndex = 0;

        if (btnAddVariant) {
            btnAddVariant.addEventListener('click', function() {
                const attrSelects = document.querySelectorAll('.new-variant-attr');
                const attrs = {};
                const labels = [];
                attrSelects.forEach(sel => {
                    if (sel.value) {
                        attrs[sel.dataset.attrName] = sel.value;
                        labels.push(sel.value);
                    }
                });

                if (Object.keys(attrs).length === 0) {
                    alert('Selecciona al menos un valor de atributo.');
                    return;
                }

                const sku = document.getElementById('new-variant-sku').value.trim();
                const price = parseFloat(document.getElementById('new-variant-price').value) || 0;
                const stock = parseInt(document.getElementById('new-variant-stock').value) || 0;

                // Hidden inputs
                const prefix = `new_variants[${newVariantIndex}]`;
                const hiddenDiv = document.createElement('div');
                hiddenDiv.innerHTML = `
                    <input type="hidden" name="${prefix}[variant_attributes]" value='${JSON.stringify(attrs)}'>
                    <input type="hidden" name="${prefix}[sku]" value="${sku}">
                    <input type="hidden" name="${prefix}[price]" value="${price}">
                    <input type="hidden" name="${prefix}[stock_quantity]" value="${stock}">
                `;
                newVariantsHidden.appendChild(hiddenDiv);

                // Visual row
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td>
                        ${labels.map(l => `<span class="badge bg-secondary me-1">${l}</span>`).join('')}
                    </td>
                    <td>${sku || '-'}</td>
                    <td>$ ${price.toFixed(2)}</td>
                    <td>${stock}</td>
                    <td class="text-center">
                        <button type="button" class="btn btn-sm btn-outline-danger remove-new-variant" data-index="${newVariantIndex}">
                            <i class="bi bi-trash"></i>
                        </button>
                    </td>
                `;
                variantsTableBody.appendChild(tr);

                newVariantIndex++;

                // Reset inputs
                document.getElementById('new-variant-sku').value = '';
                document.getElementById('new-variant-price').value = document.getElementById('new-variant-price').defaultValue;
                document.getElementById('new-variant-stock').value = '0';
                attrSelects.forEach(sel => sel.value = '');
            });
        }

        // Eliminar nueva variante (no guardada)
        if (variantsTableBody) {
            variantsTableBody.addEventListener('click', function(e) {
                const btn = e.target.closest('.remove-new-variant');
                if (btn) {
                    const idx = btn.dataset.index;
                    const hidden = newVariantsHidden.querySelector(`input[name^="new_variants[${idx}]"]`);
                    if (hidden) hidden.closest('div').remove();
                    btn.closest('tr').remove();
                    return;
                }

                // Eliminar variante existente
                const delBtn = e.target.closest('.delete-variant');
                if (delBtn) {
                    if (!confirm('¿Eliminar esta variante?')) return;
                    const variantId = delBtn.dataset.id;
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'delete_variants[]';
                    input.value = variantId;
                    newVariantsHidden.appendChild(input);
                    delBtn.closest('tr').remove();
                }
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
                    { element: '#prod-category', intro: 'Selecciona la categoría del producto.' },
                    { element: '#prod-name', intro: 'Nombre del producto como lo verán en el catálogo y el TPV.' },
                    { element: '#prod-sku', intro: 'Código interno o SKU. Es opcional pero útil para reportes y etiquetas.' },
                    { element: '#prod-description', intro: 'Descripción del producto. Se traducirá automáticamente al chino si dejas vacío el campo de abajo.' },
                    { element: '#prod-description-zh', intro: 'Descripción en chino. Si la dejas vacía, se genera automáticamente desde la descripción principal.' },
                    { element: '#prod-location', intro: 'Aquí asignas el depósito y la ubicación exacta del producto. La ubicación se filtra según el depósito seleccionado.' },
                    { element: '#prod-image', intro: 'Opcional: sube o reemplaza la imagen del producto para el catálogo público.' },
                    { element: '#prod-pricing', intro: 'Define costo, margen y precio de venta. Si pones costo y margen, el precio se calcula automáticamente.' },
                    { element: '#prod-barcodes', intro: 'Agrega o edita códigos de barras para escanear en el TPV. El multiplicador sirve para empaques.' },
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
