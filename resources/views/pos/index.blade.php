@extends('layout')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1>TPV / Punto de venta</h1>
    <div class="d-flex align-items-center gap-2">
        @if($activeShift)
            <span class="badge bg-success">Turno abierto</span>
        @else
            <span class="badge bg-danger">Sin turno abierto</span>
        @endif
        <button type="button" class="btn btn-sm btn-outline-primary" onclick="startPosTour()">
            <i class="bi bi-question-circle"></i> Tour
        </button>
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

@if($activeShift && !$shopWarehouseId)
    <div class="alert alert-warning">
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
        <h5 class="card-title">Abrir turno de caja</h5>
        @if($salesLocations->isEmpty())
            <div class="alert alert-warning mb-3">
                No hay ubicaciones de venta configuradas.
                <a href="{{ route('sales-locations.create') }}">Crea una ubicación</a> para poder abrir el turno.
            </div>
        @endif
        <form action="{{ route('cash-shifts.open') }}" method="POST" class="row g-3">
            @csrf
            <div class="col-md-3">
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
            <div class="col-md-3">
                <label class="form-label">Monto inicial en caja</label>
                <input type="number" step="0.01" min="0" name="opening_amount" class="form-control" required @if($salesLocations->isEmpty()) disabled @endif>
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <button type="submit" class="btn btn-primary w-100" @if($salesLocations->isEmpty()) disabled @endif>Abrir caja</button>
            </div>
        </form>
    </div>
</div>
@else
<div class="card mb-4">
    <div class="card-body">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-3">
            <div>
                <h5 class="card-title mb-1">Turno abierto</h5>
                <div class="small text-body-secondary">
                    Ubicación: <strong>{{ $activeShift->salesLocation?->name ?? 'Sin ubicación' }}</strong>
                </div>
            </div>
            <form action="{{ route('cash-shifts.close') }}" method="POST" class="row g-3">
                @csrf
                @php
                    $expected = \App\Http\Controllers\CashShiftController::expectedByMethod($activeShift);
                @endphp
                <div class="col-12 small text-body-secondary">
                    Cuenta cada forma de pago; GEME compara contra lo esperado y calcula la diferencia.
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label">Efectivo $ <span class="text-body-secondary">(esperado $ {{ number_format($expected['cash'], 2) }})</span></label>
                    <input type="number" step="0.01" min="0" name="counted_cash" class="form-control" placeholder="Contado">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label">Efectivo Bs <span class="text-body-secondary">(esperado Bs {{ number_format($expected['cash_bs'], 2, ',', '.') }})</span></label>
                    <input type="number" step="0.01" min="0" name="counted_cash_bs" class="form-control" placeholder="Contado">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label">Punto <span class="text-body-secondary">(esperado $ {{ number_format($expected['punto'], 2) }})</span></label>
                    <input type="number" step="0.01" min="0" name="counted_punto" class="form-control" placeholder="Contado">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label">PagoMóvil/Transf. <span class="text-body-secondary">(esperado $ {{ number_format($expected['pagomovil'], 2) }})</span></label>
                    <input type="number" step="0.01" min="0" name="counted_pagomovil" class="form-control" placeholder="Contado">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label">Cashea inicial <span class="text-body-secondary">(esperado $ {{ number_format($expected['cashea'], 2) }})</span></label>
                    <input type="number" step="0.01" min="0" name="counted_cashea" class="form-control" placeholder="Contado">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label">Otro <span class="text-body-secondary">(esperado $ {{ number_format($expected['other'], 2) }})</span></label>
                    <input type="number" step="0.01" min="0" name="counted_other" class="form-control" placeholder="Contado">
                </div>
                <div class="col-auto d-flex align-items-end">
                    <button type="submit" class="btn btn-warning">Cerrar caja</button>
                </div>
            </form>
        </div>

        @if($totalReceived > 0 || $casheaFinanced > 0)
            <hr>
            <h6 class="mb-2">Desglose de ingresos del turno</h6>
            <div class="row g-2 small">
                <div class="col-6 col-md-3">
                    <div class="p-2 rounded border" style="background: rgba(0,0,0,0.03);">
                        <div class="text-body-secondary">Dólares físicos</div>
                        <div class="fw-semibold">$ {{ number_format($paymentSummary['cash'] ?? 0, 2) }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="p-2 rounded border" style="background: rgba(0,0,0,0.03);">
                        <div class="text-body-secondary">Efectivo Bs</div>
                        <div class="fw-semibold">Bs {{ number_format($cashBsTotal ?? 0, 2, ',', '.') }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="p-2 rounded border" style="background: rgba(0,0,0,0.03);">
                        <div class="text-body-secondary">Punto</div>
                        <div class="fw-semibold">$ {{ number_format(($paymentSummary['card'] ?? 0) + ($paymentSummary['punto'] ?? 0), 2) }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="p-2 rounded border" style="background: rgba(0,0,0,0.03);">
                        <div class="text-body-secondary">PagoMóvil</div>
                        <div class="fw-semibold">$ {{ number_format(($paymentSummary['pagomovil'] ?? 0) + ($paymentSummary['transfer'] ?? 0), 2) }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="p-2 rounded border" style="background: rgba(0,0,0,0.03);">
                        <div class="text-body-secondary">Cashea inicial</div>
                        <div class="fw-semibold">$ {{ number_format($casheaInitial, 2) }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="p-2 rounded border" style="background: rgba(0,0,0,0.03);">
                        <div class="text-body-secondary">Cashea financiado</div>
                        <div class="fw-semibold">$ {{ number_format($casheaFinanced, 2) }}</div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="p-2 rounded border" style="background: rgba(0,0,0,0.05);">
                        <div class="text-body-secondary">Total recibido</div>
                        <div class="fw-bold">$ {{ number_format($totalReceived, 2) }}</div>
                    </div>
                </div>
            </div>
        @endif
    </div>
</div>
@endif

@if($activeShift)
<style>
    .pos-cat-grid {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
        max-height: 132px;
        overflow-y: auto;
        padding: 0.15rem 0.1rem;
    }
    .pos-cat-grid.is-expanded {
        max-height: 360px;
    }
    .pos-cat-btn {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.32rem 0.65rem;
        border-radius: 0.6rem;
        border: 1px solid rgba(148, 163, 184, 0.4);
        background: rgba(148, 163, 184, 0.12);
        color: inherit;
        font-size: 0.84rem;
        line-height: 1.2;
        cursor: pointer;
        transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        text-align: left;
    }
    .pos-cat-btn:hover {
        background: rgba(148, 163, 184, 0.24);
        border-color: rgba(148, 163, 184, 0.65);
    }
    .pos-cat-btn.active {
        background: #0d6efd;
        border-color: #0d6efd;
        color: #ffffff;
        font-weight: 600;
    }
    .pos-cat-thumb {
        width: 22px;
        height: 22px;
        border-radius: 0.35rem;
        object-fit: cover;
        flex-shrink: 0;
    }
    .pos-cat-count {
        font-size: 0.72rem;
        padding: 0.1rem 0.4rem;
        border-radius: 999px;
        background: rgba(148, 163, 184, 0.25);
        color: inherit;
        font-weight: 600;
    }
    .pos-cat-btn.active .pos-cat-count {
        background: rgba(255, 255, 255, 0.25);
        color: #ffffff;
    }
    .pos-product-list-scroll {
        max-height: 55vh;
        overflow-y: auto;
    }
</style>
<div class="row">
    <div class="col-md-5">
        <div class="card" id="posProductsCard">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Productos</span>
                <span class="badge text-bg-secondary" id="pos-products-count">{{ $products->count() }}</span>
            </div>
            <div class="card-body pb-2">
                <div class="input-group input-group-sm mb-2">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="search" id="product-search" class="form-control" placeholder="Buscar producto, SKU o código de barras...">
                </div>

                @if($categories->isNotEmpty())
                    <div id="pos-categories" class="mb-2">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <small class="text-body-secondary fw-semibold">
                                <i class="bi bi-grid-fill me-1"></i>Categorías ({{ $categories->count() }})
                            </small>
                            @if($categories->count() > 8)
                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="pos-categories-toggle" aria-expanded="false">
                                    Ver todas
                                </button>
                            @endif
                        </div>
                        <div class="pos-cat-grid" id="pos-category-pills" role="tablist" aria-label="Categorías de productos">
                            <button type="button" class="pos-cat-btn active" data-category-id="" data-category-name="Todas" role="tab" aria-selected="true">
                                <i class="bi bi-collection"></i>
                                <span>Todas</span>
                                <span class="pos-cat-count">{{ $products->count() }}</span>
                            </button>
                            @foreach($categories as $category)
                                <button type="button" class="pos-cat-btn"
                                        data-category-id="{{ $category->id }}"
                                        data-category-name="{{ $category->name }}"
                                        role="tab"
                                        aria-selected="false">
                                    @if($category->image_path)
                                        <img src="{{ asset('storage/' . $category->image_path) }}" alt="" class="pos-cat-thumb">
                                    @endif
                                    <span>{{ $category->name }}</span>
                                    <span class="pos-cat-count">{{ $categoryCounts[$category->id] ?? 0 }}</span>
                                </button>
                            @endforeach
                            @if($uncategorizedCount > 0)
                                <button type="button" class="pos-cat-btn"
                                        data-category-id="none"
                                        data-category-name="Sin categoría"
                                        role="tab"
                                        aria-selected="false">
                                    <span>Sin categoría</span>
                                    <span class="pos-cat-count">{{ $uncategorizedCount }}</span>
                                </button>
                            @endif
                        </div>
                    </div>

                    <div id="pos-active-category-bar" class="d-none d-flex justify-content-between align-items-center small px-2 py-1 mb-2 rounded border">
                        <span><i class="bi bi-funnel-fill text-primary me-1"></i><strong id="pos-active-category-name"></strong></span>
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="pos-clear-category">Ver todas</button>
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
                        @endphp
                        @php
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
                        @endphp
                        <div class="list-group-item product-item-wrapper p-2"
                             data-category-id="{{ $effectiveCategory?->id ?? 'none' }}"
                             data-search="{{ $searchHaystack }}">
                            <div class="d-flex align-items-center gap-3">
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
                                        <img src="{{ asset('storage/' . $product->mainImage->path) }}" alt="" class="rounded" style="width: 64px; height: 64px; object-fit: cover;">
                                    @else
                                        <div class="rounded bg-secondary-subtle d-flex align-items-center justify-content-center" style="width: 64px; height: 64px;">
                                            <i class="bi bi-image text-secondary fs-4"></i>
                                        </div>
                                    @endif
                                </button>
                                <button type="button" class="list-group-item list-group-item-action border-0 product-add-btn flex-grow-1"
                                        data-id="{{ $product->id }}"
                                        data-name="{{ $displayName }}"
                                        data-price="{{ $product->price }}"
                                        data-price-editable="{{ ($canChangePrice || $product->is_price_change_allowed) ? '1' : '0' }}"
                                        data-tax-rate="{{ (float) ($product->tax_rate ?? 0) }}"
                                        data-requires-serial="{{ $product->requires_serial ? '1' : '0' }}"
                                        data-stock-locations='{{ $stockData }}'>
                                    <div class="d-flex justify-content-between align-items-start gap-2">
                                        <span class="fw-medium">{{ $displayName }}</span>
                                        <span class="text-nowrap fw-semibold">$ {{ number_format($product->price, 2) }}</span>
                                    </div>
                                    <small class="text-body-secondary">{{ $effectiveCategory?->name }}</small>
                                    @if($stockLocations->isNotEmpty())
                                        <div class="small text-info mt-1">
                                            <i class="bi bi-geo-alt"></i>
                                            @foreach($stockLocations as $si)
                                                {{ $si->warehouse?->name ?? 'Sin depósito' }}/{{ $si->location?->name ?? 'Sin ubicación' }}: {{ number_format($si->quantity, 2) }}{{ $loop->last ? '' : ' | ' }}
                                            @endforeach
                                        </div>
                                    @elseif(!$product->is_prepared && ($product->is_stock_tracked || $product->stockItems->isNotEmpty()))
                                        <div class="small text-danger mt-1">Sin stock en este depósito</div>
                                    @endif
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
    <div class="col-md-7">
        <form action="{{ route('pos.store') }}" method="POST" id="pos-form">
            @csrf
            <div class="card" id="posCartCard">
                <div class="card-header">Venta actual</div>
                <div class="card-body">
                    <div class="mb-3" id="posCustomer">
                        <label class="form-label">Cliente (opcional)</label>
                        <div class="input-group">
                            <select name="customer_party_id" class="form-select" id="customer-select">
                                <option value="">-- Cliente contado --</option>
                                @foreach($customers as $customer)
                                    <option value="{{ $customer->id }}" @selected(old('customer_party_id') == $customer->id) data-rif="{{ $customer->document_number }}" data-name="{{ $customer->name }}">
                                        {{ $customer->name }} — {{ $customer->document_number }}
                                    </option>
                                @endforeach
                            </select>
                            <a href="{{ route('parties.create') }}?type=customer&redirect=pos" class="btn btn-outline-secondary" target="_blank">+</a>
                        </div>
                        <input type="hidden" name="customer_name" id="customer-name-input">
                        <div class="form-text" id="customer-rif-text">RIF: consumidor final</div>
                    </div>
                    <div class="table-responsive"><table class="table table-sm" id="cart-table">
                        <thead>
                            <tr>
                                <th>Producto</th>
                                <th style="width: 100px;">Cantidad</th>
                                <th style="width: 120px;">Precio</th>
                                <th style="width: 120px;">Total</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr id="empty-row">
                                <td colspan="5" class="text-center text-body-secondary">Agrega productos</td>
                            </tr>
                        </tbody>
                    </table></div>
                    <div class="d-flex justify-content-between fs-5 fw-bold">
                        <span>Total:</span>
                        <span id="cart-total">$ 0.00</span>
                    </div>
                </div>
                <div class="card-footer" id="posPayment">
                    <div class="row g-3 payment-row">
                        <div class="col-md-4">
                            <label class="form-label">Documento</label>
                            <select name="document_kind" class="form-select" id="document-kind">
                                <option value="factura" @selected(old('document_kind', 'factura') === 'factura')>Factura</option>
                                @if(auth()->user()?->hasAnyRole(['admin', 'supervisor']))
                                    <option value="nota_entrega" @selected(old('document_kind') === 'nota_entrega')>Nota de entrega (sin factura)</option>
                                @endif
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Método de pago</label>
                            <select name="payments[0][method]" class="form-select payment-method" required>
                                <option value="cash">Efectivo / Dólares físicos</option>
                                <option value="cash_bs">Efectivo Bs</option>
                                <option value="card">Punto de venta</option>
                                <option value="pagomovil">PagoMóvil</option>
                                <option value="transfer">Transferencia</option>
                                <option value="cashea">Cashea</option>
                                <option value="other">Otro</option>
                            </select>
                        </div>
                        <div class="col-md-4 payment-amount-col">
                            <label class="form-label">Monto a cobrar ($)</label>
                            <input type="number" step="0.01" min="0" name="payments[0][amount]" class="form-control payment-amount" required>
                        </div>
                        <div class="col-md-4 d-none payment-amount-bs-col">
                            <label class="form-label">Monto a cobrar (Bs)</label>
                            <input type="number" step="0.01" min="0" name="payments[0][amount_bs]" class="form-control payment-amount-bs">
                        </div>
                        <div class="col-md-4 d-none cashea-percentage-wrapper">
                            <label class="form-label">Inicial Cashea (%)</label>
                            <input type="number" step="0.01" min="0" max="100" name="payments[0][cashea_initial_percentage]" class="form-control cashea-initial-percentage" placeholder="Ej: 25">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Referencia</label>
                            <input type="text" name="payments[0][reference]" class="form-control" placeholder="Número de operación">
                        </div>
                    </div>

                    <div id="extra-payments"></div>
                    <div class="d-flex justify-content-between align-items-center mt-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="add-payment-row">+ Agregar forma de pago</button>
                        <div class="small" id="payments-remaining"></div>
                    </div>
                    <button type="submit" class="btn btn-success mt-3 w-100">Finalizar venta</button>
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
                    <img id="productInfoModalQr" src="" alt="Código QR" class="img-fluid">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    window.GEME_TOUR_STEPS = [
        { element: '#posProductsCard', intro: 'Busca y selecciona productos para agregarlos a la venta.' },
        { element: '#product-search', intro: 'Escribe aquí para filtrar productos rápidamente.' },
        ...(document.querySelector('#pos-categories') ? [{ element: '#pos-categories', intro: 'Toca una categoría para ver solo los productos de esa sección.' }] : []),
        { element: '#posCustomer', intro: 'Opcionalmente selecciona un cliente registrado con RIF para el libro de ventas SENIAT.' },
        { element: '#posCartCard', intro: 'Revisa el carrito, ajusta cantidades o precios antes de finalizar.' },
        { element: '#posPayment', intro: 'Elige el método de pago; el monto a cobrar se calcula con el total de la venta.' }
    ];

    const cart = [];
    const tbody = document.querySelector('#cart-table tbody');
    const totalEl = document.getElementById('cart-total');
    const emptyRow = document.getElementById('empty-row');
    let pendingAddProduct = null;
    @php
        $bsRate = \App\Services\ExchangeRateService::getRateForDate(now());
    @endphp
    const bsRate = @json((float) $bsRate);

    // Igual que en el servidor: el impuesto de cada línea se suma al total
    function lineTotal(item) {
        const subtotal = Math.round(item.qty * item.price * 100) / 100;
        return subtotal + Math.round(subtotal * item.taxRate) / 100;
    }

    function updateTotals() {
        const total = cart.reduce((sum, item) => sum + lineTotal(item), 0);
        totalEl.textContent = '$ ' + total.toFixed(2);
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
                    <td class="line-total">${lineTotal(item).toFixed(2)}</td>
                    <td>
                        <button type="button" class="btn btn-sm btn-outline-danger remove-item" data-idx="${idx}">X</button>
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

    function addProductToCart(id, name, price, warehouseId, warehouseName, locationId, locationName, priceEditable, taxRate) {
        const existing = cart.find(i => i.id === id && i.warehouse_id == warehouseId && i.location_id == locationId);
        if (existing) {
            existing.qty += 1;
        } else {
            cart.push({ id, name, price, qty: 1, warehouse_id: warehouseId, warehouse_name: warehouseName, location_id: locationId, location_name: locationName, priceEditable, taxRate, requiresSerial: requiresSerial(id), serials: '' });
        }
        render();
    }

    function openLocationModal(btn) {
        const stockLocations = JSON.parse(btn.dataset.stockLocations || '[]');
        const id = btn.dataset.id;
        const name = btn.dataset.name;
        const price = parseFloat(btn.dataset.price);
        const priceEditable = btn.dataset.priceEditable === '1';
        const taxRate = parseFloat(btn.dataset.taxRate) || 0;

        if (stockLocations.length === 0) {
            addProductToCart(id, name, price, null, null, null, null, priceEditable, taxRate);
            return;
        }
        if (stockLocations.length === 1) {
            const loc = stockLocations[0];
            addProductToCart(id, name, price, loc.warehouse_id, loc.warehouse_name, loc.location_id, loc.location_name, priceEditable, taxRate);
            return;
        }

        pendingAddProduct = { id, name, price };
        const list = document.getElementById('locationSelectList');
        list.innerHTML = '';
        stockLocations.forEach(loc => {
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'list-group-item list-group-item-action d-flex justify-content-between align-items-center';
            item.innerHTML = `<span><strong>${loc.warehouse_name}</strong> &mdash; ${loc.location_name}</span><span class="badge bg-primary">Stock: ${loc.quantity}</span>`;
            item.addEventListener('click', function() {
                addProductToCart(id, name, price, loc.warehouse_id, loc.warehouse_name, loc.location_id, loc.location_name, priceEditable, taxRate);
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

            productInfoModalQr.src = 'https://chart.googleapis.com/chart?cht=qr&chs=200x200&chl=' + encodeURIComponent(url);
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
        // Sin redibujar la tabla, para no quitarle el foco al campo mientras se escribe
        cart[idx][field] = !isNaN(val) && val >= 0 ? val : 0;
        input.closest('tr').querySelector('.line-total').textContent = lineTotal(cart[idx]).toFixed(2);
        updateTotals();
    });

    const productSearchInput = document.getElementById('product-search');
    const productItems = Array.from(document.querySelectorAll('.product-item-wrapper'));
    const categoryButtons = Array.from(document.querySelectorAll('#pos-category-pills .pos-cat-btn'));
    const productsCountBadge = document.getElementById('pos-products-count');
    const activeCategoryBar = document.getElementById('pos-active-category-bar');
    const activeCategoryNameEl = document.getElementById('pos-active-category-name');
    const clearCategoryBtn = document.getElementById('pos-clear-category');
    const noProductsEl = document.getElementById('pos-no-products');
    const noProductsTextEl = document.getElementById('pos-no-products-text');
    const searchAllCategoriesBtn = document.getElementById('pos-search-all-categories');
    const categoriesGrid = document.getElementById('pos-category-pills');
    const categoriesToggleBtn = document.getElementById('pos-categories-toggle');
    const totalProductsCount = productItems.length;
    let selectedCategoryId = '';
    let selectedCategoryName = 'Todas';

    function filterProducts() {
        const term = (productSearchInput.value || '').trim().toLowerCase();
        const words = term ? term.split(/\s+/).filter(Boolean) : [];
        let visibleCount = 0;

        productItems.forEach(item => {
            const catId = item.dataset.categoryId || 'none';
            const matchesCategory = !selectedCategoryId || catId === selectedCategoryId;
            const haystack = item.dataset.search || item.textContent.toLowerCase();
            const matchesSearch = words.length === 0 || words.every(w => haystack.includes(w));
            const show = matchesCategory && matchesSearch;
            item.style.display = show ? '' : 'none';
            if (show) visibleCount++;
        });

        if (productsCountBadge) {
            productsCountBadge.textContent = (selectedCategoryId || term)
                ? `${visibleCount} / ${totalProductsCount}`
                : String(totalProductsCount);
        }

        if (activeCategoryBar && activeCategoryNameEl) {
            activeCategoryBar.classList.toggle('d-none', !selectedCategoryId);
            activeCategoryNameEl.textContent = selectedCategoryName;
        }

        if (noProductsEl) {
            noProductsEl.classList.toggle('d-none', visibleCount > 0);
            if (visibleCount === 0) {
                if (selectedCategoryId && term) {
                    noProductsTextEl.textContent = `No hay productos en "${selectedCategoryName}" que coincidan con "${productSearchInput.value.trim()}".`;
                    searchAllCategoriesBtn?.classList.remove('d-none');
                } else {
                    noProductsTextEl.textContent = 'No se encontraron productos.';
                    searchAllCategoriesBtn?.classList.add('d-none');
                }
            }
        }
    }

    function selectCategory(catId, catName) {
        selectedCategoryId = catId || '';
        selectedCategoryName = catName || 'Todas';
        categoryButtons.forEach(btn => {
            const isActive = (btn.dataset.categoryId || '') === selectedCategoryId;
            btn.classList.toggle('active', isActive);
            btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
        });
        filterProducts();
    }

    categoryButtons.forEach(btn => {
        btn.addEventListener('click', function() {
            selectCategory(this.dataset.categoryId || '', this.dataset.categoryName || 'Todas');
        });
    });

    clearCategoryBtn?.addEventListener('click', () => selectCategory('', 'Todas'));
    searchAllCategoriesBtn?.addEventListener('click', () => selectCategory('', 'Todas'));

    categoriesToggleBtn?.addEventListener('click', function() {
        if (!categoriesGrid) return;
        const expanded = categoriesGrid.classList.toggle('is-expanded');
        this.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        this.textContent = expanded ? 'Compactar' : 'Ver todas';
    });

    productSearchInput.addEventListener('input', filterProducts);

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
        cash: 'Efectivo / Dólares físicos',
        cash_bs: 'Efectivo Bs',
        card: 'Punto de venta',
        pagomovil: 'PagoMóvil',
        transfer: 'Transferencia',
        cashea: 'Cashea',
        other: 'Otro',
    };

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
        div.className = 'row g-3 mt-0 payment-row';
        div.innerHTML = `
            <div class="col-md-4">
                <label class="form-label">Método de pago</label>
                <select name="payments[${i}][method]" class="form-select payment-method" required>
                    ${Object.entries(METHOD_LABELS).map(([v, l]) => `<option value="${v}">${l}</option>`).join('')}
                </select>
            </div>
            <div class="col-md-4 payment-amount-col">
                <label class="form-label">Monto a cobrar ($)</label>
                <input type="number" step="0.01" min="0" name="payments[${i}][amount]" class="form-control payment-amount" required>
            </div>
            <div class="col-md-4 d-none payment-amount-bs-col">
                <label class="form-label">Monto a cobrar (Bs)</label>
                <input type="number" step="0.01" min="0" name="payments[${i}][amount_bs]" class="form-control payment-amount-bs">
            </div>
            <div class="col-md-4 d-none cashea-percentage-wrapper">
                <label class="form-label">Inicial Cashea (%)</label>
                <input type="number" step="0.01" min="0" max="100" name="payments[${i}][cashea_initial_percentage]" class="form-control cashea-initial-percentage" placeholder="Ej: 25">
            </div>
            <div class="col-md-4">
                <label class="form-label">Referencia</label>
                <input type="text" name="payments[${i}][reference]" class="form-control" placeholder="Número de operación">
            </div>
            <div class="col-12 text-end">
                <button type="button" class="btn btn-outline-danger btn-sm remove-payment-row">Quitar esta forma de pago</button>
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
        row.querySelector('.remove-payment-row').addEventListener('click', () => {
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
            customerRifText.textContent = 'RIF: consumidor final';
            return;
        }
        customerNameInput.value = option.dataset.name || '';
        customerRifText.textContent = 'RIF: ' + (option.dataset.rif || 'V000000000');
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
