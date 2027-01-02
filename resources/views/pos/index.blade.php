@extends('layout')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <h1 class="h4 mb-0 fw-bold">TPV / Punto de venta</h1>
        @if($activeShift)
            <span class="badge bg-success">
                <i class="bi bi-check-circle me-1"></i>{{ $activeShift->salesLocation?->name ?? 'Turno abierto' }}
            </span>
        @else
            <span class="badge bg-danger">Sin turno abierto</span>
        @endif
    </div>
    <div class="d-flex align-items-center gap-2">
        @if($activeShift)
            <a href="{{ route('cash-shifts.index') }}" class="btn btn-sm btn-outline-secondary" title="Ver resumen del turno y cerrar caja">
                <i class="bi bi-cash-coin me-1"></i>Caja / Cerrar turno
            </a>
        @endif
        <button type="button" class="btn btn-sm btn-outline-primary" onclick="startPosTour()">
            <i class="bi bi-question-circle"></i> Tour
        </button>
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success py-2">{{ session('success') }}</div>
@endif

@if(session('error'))
    <div class="alert alert-danger py-2">{{ session('error') }}</div>
@endif

@if($errors->any())
    <div class="alert alert-danger py-2">
        <ul class="mb-0">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

@if($activeShift && !$shopWarehouseId)
    <div class="alert alert-warning py-2">
        Este negocio no tiene depósito asignado: el TPV vende de todos los depósitos.
        Asígnale el suyo en
        @if(auth()->user()?->hasRole('admin'))
            <a href="{{ route('sales-locations.index') }}" class="alert-link">Ubicaciones de venta</a>.
        @else
            <strong>Ubicaciones de venta</strong>.
        @endif
    </div>
@endif

@if(!$activeShift)
<div class="card mb-4">
    <div class="card-body">
        <h5 class="card-title mb-3">Abrir turno de caja</h5>
        @if($salesLocations->isEmpty())
            <div class="alert alert-warning mb-3">
                No hay ubicaciones de venta configuradas.
                <a href="{{ route('sales-locations.create') }}">Crea una ubicación</a> para poder abrir el turno.
            </div>
        @endif
        <form action="{{ route('cash-shifts.open') }}" method="POST" class="row g-3">
            @csrf
            <div class="col-md-4">
                <label class="form-label">Ubicación de venta</label>
                <select name="sales_location_id" class="form-select" required @if($salesLocations->isEmpty()) disabled @endif>
                    <option value="">Seleccione...</option>
                    @php
                        $selectedSalesLocationId = old('sales_location_id', $salesLocations->count() === 1 ? $salesLocations->first()->id : null);
                    @endphp
                    @foreach($salesLocations as $location)
                        <option value="{{ $location->id }}" @selected($selectedSalesLocationId == $location->id)>{{ $location->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Monto inicial en caja ($)</label>
                <input type="number" step="0.01" min="0" name="opening_amount" class="form-control" value="{{ old('opening_amount', '0') }}" required @if($salesLocations->isEmpty()) disabled @endif>
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <button type="submit" class="btn btn-primary w-100" @if($salesLocations->isEmpty()) disabled @endif>Abrir caja</button>
            </div>
        </form>
    </div>
</div>
@endif

@if($activeShift)
@php
    $hasCategories = $categoryItems->isNotEmpty();
    $canChooseDocument = auth()->user()?->hasAnyRole(['admin', 'supervisor']) ?? false;
    $bsRate = (float) (\App\Services\ExchangeRateService::getRateForDate(now()) ?: 0);
@endphp
<style>
    .pos-cat-tiles {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(175px, 1fr));
        gap: 0.55rem;
        max-height: 62vh;
        overflow-y: auto;
        padding: 0.15rem;
    }
    .pos-cat-tile {
        display: flex;
        align-items: center;
        gap: 0.6rem;
        padding: 0.65rem 0.75rem;
        border-radius: 0.75rem;
        border: 1px solid rgba(148, 163, 184, 0.35);
        background: rgba(148, 163, 184, 0.10);
        color: inherit;
        text-align: left;
        cursor: pointer;
        transition: background-color 0.15s ease, border-color 0.15s ease, transform 0.1s ease;
    }
    .pos-cat-tile:hover {
        background: rgba(13, 110, 253, 0.14);
        border-color: rgba(13, 110, 253, 0.55);
        transform: translateY(-1px);
    }
    .pos-cat-tile-icon {
        width: 38px;
        height: 38px;
        border-radius: 0.55rem;
        object-fit: cover;
        flex-shrink: 0;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: rgba(148, 163, 184, 0.22);
    }
    .pos-cat-tile-name {
        font-weight: 600;
        font-size: 0.88rem;
        line-height: 1.2;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }
    .pos-cat-tile-count {
        font-size: 0.74rem;
        opacity: 0.72;
    }
    .pos-group-pill {
        border: 1px solid rgba(148, 163, 184, 0.4);
        background: rgba(148, 163, 184, 0.12);
        color: inherit;
        border-radius: 999px;
        padding: 0.2rem 0.7rem;
        font-size: 0.8rem;
        cursor: pointer;
    }
    .pos-group-pill.active {
        background: #0d6efd;
        border-color: #0d6efd;
        color: #ffffff;
        font-weight: 600;
    }
    .pos-product-list-scroll {
        max-height: 62vh;
        overflow-y: auto;
    }
</style>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card h-100" id="posProductsCard">
            <div class="card-header py-2 d-flex justify-content-between align-items-center">
                <div class="d-flex align-items-center gap-2">
                    <span class="fw-semibold">Catálogo</span>
                    @if($hasCategories)
                        <div class="btn-group btn-group-sm" role="group" aria-label="Modo de vista">
                            <button type="button" class="btn btn-primary" id="pos-mode-categories">
                                <i class="bi bi-grid-fill me-1"></i>Categorías ({{ $categoryItems->count() }})
                            </button>
                            <button type="button" class="btn btn-outline-secondary" id="pos-mode-all">
                                Todos ({{ $products->count() }})
                            </button>
                        </div>
                    @endif
                </div>
                <span class="badge text-bg-secondary" id="pos-products-count">{{ $products->count() }}</span>
            </div>

            <div class="card-body py-2">
                <div class="input-group input-group-sm mb-2">
                    <span class="input-group-text"><i class="bi bi-upc-scan"></i></span>
                    <input type="search" id="product-search" class="form-control" placeholder="Buscar producto o escanear SKU / barcode (Enter agrega)..." autocomplete="off">
                </div>
                <div id="pos-scan-feedback" class="small text-success fw-medium d-none mb-2" role="status" aria-live="polite"></div>

                @if($hasCategories)
                    {{-- Nivel 1: Cuadrícula visual de categorías (estilo App de Restaurante) --}}
                    <div id="pos-categories-view">
                        @if(count($categoryGroups) >= 2)
                            <div class="d-flex flex-wrap gap-1 mb-2" id="pos-group-pills">
                                <button type="button" class="pos-group-pill active" data-group="">Todas ({{ $categoryItems->count() }})</button>
                                @foreach($categoryGroups as $groupName => $groupCount)
                                    <button type="button" class="pos-group-pill" data-group="{{ $groupName }}">{{ $groupName }} ({{ $groupCount }})</button>
                                @endforeach
                            </div>
                        @elseif(count($categoryGroups) === 1)
                            <div class="small text-body-secondary mb-2">
                                <i class="bi bi-folder2-open me-1"></i>{{ array_key_first($categoryGroups) }}
                            </div>
                        @endif

                        <div class="pos-cat-tiles" id="pos-categories" role="list" aria-label="Categorías de productos">
                            @foreach($categoryItems as $cat)
                                <button type="button" class="pos-cat-tile"
                                        data-category-id="{{ $cat['id'] }}"
                                        data-category-name="{{ $cat['name'] }}"
                                        data-category-short="{{ $cat['short_name'] }}"
                                        data-category-group="{{ $cat['group'] }}"
                                        title="{{ $cat['name'] }}">
                                    @if($cat['image_path'])
                                        <img src="{{ asset('storage/' . $cat['image_path']) }}" alt="" class="pos-cat-tile-icon">
                                    @else
                                        <span class="pos-cat-tile-icon">
                                            <i class="bi bi-tag-fill text-primary"></i>
                                        </span>
                                    @endif
                                    <span class="flex-grow-1 min-w-0">
                                        <span class="pos-cat-tile-name">{{ $cat['short_name'] }}</span>
                                        <span class="pos-cat-tile-count">{{ $cat['count'] }} {{ $cat['count'] === 1 ? 'producto' : 'productos' }}</span>
                                    </span>
                                </button>
                            @endforeach
                            @if($uncategorizedCount > 0)
                                <button type="button" class="pos-cat-tile"
                                        data-category-id="none"
                                        data-category-name="Sin categoría"
                                        data-category-short="Sin categoría"
                                        data-category-group="">
                                    <span class="pos-cat-tile-icon"><i class="bi bi-box text-secondary"></i></span>
                                    <span class="flex-grow-1 min-w-0">
                                        <span class="pos-cat-tile-name">Sin categoría</span>
                                        <span class="pos-cat-tile-count">{{ $uncategorizedCount }} {{ $uncategorizedCount === 1 ? 'producto' : 'productos' }}</span>
                                    </span>
                                </button>
                            @endif
                        </div>
                    </div>
                @endif

                {{-- Nivel 2: Lista de productos (al entrar a una categoría, buscar o elegir "Todos") --}}
                <div id="pos-products-view" class="{{ $hasCategories ? 'd-none' : '' }}">
                    @if($hasCategories)
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-2 pb-2 border-bottom">
                            <div class="d-flex align-items-center gap-2 min-w-0">
                                <button type="button" class="btn btn-sm btn-outline-primary flex-shrink-0" id="pos-back-to-categories">
                                    <i class="bi bi-arrow-left me-1"></i>Categorías
                                </button>
                                <strong class="text-truncate" id="pos-active-category-name">Todos los productos</strong>
                            </div>
                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none flex-shrink-0 d-none" id="pos-clear-category">Ver todos</button>
                        </div>
                    @endif

                    <div class="pos-product-list-scroll">
                        <div class="list-group" id="product-list">
                            @foreach($products as $product)
                                @php
                                    $displayName = $product->name;
                                    $variantLabels = [];
                                    if ($product->isVariant() && $product->variant_attributes) {
                                        foreach ($product->variant_attributes as $attr => $val) {
                                            $variantLabels[] = $val;
                                        }
                                        if (count($variantLabels)) {
                                            $displayName = $product->name . ' (' . implode(', ', $variantLabels) . ')';
                                        }
                                    }
                                    $effectiveCategory = $product->category ?? $product->parent?->category;
                                    $searchHaystack = mb_strtolower(trim(implode(' ', array_filter([
                                        $displayName,
                                        $effectiveCategory?->name,
                                        $product->sku,
                                        $product->barcodes->pluck('barcode')->implode(' '),
                                    ]))));
                                    $stockLocations = $product->stockItems
                                        ->filter(fn($si) => (float) $si->quantity > 0 && (!$shopWarehouseId || $si->warehouse_id == $shopWarehouseId))
                                        ->values();
                                    $stockData = $stockLocations->map(fn($si) => [
                                        'warehouse_id' => $si->warehouse_id,
                                        'warehouse_name' => $si->warehouse?->name ?? 'Sin depósito',
                                        'location_id' => $si->location_id,
                                        'location_name' => $si->location?->name ?? 'Sin ubicación',
                                        'quantity' => (float) $si->quantity,
                                    ])->toJson();
                                    $barcodesData = json_encode(
                                        $product->barcodes->map(fn($b) => [
                                            'barcode' => (string) $b->barcode,
                                            'label' => $b->label,
                                            'multiplier' => (float) ($b->multiplier ?: 1),
                                        ])->values()->all(),
                                        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
                                    );
                                @endphp
                                <div class="list-group-item product-item-wrapper p-2"
                                     data-category-id="{{ $effectiveCategory?->id ?? 'none' }}"
                                     data-search="{{ $searchHaystack }}">
                                    <div class="d-flex align-items-center gap-2">
                                        <button type="button" class="btn btn-link p-0 product-info-btn flex-shrink-0"
                                                data-id="{{ $product->id }}"
                                                data-name="{{ $displayName }}"
                                                data-description="{{ $product->description }}"
                                                data-price="{{ $product->price }}"
                                                data-image="{{ $product->mainImage ? asset('storage/' . $product->mainImage->path) : '' }}"
                                                data-images="{{ $product->images->map(fn($img) => asset('storage/' . $img->path))->toJson() }}"
                                                data-barcode="{{ $product->barcodes->first()?->barcode }}"
                                                data-url="{{ route('catalog.show', $product) }}"
                                                title="Ver información y QR">
                                            @if($product->mainImage)
                                                <img src="{{ asset('storage/' . $product->mainImage->path) }}" alt="" class="rounded" style="width: 52px; height: 52px; object-fit: cover;">
                                            @else
                                                <div class="rounded bg-secondary-subtle d-flex align-items-center justify-content-center" style="width: 52px; height: 52px;">
                                                    <i class="bi bi-image text-secondary fs-5"></i>
                                                </div>
                                            @endif
                                        </button>
                                        <button type="button" class="list-group-item list-group-item-action border-0 py-1 px-2 product-add-btn flex-grow-1"
                                                data-id="{{ $product->id }}"
                                                data-name="{{ $displayName }}"
                                                data-sku="{{ $product->sku ?? '' }}"
                                                data-barcodes='{{ $barcodesData }}'
                                                data-price="{{ $product->price }}"
                                                data-price-editable="{{ ($canChangePrice || $product->is_price_change_allowed) ? '1' : '0' }}"
                                                data-tax-rate="{{ (float) ($product->tax_rate ?? 0) }}"
                                                data-requires-serial="{{ $product->requires_serial ? '1' : '0' }}"
                                                data-stock-locations='{{ $stockData }}'>
                                            <div class="d-flex justify-content-between align-items-start gap-2">
                                                <span class="fw-medium">{{ $displayName }}</span>
                                                <span class="text-nowrap fw-semibold text-success">$ {{ number_format($product->price, 2) }}</span>
                                            </div>
                                            <div class="d-flex flex-wrap align-items-center gap-2 small mt-1">
                                                @if($effectiveCategory)
                                                    <span class="text-body-secondary pos-product-cat-label">{{ $effectiveCategory->name }}</span>
                                                @endif
                                                @if($stockLocations->count() === 1)
                                                    @php
                                                        $qtyFormatted = rtrim(rtrim(number_format((float) $stockLocations->first()->quantity, 2), '0'), '.');
                                                    @endphp
                                                    <span class="text-info"><i class="bi bi-box-seam me-1"></i>{{ $qtyFormatted }} disp.</span>
                                                @elseif($stockLocations->count() > 1)
                                                    <span class="text-info">
                                                        <i class="bi bi-geo-alt"></i>
                                                        @foreach($stockLocations as $si)
                                                            {{ $si->location?->name ?? $si->warehouse?->name ?? 'Depósito' }}: {{ rtrim(rtrim(number_format((float) $si->quantity, 2), '0'), '.') }}{{ $loop->last ? '' : ' | ' }}
                                                        @endforeach
                                                    </span>
                                                @elseif(!$product->is_prepared && ($product->is_stock_tracked || $product->stockItems->isNotEmpty()))
                                                    <span class="text-danger">Sin stock en este depósito</span>
                                                @endif
                                            </div>
                                        </button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <div id="pos-no-products" class="d-none text-center text-body-secondary py-4 small">
                            <div id="pos-no-products-text">No se encontraron productos.</div>
                            <button type="button" class="btn btn-sm btn-outline-primary mt-2 d-none" id="pos-search-all-categories">
                                Buscar en todas las categorías
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <form action="{{ route('pos.store') }}" method="POST" id="pos-form">
            @csrf
            <div class="card" id="posCartCard">
                <div class="card-header py-2 fw-semibold">Venta actual</div>
                <div class="card-body py-2">
                    <div class="mb-2" id="posCustomer">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text" title="Cliente"><i class="bi bi-person"></i></span>
                            <select name="customer_party_id" class="form-select" id="customer-select" aria-label="Cliente">
                                <option value="">-- Cliente contado --</option>
                                @foreach($customers as $customer)
                                    <option value="{{ $customer->id }}" @selected(old('customer_party_id') == $customer->id) data-rif="{{ $customer->document_number }}" data-name="{{ $customer->name }}">
                                        {{ $customer->name }} — {{ $customer->document_number }}
                                    </option>
                                @endforeach
                            </select>
                            <a href="{{ route('parties.create') }}?type=customer&redirect=pos" class="btn btn-outline-secondary" target="_blank" title="Registrar nuevo cliente">+</a>
                        </div>
                        <input type="hidden" name="customer_name" id="customer-name-input">
                        <div class="form-text small d-none" id="customer-rif-text"></div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-2" id="cart-table">
                            <thead>
                                <tr>
                                    <th>Producto</th>
                                    <th style="width: 78px;">Cant.</th>
                                    <th style="width: 92px;">Precio</th>
                                    <th style="width: 82px;" class="text-end">Total</th>
                                    <th style="width: 34px;"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr id="empty-row">
                                    <td colspan="5" class="text-center text-body-secondary py-3">Toca un producto para agregarlo</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="d-flex justify-content-between align-items-baseline border-top pt-2">
                        <span class="fs-5 fw-bold">Total:</span>
                        <div class="text-end">
                            <div class="fs-4 fw-bold" id="cart-total">$ 0.00</div>
                            @if($bsRate > 0)
                                <div class="small text-body-secondary" id="cart-total-bs">Ref. Bs 0,00</div>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="card-footer" id="posPayment">
                    @if($canChooseDocument)
                        <div class="mb-2">
                            <label class="form-label small mb-1" for="document-kind">Documento</label>
                            <select name="document_kind" class="form-select form-select-sm" id="document-kind">
                                <option value="factura" @selected(old('document_kind', 'factura') === 'factura')>Factura</option>
                                <option value="nota_entrega" @selected(old('document_kind') === 'nota_entrega')>Nota de entrega (sin factura)</option>
                            </select>
                        </div>
                    @else
                        <input type="hidden" name="document_kind" id="document-kind" value="factura">
                    @endif

                    <div class="row g-2 payment-row">
                        <div class="col-sm-6">
                            <label class="form-label small mb-1">Método de pago</label>
                            <select name="payments[0][method]" class="form-select form-select-sm payment-method" required>
                                <option value="cash">Efectivo ($)</option>
                                <option value="cash_bs">Efectivo Bs</option>
                                <option value="card">Punto de venta</option>
                                <option value="pagomovil">PagoMóvil</option>
                                <option value="transfer">Transferencia</option>
                                <option value="cashea">Cashea</option>
                                <option value="other">Otro</option>
                            </select>
                        </div>
                        <div class="col-sm-6 payment-amount-col">
                            <label class="form-label small mb-1">Monto a cobrar ($)</label>
                            <input type="number" step="0.01" min="0" name="payments[0][amount]" class="form-control form-control-sm payment-amount" required>
                        </div>
                        <div class="col-sm-6 d-none payment-amount-bs-col">
                            <label class="form-label small mb-1">Monto a cobrar (Bs)</label>
                            <input type="number" step="0.01" min="0" name="payments[0][amount_bs]" class="form-control form-control-sm payment-amount-bs">
                        </div>
                        <div class="col-sm-6 d-none cashea-percentage-wrapper">
                            <label class="form-label small mb-1">Inicial Cashea (%)</label>
                            <input type="number" step="0.01" min="0" max="100" name="payments[0][cashea_initial_percentage]" class="form-control form-control-sm cashea-initial-percentage" placeholder="Ej: 25">
                        </div>
                        <div class="col-12 d-none payment-reference-col">
                            <label class="form-label small mb-1">Referencia</label>
                            <input type="text" name="payments[0][reference]" class="form-control form-control-sm" placeholder="Número de operación">
                        </div>
                    </div>

                    <div id="extra-payments"></div>
                    <div class="d-flex justify-content-between align-items-center mt-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="add-payment-row">+ Pago mixto</button>
                        <div class="small" id="payments-remaining"></div>
                    </div>
                    <button type="submit" class="btn btn-success mt-2 w-100 fw-semibold">Finalizar venta</button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="locationSelectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Seleccionar ubicación</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">Elige desde qué depósito y ubicación se descontará el stock:</p>
                <div class="list-group" id="locationSelectList"></div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="productInfoModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="productInfoModalTitle">Producto</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center">
                <img id="productInfoModalImage" src="" alt="" class="img-fluid rounded mb-3" style="max-height: 220px; object-fit: cover;">
                <div id="productInfoModalGallery" class="d-flex justify-content-center gap-2 flex-wrap mb-3"></div>
                <p id="productInfoModalDescription" class="text-body-secondary"></p>
                <div class="mt-3">
                    <p class="small text-body-secondary mb-2">Escanea para ver la ficha del producto</p>
                    <div id="productInfoModalQr" class="d-inline-block"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
(function() {
    window.GEME_TOUR_STEPS = [
        { element: '#posProductsCard', intro: 'Toca una categoría para ver sus productos o usa el buscador directo.' },
        { element: '#product-search', intro: 'Busca al instante por nombre, SKU o código de barras.' },
        { element: '#posCustomer', intro: 'Opcionalmente selecciona un cliente con RIF; por defecto vende como cliente contado.' },
        { element: '#posCartCard', intro: 'Revisa los productos agregados y ajusta cantidades antes de cobrar.' },
        { element: '#posPayment', intro: 'Elige la forma de pago (puedes combinar varias con Pago mixto) y finaliza la venta.' }
    ];

    const cart = [];
    const tbody = document.querySelector('#cart-table tbody');
    const totalEl = document.getElementById('cart-total');
    const totalBsEl = document.getElementById('cart-total-bs');
    const emptyRow = document.getElementById('empty-row');
    const bsRate = @json((float) $bsRate);

    function lineTotal(item) {
        const subtotal = Math.round(item.qty * item.price * 100) / 100;
        return subtotal + Math.round(subtotal * item.taxRate) / 100;
    }

    function formatBs(amount) {
        return 'Ref. Bs ' + amount.toLocaleString('es-VE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function updateTotals() {
        const total = cart.reduce((sum, item) => sum + lineTotal(item), 0);
        totalEl.textContent = '$ ' + total.toFixed(2);
        if (totalBsEl && bsRate > 0) {
            totalBsEl.textContent = formatBs(total * bsRate);
        }
        updatePaymentsSummary();
    }

    function render() {
        tbody.innerHTML = '';
        if (cart.length === 0) {
            tbody.appendChild(emptyRow);
        } else {
            cart.forEach((item, idx) => {
                const locationLabel = item.warehouse_name && item.location_name
                    ? `<div class="small text-muted"><i class="bi bi-geo-alt"></i> ${item.warehouse_name}/${item.location_name}</div>`
                    : '';
                const serialBox = item.requiresSerial
                    ? `<textarea name="items[${idx}][serials]" class="form-control form-control-sm mt-1 serial-input" data-idx="${idx}" rows="${Math.max(1, Math.min(4, Math.ceil(item.qty) || 1))}" required placeholder="Serial/IMEI: uno por línea (${Math.ceil(item.qty) || 1})">${escapeHtml(item.serials || '')}</textarea>`
                    : '';
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td>${item.name}${locationLabel}${serialBox}</td>
                    <td><input type="number" step="0.001" min="0.001" name="items[${idx}][quantity]" class="form-control form-control-sm qty-input" value="${item.qty}" data-idx="${idx}" required></td>
                    <td><input type="number" step="0.01" min="0" name="items[${idx}][unit_price]" class="form-control form-control-sm price-input" value="${item.price.toFixed(2)}" data-idx="${idx}" required ${item.priceEditable ? '' : 'readonly tabindex="-1" title="Precio fijo"'}></td>
                    <td class="line-total text-end text-nowrap">${lineTotal(item).toFixed(2)}</td>
                    <td class="text-end">
                        <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1 remove-item" data-idx="${idx}" title="Quitar">&times;</button>
                    </td>
                    <input type="hidden" name="items[${idx}][product_id]" value="${item.id}">
                    <input type="hidden" name="items[${idx}][warehouse_id]" value="${item.warehouse_id ?? ''}">
                    <input type="hidden" name="items[${idx}][location_id]" value="${item.location_id ?? ''}">
                `;
                tbody.appendChild(tr);
            });
        }
        updateTotals();
    }

    function escapeHtml(text) {
        return String(text).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    function requiresSerial(id) {
        return document.querySelector(`.product-add-btn[data-id="${id}"]`)?.dataset.requiresSerial === '1';
    }

    function addProductToCart(id, name, price, warehouseId, warehouseName, locationId, locationName, priceEditable, taxRate, qtyToAdd = 1) {
        const qty = Number.isFinite(qtyToAdd) && qtyToAdd > 0 ? qtyToAdd : 1;
        const existing = cart.find(i => i.id === id && i.warehouse_id == warehouseId && i.location_id == locationId);
        if (existing) {
            existing.qty = Math.round((existing.qty + qty) * 1000) / 1000;
        } else {
            cart.push({ id, name, price, qty, warehouse_id: warehouseId, warehouse_name: warehouseName, location_id: locationId, location_name: locationName, priceEditable, taxRate, requiresSerial: requiresSerial(id), serials: '' });
        }
        render();
    }

    function openLocationModal(btn, qtyToAdd = 1) {
        const qty = Number.isFinite(qtyToAdd) && qtyToAdd > 0 ? qtyToAdd : 1;
        const stockLocations = JSON.parse(btn.dataset.stockLocations || '[]');
        const id = btn.dataset.id;
        const name = btn.dataset.name;
        const price = parseFloat(btn.dataset.price);
        const priceEditable = btn.dataset.priceEditable === '1';
        const taxRate = parseFloat(btn.dataset.taxRate) || 0;

        if (stockLocations.length === 0) {
            addProductToCart(id, name, price, null, null, null, null, priceEditable, taxRate, qty);
            return;
        }
        if (stockLocations.length === 1) {
            const loc = stockLocations[0];
            addProductToCart(id, name, price, loc.warehouse_id, loc.warehouse_name, loc.location_id, loc.location_name, priceEditable, taxRate, qty);
            return;
        }

        const list = document.getElementById('locationSelectList');
        list.innerHTML = '';
        stockLocations.forEach(loc => {
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'list-group-item list-group-item-action d-flex justify-content-between align-items-center';
            item.innerHTML = `<span><strong>${loc.warehouse_name}</strong> &mdash; ${loc.location_name}</span><span class="badge bg-primary">Stock: ${loc.quantity}</span>`;
            item.addEventListener('click', function() {
                addProductToCart(id, name, price, loc.warehouse_id, loc.warehouse_name, loc.location_id, loc.location_name, priceEditable, taxRate, qty);
                const modal = bootstrap.Modal.getInstance(document.getElementById('locationSelectModal'));
                modal.hide();
            });
            list.appendChild(item);
        });
        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('locationSelectModal'));
        modal.show();
    }

    const productInfoModal = document.getElementById('productInfoModal');
    const productInfoModalTitle = document.getElementById('productInfoModalTitle');
    const productInfoModalImage = document.getElementById('productInfoModalImage');
    const productInfoModalGallery = document.getElementById('productInfoModalGallery');
    const productInfoModalDescription = document.getElementById('productInfoModalDescription');
    const productInfoModalQr = document.getElementById('productInfoModalQr');

    document.querySelectorAll('.product-add-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            openLocationModal(this);
        });
    });

    document.querySelectorAll('.product-info-btn').forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            const name = this.dataset.name;
            const description = this.dataset.description || 'Sin descripción';
            const image = this.dataset.image;
            const images = JSON.parse(this.dataset.images || '[]');
            let url = this.dataset.url;
            if (this.dataset.barcode) {
                url = '{{ url('catalogo/barcode') }}/' + encodeURIComponent(this.dataset.barcode);
            }
            productInfoModalTitle.textContent = name;
            productInfoModalDescription.textContent = description;
            productInfoModalImage.src = image || '';
            productInfoModalImage.style.display = image ? 'block' : 'none';

            productInfoModalGallery.innerHTML = '';
            images.forEach(src => {
                const thumb = document.createElement('img');
                thumb.src = src;
                thumb.className = 'rounded';
                thumb.style.width = '70px';
                thumb.style.height = '70px';
                thumb.style.objectFit = 'cover';
                thumb.style.cursor = 'pointer';
                thumb.addEventListener('click', function() {
                    productInfoModalImage.src = src;
                    productInfoModalImage.style.display = 'block';
                });
                productInfoModalGallery.appendChild(thumb);
            });
            productInfoModalGallery.style.display = images.length > 1 ? 'flex' : 'none';

            productInfoModalQr.innerHTML = '';
            if (typeof QRCode !== 'undefined') {
                new QRCode(productInfoModalQr, {
                    text: url,
                    width: 180,
                    height: 180,
                    colorDark: '#000000',
                    colorLight: '#ffffff',
                    correctLevel: QRCode.CorrectLevel.M,
                });
            } else {
                const link = document.createElement('a');
                link.href = url;
                link.target = '_blank';
                link.rel = 'noopener';
                link.textContent = url;
                productInfoModalQr.appendChild(link);
            }
            const modal = bootstrap.Modal.getOrCreateInstance(productInfoModal);
            modal.show();
        });
    });

    tbody.addEventListener('click', function(e) {
        const btn = e.target.closest('.remove-item');
        if (btn) {
            cart.splice(parseInt(btn.dataset.idx), 1);
            render();
        }
    });

    tbody.addEventListener('input', function(e) {
        const serialInput = e.target.closest('.serial-input');
        if (serialInput) {
            cart[parseInt(serialInput.dataset.idx)].serials = serialInput.value;
            return;
        }
        const input = e.target.closest('.qty-input') || e.target.closest('.price-input');
        if (!input) return;
        const idx = parseInt(input.dataset.idx);
        const field = input.classList.contains('qty-input') ? 'qty' : 'price';
        const val = parseFloat(input.value);
        cart[idx][field] = !isNaN(val) && val >= 0 ? val : 0;
        input.closest('tr').querySelector('.line-total').textContent = lineTotal(cart[idx]).toFixed(2);
        updateTotals();
    });

    // ---- Navegación de 2 niveles: Categorías <-> Productos + Búsqueda global ----
    const hasCategories = @json($hasCategories);
    const productSearchInput = document.getElementById('product-search');
    const productItems = Array.from(document.querySelectorAll('.product-item-wrapper'));
    const categoryTiles = Array.from(document.querySelectorAll('#pos-categories .pos-cat-tile'));
    const groupPills = Array.from(document.querySelectorAll('#pos-group-pills .pos-group-pill'));
    const categoriesView = document.getElementById('pos-categories-view');
    const productsView = document.getElementById('pos-products-view');
    const modeCategoriesBtn = document.getElementById('pos-mode-categories');
    const modeAllBtn = document.getElementById('pos-mode-all');
    const backToCategoriesBtn = document.getElementById('pos-back-to-categories');
    const clearCategoryBtn = document.getElementById('pos-clear-category');
    const activeCategoryNameEl = document.getElementById('pos-active-category-name');
    const productsCountBadge = document.getElementById('pos-products-count');
    const noProductsEl = document.getElementById('pos-no-products');
    const noProductsTextEl = document.getElementById('pos-no-products-text');
    const searchAllCategoriesBtn = document.getElementById('pos-search-all-categories');
    const totalProductsCount = productItems.length;

    let currentView = hasCategories ? 'categories' : 'products'; // 'categories' | 'products'
    let selectedCategoryId = '';
    let selectedCategoryLabel = 'Todos los productos';
    let selectedGroup = '';

    function syncModeButtons() {
        if (!modeCategoriesBtn || !modeAllBtn) return;
        const showingCategories = currentView === 'categories';
        const showingAllProducts = currentView === 'products' && !selectedCategoryId && !(productSearchInput.value || '').trim();
        modeCategoriesBtn.className = showingCategories ? 'btn btn-primary' : 'btn btn-outline-secondary';
        modeAllBtn.className = showingAllProducts ? 'btn btn-primary' : 'btn btn-outline-secondary';
    }

    function applyGroupFilter() {
        categoryTiles.forEach(tile => {
            const g = tile.dataset.categoryGroup || '';
            tile.style.display = (!selectedGroup || g === selectedGroup) ? '' : 'none';
        });
    }

    function renderCatalogView() {
        const term = (productSearchInput.value || '').trim().toLowerCase();
        const words = term ? term.split(/\s+/).filter(Boolean) : [];
        const showProducts = !hasCategories || currentView === 'products' || words.length > 0;

        if (categoriesView) categoriesView.classList.toggle('d-none', showProducts);
        if (productsView) productsView.classList.toggle('d-none', !showProducts);

        if (!showProducts) {
            if (productsCountBadge) productsCountBadge.textContent = String(totalProductsCount);
            syncModeButtons();
            return;
        }

        let visibleCount = 0;
        const hideItemCatLabel = Boolean(selectedCategoryId);

        productItems.forEach(item => {
            const catId = item.dataset.categoryId || 'none';
            const matchesCategory = !selectedCategoryId || catId === selectedCategoryId;
            const haystack = item.dataset.search || item.textContent.toLowerCase();
            const matchesSearch = words.length === 0 || words.every(w => haystack.includes(w));
            const show = matchesCategory && matchesSearch;
            item.style.display = show ? '' : 'none';
            const catLabel = item.querySelector('.pos-product-cat-label');
            if (catLabel) catLabel.classList.toggle('d-none', hideItemCatLabel);
            if (show) visibleCount++;
        });

        if (activeCategoryNameEl) {
            if (selectedCategoryId) {
                activeCategoryNameEl.textContent = selectedCategoryLabel;
            } else if (words.length > 0) {
                activeCategoryNameEl.textContent = `Resultados para "${productSearchInput.value.trim()}"`;
            } else {
                activeCategoryNameEl.textContent = 'Todos los productos';
            }
        }

        clearCategoryBtn?.classList.toggle('d-none', !selectedCategoryId);

        if (productsCountBadge) {
            productsCountBadge.textContent = (selectedCategoryId || words.length > 0)
                ? `${visibleCount} / ${totalProductsCount}`
                : String(totalProductsCount);
        }

        if (noProductsEl) {
            noProductsEl.classList.toggle('d-none', visibleCount > 0);
            if (visibleCount === 0) {
                if (selectedCategoryId && words.length > 0) {
                    noProductsTextEl.textContent = `No hay productos en "${selectedCategoryLabel}" para "${productSearchInput.value.trim()}".`;
                    searchAllCategoriesBtn?.classList.remove('d-none');
                } else {
                    noProductsTextEl.textContent = 'No se encontraron productos.';
                    searchAllCategoriesBtn?.classList.add('d-none');
                }
            }
        }

        syncModeButtons();
    }

    categoryTiles.forEach(tile => {
        tile.addEventListener('click', function() {
            selectedCategoryId = this.dataset.categoryId || '';
            selectedCategoryLabel = this.dataset.categoryShort || this.dataset.categoryName || 'Categoría';
            currentView = 'products';
            renderCatalogView();
        });
    });

    groupPills.forEach(pill => {
        pill.addEventListener('click', function() {
            selectedGroup = this.dataset.group || '';
            groupPills.forEach(p => p.classList.toggle('active', p === this));
            applyGroupFilter();
        });
    });

    modeCategoriesBtn?.addEventListener('click', () => {
        productSearchInput.value = '';
        selectedCategoryId = '';
        currentView = 'categories';
        renderCatalogView();
    });

    modeAllBtn?.addEventListener('click', () => {
        selectedCategoryId = '';
        selectedCategoryLabel = 'Todos los productos';
        currentView = 'products';
        renderCatalogView();
    });

    backToCategoriesBtn?.addEventListener('click', () => {
        productSearchInput.value = '';
        selectedCategoryId = '';
        currentView = 'categories';
        renderCatalogView();
    });

    clearCategoryBtn?.addEventListener('click', () => {
        selectedCategoryId = '';
        selectedCategoryLabel = 'Todos los productos';
        currentView = 'products';
        renderCatalogView();
    });

    searchAllCategoriesBtn?.addEventListener('click', () => {
        selectedCategoryId = '';
        selectedCategoryLabel = 'Todos los productos';
        currentView = 'products';
        renderCatalogView();
    });

    // ---- Escaneo directo de código de barras / SKU con Enter ----
    const scanFeedbackEl = document.getElementById('pos-scan-feedback');
    let scanFeedbackTimer = null;
    const barcodeLookup = new Map();
    const skuLookup = new Map();

    document.querySelectorAll('.product-add-btn').forEach(btn => {
        const sku = (btn.dataset.sku || '').trim().toLowerCase();
        if (sku && !skuLookup.has(sku)) {
            skuLookup.set(sku, btn);
        }
        try {
            const barcodes = JSON.parse(btn.dataset.barcodes || '[]');
            barcodes.forEach(entry => {
                const code = String(entry.barcode || '').trim().toLowerCase();
                if (!code || barcodeLookup.has(code)) return;
                const mult = parseFloat(entry.multiplier);
                barcodeLookup.set(code, {
                    btn,
                    barcode: entry.barcode,
                    label: entry.label || '',
                    multiplier: Number.isFinite(mult) && mult > 0 ? mult : 1,
                });
            });
        } catch (_) {}
    });

    function showScanFeedback(message) {
        if (!scanFeedbackEl) return;
        scanFeedbackEl.textContent = message;
        scanFeedbackEl.classList.remove('d-none');
        clearTimeout(scanFeedbackTimer);
        scanFeedbackTimer = setTimeout(() => {
            scanFeedbackEl.classList.add('d-none');
        }, 2500);
    }

    productSearchInput.addEventListener('keydown', function(e) {
        if (e.key !== 'Enter') return;
        const code = (this.value || '').trim().toLowerCase();
        if (!code) return;

        const barcodeMatch = barcodeLookup.get(code);
        if (barcodeMatch) {
            e.preventDefault();
            openLocationModal(barcodeMatch.btn, barcodeMatch.multiplier);
            const labelPart = barcodeMatch.label ? ` (${barcodeMatch.label})` : '';
            showScanFeedback(`Escaneado: +${barcodeMatch.multiplier} × ${barcodeMatch.btn.dataset.name}${labelPart}`);
            this.value = '';
            renderCatalogView();
            this.focus();
            return;
        }

        const skuBtn = skuLookup.get(code);
        if (skuBtn) {
            e.preventDefault();
            openLocationModal(skuBtn, 1);
            showScanFeedback(`Agregado por SKU: +1 × ${skuBtn.dataset.name}`);
            this.value = '';
            renderCatalogView();
            this.focus();
        }
    });

    productSearchInput.addEventListener('input', renderCatalogView);
    renderCatalogView();

    document.getElementById('pos-form').addEventListener('submit', function(e) {
        if (cart.length === 0) {
            e.preventDefault();
            alert('Agrega al menos un producto a la venta.');
        }
    });

    const customerSelect = document.getElementById('customer-select');
    const customerNameInput = document.getElementById('customer-name-input');
    const customerRifText = document.getElementById('customer-rif-text');

    // ---- Pago mixto: filas dinámicas de forma de pago ----
    const extraPayments = document.getElementById('extra-payments');
    const addPaymentRowBtn = document.getElementById('add-payment-row');
    const paymentsRemaining = document.getElementById('payments-remaining');
    let paymentRowIndex = 1;

    const METHOD_LABELS = {
        cash: 'Efectivo ($)',
        cash_bs: 'Efectivo Bs',
        card: 'Punto de venta',
        pagomovil: 'PagoMóvil',
        transfer: 'Transferencia',
        cashea: 'Cashea',
        other: 'Otro',
    };

    const CASH_METHODS = new Set(['cash', 'cash_bs']);

    function paymentRows() {
        return Array.from(document.querySelectorAll('#pos-form .payment-row'));
    }

    function rowUsdAmount(row) {
        const method = row.querySelector('.payment-method').value;
        if (method === 'cash_bs' && bsRate > 0) {
            return Math.round(((parseFloat(row.querySelector('.payment-amount-bs').value) || 0) / bsRate) * 100) / 100;
        }
        return parseFloat(row.querySelector('.payment-amount').value) || 0;
    }

    function updatePaymentsSummary() {
        const rows = paymentRows();
        const casheaRow = rows.find(r => r.querySelector('.payment-method').value === 'cashea');
        addPaymentRowBtn.classList.toggle('d-none', rows.length >= 5 || casheaRow !== undefined);

        let totalUsd = 0;
        rows.forEach(row => {
            const method = row.querySelector('.payment-method').value;
            row.querySelector('.payment-amount-bs-col').classList.toggle('d-none', method !== 'cash_bs');
            row.querySelector('.payment-amount-col').classList.toggle('d-none', method === 'cash_bs' && bsRate > 0);
            row.querySelector('.cashea-percentage-wrapper').classList.toggle('d-none', method !== 'cashea');
            const refCol = row.querySelector('.payment-reference-col');
            if (refCol) {
                refCol.classList.toggle('d-none', CASH_METHODS.has(method));
            }
            if (method === 'cash_bs' && bsRate > 0) {
                row.querySelector('.payment-amount').value = rowUsdAmount(row).toFixed(2);
            }
            totalUsd += rowUsdAmount(row);
        });

        const total = cart.reduce((sum, item) => sum + lineTotal(item), 0);
        if (rows.length === 1) {
            if (rows[0].querySelector('.payment-method').value === 'cashea') {
                const pct = parseFloat(rows[0].querySelector('.cashea-initial-percentage').value) || 0;
                rows[0].querySelector('.payment-amount').value = (Math.round(total * pct) / 100).toFixed(2);
            } else if (rows[0].querySelector('.payment-method').value !== 'cash_bs') {
                rows[0].querySelector('.payment-amount').value = total.toFixed(2);
            }
        }

        const diff = Math.round((total - totalUsd) * 100) / 100;
        paymentsRemaining.classList.toggle('text-danger', Math.abs(diff) > 0.005);
        paymentsRemaining.classList.toggle('text-success', Math.abs(diff) <= 0.005 && rows.length > 1);
        paymentsRemaining.textContent = rows.length > 1
            ? (Math.abs(diff) <= 0.005 ? 'Cuadra con el total' : 'Falta: $ ' + diff.toFixed(2))
            : '';
        return total;
    }

    function addPaymentRow() {
        const i = paymentRowIndex++;
        const div = document.createElement('div');
        div.className = 'row g-2 mt-1 pt-2 border-top payment-row';
        div.innerHTML = `
            <div class="col-sm-6">
                <label class="form-label small mb-1">Método de pago</label>
                <select name="payments[${i}][method]" class="form-select form-select-sm payment-method" required>
                    ${Object.entries(METHOD_LABELS).map(([v, l]) => `<option value="${v}">${l}</option>`).join('')}
                </select>
            </div>
            <div class="col-sm-6 payment-amount-col">
                <label class="form-label small mb-1">Monto a cobrar ($)</label>
                <input type="number" step="0.01" min="0" name="payments[${i}][amount]" class="form-control form-control-sm payment-amount" required>
            </div>
            <div class="col-sm-6 d-none payment-amount-bs-col">
                <label class="form-label small mb-1">Monto a cobrar (Bs)</label>
                <input type="number" step="0.01" min="0" name="payments[${i}][amount_bs]" class="form-control form-control-sm payment-amount-bs">
            </div>
            <div class="col-sm-6 d-none cashea-percentage-wrapper">
                <label class="form-label small mb-1">Inicial Cashea (%)</label>
                <input type="number" step="0.01" min="0" max="100" name="payments[${i}][cashea_initial_percentage]" class="form-control form-control-sm cashea-initial-percentage" placeholder="Ej: 25">
            </div>
            <div class="col-12 d-none payment-reference-col">
                <label class="form-label small mb-1">Referencia</label>
                <input type="text" name="payments[${i}][reference]" class="form-control form-control-sm" placeholder="Número de operación">
            </div>
            <div class="col-12 text-end">
                <button type="button" class="btn btn-outline-danger btn-sm py-0 remove-payment-row">Quitar</button>
            </div>`;
        extraPayments.appendChild(div);
        bindPaymentRow(div);
        updatePaymentsSummary();
    }

    function bindPaymentRow(row) {
        row.querySelector('.payment-method').addEventListener('change', () => {
            updatePaymentsSummary();
            updateTotals();
        });
        row.querySelector('.payment-amount').addEventListener('input', updatePaymentsSummary);
        row.querySelector('.payment-amount-bs').addEventListener('input', updatePaymentsSummary);
        row.querySelector('.cashea-initial-percentage')?.addEventListener('input', updatePaymentsSummary);
        row.querySelector('.remove-payment-row')?.addEventListener('click', () => {
            row.remove();
            updatePaymentsSummary();
            updateTotals();
        });
    }

    document.querySelectorAll('#pos-form .payment-row').forEach(bindPaymentRow);
    addPaymentRowBtn.addEventListener('click', addPaymentRow);

    // Si el servidor rechazó la venta, se recupera el carrito para poder corregirla
    Object.values(@json(old('items', []))).forEach(oldItem => {
        const btn = document.querySelector(`.product-add-btn[data-id="${oldItem.product_id}"]`);
        if (!btn) return;
        const loc = JSON.parse(btn.dataset.stockLocations || '[]')
            .find(l => l.warehouse_id == oldItem.warehouse_id && l.location_id == oldItem.location_id);
        cart.push({
            id: btn.dataset.id,
            name: btn.dataset.name,
            price: parseFloat(oldItem.unit_price) || 0,
            qty: parseFloat(oldItem.quantity) || 0,
            warehouse_id: loc?.warehouse_id ?? null,
            warehouse_name: loc?.warehouse_name ?? null,
            location_id: loc?.location_id ?? null,
            location_name: loc?.location_name ?? null,
            priceEditable: btn.dataset.priceEditable === '1',
            taxRate: parseFloat(btn.dataset.taxRate) || 0,
            requiresSerial: btn.dataset.requiresSerial === '1',
            serials: oldItem.serials || '',
        });
    });
    render();
    updatePaymentsSummary();

    function updateCustomerInfo() {
        const option = customerSelect.options[customerSelect.selectedIndex];
        if (!option.value) {
            customerNameInput.value = '';
            customerRifText.textContent = '';
            customerRifText.classList.add('d-none');
            return;
        }
        customerNameInput.value = option.dataset.name || '';
        customerRifText.textContent = 'RIF: ' + (option.dataset.rif || 'V000000000');
        customerRifText.classList.remove('d-none');
    }

    customerSelect.addEventListener('change', updateCustomerInfo);
    updateCustomerInfo();

    window.startPosTour = function() {
        if (typeof introJs === 'undefined') return;
        introJs()
            .setOptions({
                steps: window.GEME_TOUR_STEPS,
                nextLabel: 'Siguiente',
                prevLabel: 'Anterior',
                skipLabel: 'Saltar',
                doneLabel: 'Listo',
                showProgress: true,
            })
            .start();
    };
})();
</script>
@endif
@endsection
