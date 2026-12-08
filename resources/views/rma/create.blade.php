@extends('layout')

@section('content')
@include('rma._flash')

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h1 class="h4 mb-0">Recibir equipo en garantía</h1>
        <div class="small text-muted">1) Busca la venta o el serial · 2) Completa la falla y el estado del equipo · 3) Imprime el comprobante.</div>
    </div>
    <a href="{{ route('rma.index') }}" class="btn btn-outline-secondary btn-sm">Volver</a>
</div>

@unless($selectedItem)
    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" class="row g-2">
                <div class="col-md-9">
                    <label class="form-label" for="rma-q">Serial/IMEI, N° de venta o factura, o cliente</label>
                    <input type="search" id="rma-q" name="q" value="{{ $q }}" class="form-control" autofocus placeholder="Escanea o escribe">
                </div>
                <div class="col-md-3 d-grid align-self-end">
                    <button class="btn btn-primary">Buscar</button>
                </div>
            </form>
        </div>
    </div>

    @if($q !== '')
        @if($orders->isNotEmpty())
            <div class="card mb-3">
                <div class="card-header">Ventas encontradas: elige la línea del producto recibido</div>
                <div class="list-group list-group-flush">
                    @foreach($orders as $order)
                        <div class="list-group-item">
                            <div class="d-flex justify-content-between">
                                <strong>{{ $order->order_number }}</strong>
                                <span class="small text-muted">{{ $order->created_at->format('d/m/Y') }} · {{ $order->customerParty?->name ?? $order->customer_name ?? 'Consumidor final' }}</span>
                            </div>
                            @foreach($order->items as $line)
                                @php($w = \App\Services\WarrantyService::statusFor($line))
                                <div class="d-flex justify-content-between align-items-center border-top mt-1 pt-1">
                                    <span>
                                        {{ number_format($line->quantity, 2) }} × {{ $line->name }}
                                        <span class="badge text-bg-{{ \App\Models\RmaCase::WARRANTY_COLORS[$w['status']] }}">{{ \App\Models\RmaCase::WARRANTY_LABELS[$w['status']] }}@if($w['until']) · hasta {{ $w['until']->format('d/m/Y') }}@endif</span>
                                        @if($line->serials->isNotEmpty())
                                            <div class="small text-muted font-monospace">{{ $line->serials->pluck('serial')->implode(', ') }}</div>
                                        @endif
                                    </span>
                                    <a href="{{ route('rma.create', ['order_item_id' => $line->id]) }}" class="btn btn-sm btn-outline-primary">Elegir</a>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
        @else
            <div class="alert alert-warning">No se encontró una venta con «{{ $q }}». Si el cliente no tiene comprobante, registra el equipo sin venta (garantía «sin venta registrada»).</div>
        @endif
    @endif
@endunless

@if($selectedItem || ($q !== '' && $orders->isEmpty()))
<div class="card">
    <div class="card-body">
        <form method="POST" action="{{ route('rma.store') }}" class="row g-3">
            @csrf
            @if($selectedItem)
                <input type="hidden" name="order_item_id" value="{{ $selectedItem->id }}">
                <div class="col-12">
                    <div class="border rounded p-2 bg-body-tertiary">
                        <div class="d-flex flex-wrap justify-content-between gap-2">
                            <div>
                                <strong>{{ $selectedItem->name }}</strong>
                                <div class="small text-muted">
                                    Venta <a href="{{ route('pos.ticket', $selectedItem->order) }}" target="_blank">{{ $selectedItem->order->order_number }}</a>
                                    del {{ $selectedItem->order->created_at->format('d/m/Y') }} · {{ number_format($selectedItem->quantity, 2) }} unidad(es) · $ {{ number_format($selectedItem->total, 2) }}
                                </div>
                            </div>
                            <span class="badge fs-6 align-self-start text-bg-{{ \App\Models\RmaCase::WARRANTY_COLORS[$warranty['status']] }}">
                                {{ \App\Models\RmaCase::WARRANTY_LABELS[$warranty['status']] }}@if($warranty['until']) · hasta {{ $warranty['until']->format('d/m/Y') }}@endif
                            </span>
                        </div>
                        @if($warranty['status'] === 'expired')
                            <div class="small text-danger mt-1">La garantía venció. Puedes recibirlo igual (p. ej. reparación pagada); quedará marcado.</div>
                        @endif
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="serial">Serial/IMEI del equipo recibido @if($selectedItem->product?->requires_serial)<span class="text-danger">*</span>@endif</label>
                    @if($selectedItem->serials->isNotEmpty())
                        <select name="serial" id="serial" class="form-select" @required($selectedItem->product?->requires_serial)>
                            <option value="">—</option>
                            @foreach($selectedItem->serials as $s)
                                <option value="{{ $s->serial }}" @selected(old('serial', $presetSerial) === $s->serial) @disabled($s->status !== 'sold')>{{ $s->serial }}@if($s->status !== 'sold') ({{ \App\Models\OrderItemSerial::STATUS_LABELS[$s->status] }})@endif</option>
                            @endforeach
                        </select>
                    @else
                        <input type="text" name="serial" id="serial" class="form-control font-monospace" value="{{ old('serial', $presetSerial) }}" maxlength="100" @required($selectedItem->product?->requires_serial)>
                    @endif
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="quantity">Cantidad</label>
                    <input type="number" name="quantity" id="quantity" class="form-control" min="0.001" step="{{ $selectedItem->product?->requires_serial ? '1' : '0.001' }}" max="{{ (float) $selectedItem->quantity }}" value="{{ old('quantity', 1) }}" @readonly($selectedItem->product?->requires_serial) required>
                </div>
            @else
                <div class="col-md-6">
                    <label class="form-label" for="product_id">Producto recibido (sin venta registrada)</label>
                    <select name="product_id" id="product_id" class="form-select" required>
                        <option value="">Elige el producto</option>
                        @foreach($products as $p)
                            <option value="{{ $p->id }}" @selected(old('product_id') == $p->id)>{{ $p->name }}@if($p->sku) ({{ $p->sku }})@endif</option>
                        @endforeach
                    </select>
                    @if($products->isEmpty())
                        <div class="form-text text-danger">Ningún producto coincide con «{{ $q }}». Busca por nombre del producto.</div>
                    @endif
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="serial">Serial/IMEI</label>
                    <input type="text" name="serial" id="serial" class="form-control font-monospace" value="{{ old('serial', $q) }}" maxlength="100">
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="quantity">Cantidad</label>
                    <input type="number" name="quantity" id="quantity" class="form-control" min="0.001" step="0.001" value="{{ old('quantity', 1) }}" required>
                </div>
            @endif

            <div class="col-md-4">
                <label class="form-label" for="customer_party_id">Cliente registrado</label>
                <select name="customer_party_id" id="customer_party_id" class="form-select">
                    <option value="">—</option>
                    @foreach($customers as $c)
                        <option value="{{ $c->id }}" @selected(old('customer_party_id', $selectedItem?->order?->customer_party_id) == $c->id)>{{ $c->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="customer_name">Nombre de quien entrega</label>
                <input type="text" name="customer_name" id="customer_name" class="form-control" maxlength="255"
                       value="{{ old('customer_name', $selectedItem?->order?->customerParty?->name ?? $selectedItem?->order?->customer_name) }}">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="customer_phone">Teléfono para avisar</label>
                <input type="tel" name="customer_phone" id="customer_phone" class="form-control" maxlength="50"
                       value="{{ old('customer_phone', $selectedItem?->order?->customerParty?->phone ?? $selectedItem?->order?->customer_phone) }}">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="failure_description">Falla que reporta el cliente <span class="text-danger">*</span></label>
                <textarea name="failure_description" id="failure_description" class="form-control" rows="3" required minlength="5" maxlength="2000">{{ old('failure_description') }}</textarea>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="received_condition">Estado físico y accesorios entregados</label>
                <textarea name="received_condition" id="received_condition" class="form-control" rows="3" maxlength="2000" placeholder="Ej.: pantalla rayada, con cargador y caja, sin cable">{{ old('received_condition') }}</textarea>
            </div>
            <div class="col-12 d-flex gap-2">
                <button type="submit" class="btn btn-primary">Registrar recepción</button>
                <a href="{{ route('rma.create') }}" class="btn btn-outline-secondary">Buscar otra venta</a>
            </div>
        </form>
    </div>
</div>
@endif
@endsection
