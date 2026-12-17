@extends('layout')

@section('content')
@php
    $pending = $order->status === 'pending';
    [$label, $color] = $pending
        ? $order->verificationState($paid)
        : ($order->status === 'completed' ? ['Entregado', 'success'] : ['Cancelado', 'secondary']);
    $bs = fn ($usd) => $rate > 0 ? 'Bs ' . number_format($usd * $rate, 2, ',', '.') : '';
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0">{{ $order->order_number }} <span class="badge text-bg-{{ $color }}">{{ $label }}</span></h1>
    <a href="{{ route('preorders.index') }}" class="btn btn-outline-secondary btn-sm">Volver a pedidos</a>
</div>

@include('preorders._flash')

@if($pending && !$hasShift && !$order->is_presupuesto)
    <div class="alert alert-warning">Para registrar abonos o entregar, <a href="{{ route('pos.index') }}">abre tu turno de caja</a>.</div>
@endif
@if($order->is_presupuesto && $pending)
    <div class="alert alert-info">Este pedido llegó como <strong>presupuesto</strong>: el cliente pidió precio sin comprometerse. Confírmalo con el cliente y conviértelo en pedido.</div>
@endif

<div class="row g-3 mb-3">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-body">
                <h2 class="h6">{{ $order->customer_name }}</h2>
                <p class="mb-1">Teléfono: {{ $order->customer_phone ?: '—' }} · Cédula/RIF: {{ $order->customer_document ?: '—' }}</p>
                <p class="mb-1">Entrega: {{ $order->deliveryInfo?->address ?? '—' }} {{ $order->deliveryInfo?->city }}</p>
                <p class="mb-2">Fecha deseada: {{ $order->due_date?->format('d/m/Y') ?? 'sin fecha' }}
                    · Pedido el {{ ($order->ordered_at ?? $order->created_at)->format('d/m/Y H:i') }}</p>
                @if($order->notes)<p class="mb-2"><strong>Detalles:</strong> {{ $order->notes }}</p>@endif
                @if($order->void_reason)<p class="mb-2"><strong>Motivo de cancelación:</strong> {{ $order->void_reason }}</p>@endif
                <div class="d-flex flex-wrap gap-2">
                    @if($whatsappUrl)
                        <a href="{{ $whatsappUrl }}" class="btn btn-success btn-sm" target="_blank" rel="noopener">Escribir por WhatsApp</a>
                    @endif
                    @if($pending && !$order->is_presupuesto && !empty($pagoMovilPortalUrl))
                        <button type="button" class="btn btn-outline-secondary btn-sm"
                                onclick="navigator.clipboard?.writeText(@js($pagoMovilPortalUrl)).then(() => { this.textContent = 'Enlace de pago copiado'; })">
                            <i class="bi bi-phone-flip"></i> Copiar enlace de pago
                        </button>
                    @endif
                    @if($pending && !$order->phone_confirmed_at)
                        <form method="POST" action="{{ route('preorders.phone', $order) }}">
                            @csrf
                            <button type="submit" class="btn btn-outline-primary btn-sm">Confirmar teléfono</button>
                        </form>
                    @endif
                    @if($pending && $order->is_presupuesto)
                        <form method="POST" action="{{ route('preorders.convert', $order) }}">
                            @csrf
                            <button type="submit" class="btn btn-primary btn-sm">Convertir en pedido</button>
                        </form>
                    @endif
                    @if($order->status === 'completed')
                        <a href="{{ route('pos.ticket', $order) }}" class="btn btn-outline-primary btn-sm">Ver venta</a>
                    @endif
                </div>
                @if($pending && !$order->phone_confirmed_at)
                    <p class="small text-muted mt-2 mb-0">Confirma el teléfono cuando el cliente te escriba o responda desde ese número.</p>
                @endif
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between"><span>Total</span><strong>$ {{ number_format($order->total, 2) }}</strong></div>
                <div class="d-flex justify-content-between"><span>Abonado</span><strong>$ {{ number_format($paid, 2) }}</strong></div>
                <div class="d-flex justify-content-between fs-5 border-top mt-2 pt-2"><span>Pendiente</span>
                    <strong>$ {{ number_format($order->status === 'cancelled' ? 0 : $balance, 2) }}</strong></div>
                @if($pending && $balance > 0)<div class="text-end text-muted">{{ $bs($balance) }}</div>@endif
            </div>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">Productos</div>
    <form method="POST" action="{{ route('preorders.update', $order) }}">
        @csrf @method('PUT')
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Producto</th><th style="width:130px">Cantidad</th><th style="width:150px">Precio $</th><th class="text-end">IVA</th><th class="text-end">Total</th></tr></thead>
                <tbody>
                @foreach($order->items as $item)
                    <tr>
                        <td>{{ $item->name }}</td>
                        @if($pending)
                            <td><input type="number" step="0.001" min="0" class="form-control form-control-sm" aria-label="Cantidad"
                                       name="items[{{ $item->id }}][quantity]" value="{{ (float) $item->quantity }}"></td>
                            <td><input type="number" step="0.01" min="0" class="form-control form-control-sm" aria-label="Precio"
                                       name="items[{{ $item->id }}][unit_price]" value="{{ (float) $item->unit_price }}"
                                       @readonly(!$canManage && !$item->product?->is_price_change_allowed)></td>
                        @else
                            <td>{{ (float) $item->quantity }}</td>
                            <td>{{ number_format($item->unit_price, 2) }}</td>
                        @endif
                        <td class="text-end">{{ number_format($item->tax_amount, 2) }}</td>
                        <td class="text-end">$ {{ number_format($item->total, 2) }}</td>
                    </tr>
                @endforeach
                @if($pending)
                    <tr>
                        <td>
                            <select name="new[product_id]" class="form-select form-select-sm" aria-label="Agregar producto">
                                <option value="">Agregar producto…</option>
                                @foreach($products as $p)
                                    <option value="{{ $p->id }}">{{ $p->name }} — $ {{ number_format($p->price, 2) }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td><input type="number" step="0.001" min="0.001" name="new[quantity]" class="form-control form-control-sm" placeholder="Cant." aria-label="Cantidad nueva"></td>
                        <td><input type="number" step="0.01" min="0" name="new[unit_price]" class="form-control form-control-sm" placeholder="De lista" aria-label="Precio nuevo"></td>
                        <td></td><td></td>
                    </tr>
                @endif
                </tbody>
            </table>
        </div>
        @if($pending)
            <div class="card-body row g-2 border-top">
                <div class="col-md-3">
                    <label class="form-label">Fecha de entrega</label>
                    <input type="date" name="due_date" class="form-control" value="{{ $order->due_date?->toDateString() }}">
                </div>
                <div class="col-md-9">
                    <label class="form-label">Detalles</label>
                    <input type="text" name="notes" class="form-control" value="{{ $order->notes }}">
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-outline-primary btn-sm">Guardar cambios</button>
                    <span class="small text-muted">Cantidad 0 quita el producto.</span>
                </div>
            </div>
        @endif
    </form>
</div>

@if($order->pagoMovilReports->isNotEmpty())
<div class="card mb-3 border-warning">
    <div class="card-header bg-warning-subtle text-dark d-flex justify-content-between align-items-center">
        <span><i class="bi bi-phone-flip"></i> Pagos Móviles reportados por el cliente</span>
        <span class="badge text-bg-dark">{{ $order->pagoMovilReports->where('status', 'pending')->count() }} pendiente(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th>Pagador / Banco</th>
                    <th>Referencia</th>
                    <th class="text-end">Monto Bs</th>
                    <th>Estado</th>
                    <th class="text-end">Acción</th>
                </tr>
            </thead>
            <tbody>
            @foreach($order->pagoMovilReports as $rep)
                @php
                    [$repLabel, $repColor] = $rep->statusBadge();
                @endphp
                <tr>
                    <td class="small">{{ $rep->payment_date?->format('d/m/Y') }}</td>
                    <td class="small">
                        <div class="fw-semibold">{{ $rep->bankName() }}</div>
                        <div class="text-muted">{{ $rep->payer_document }} · {{ $rep->payer_phone }}</div>
                        @if($rep->notes)<div class="text-muted fst-italic">{{ $rep->notes }}</div>@endif
                    </td>
                    <td class="fw-semibold">{{ $rep->reference }}</td>
                    <td class="text-end">
                        <div class="fw-semibold">Bs {{ number_format($rep->amount_bs, 2, ',', '.') }}</div>
                        @if($rep->amount_usd)
                            <div class="small text-muted">≈ $ {{ number_format($rep->amount_usd, 2) }}</div>
                        @endif
                    </td>
                    <td>
                        <span class="badge text-bg-{{ $repColor }}">{{ $repLabel }}</span>
                        @if($rep->verifier_message)
                            <div class="small text-muted">{{ $rep->verifier_message }}</div>
                        @endif
                    </td>
                    <td class="text-end">
                        @if($rep->isPending() && $pending)
                            <div class="d-flex flex-wrap justify-content-end gap-1">
                                <form method="POST" action="{{ route('preorders.pagomovil.approve', [$order, $rep]) }}" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-success btn-sm" @disabled(!$hasShift)
                                            title="{{ $hasShift ? 'Confirmar que llegó al banco y abonar en tu caja' : 'Abre tu turno de caja primero' }}">
                                        <i class="bi bi-check2"></i> Confirmar en caja
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('preorders.pagomovil.reject', [$order, $rep]) }}" class="d-inline-flex gap-1">
                                    @csrf
                                    <input type="text" name="reason" class="form-control form-control-sm" style="width: 150px;"
                                           placeholder="Motivo rechazo" required>
                                    <button type="submit" class="btn btn-outline-danger btn-sm">Rechazar</button>
                                </form>
                            </div>
                        @else
                            <span class="small text-muted">{{ $rep->reviewed_at?->format('d/m H:i') ?? '—' }}</span>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

@if($order->payments->isNotEmpty())
<div class="card mb-3">
    <div class="card-header">Cobros</div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead><tr><th>Fecha</th><th>Forma</th><th>Banco / referencia</th><th>Pagador</th><th class="text-end">Bs</th><th class="text-end">$</th></tr></thead>
            <tbody>
            @foreach($order->payments as $p)
                <tr>
                    <td>{{ $p->created_at->format('d/m H:i') }}</td>
                    <td>{{ $methods[$p->method] ?? $p->method }}</td>
                    <td>{{ $p->payer_bank ? ($banks[$p->payer_bank] ?? $p->payer_bank) . ' · ' : '' }}{{ $p->reference }}</td>
                    <td>{{ $p->payer_document }} {{ $p->payer_phone }}</td>
                    <td class="text-end">{{ $p->amount_bs !== null ? number_format($p->amount_bs, 2, ',', '.') : '—' }}</td>
                    <td class="text-end">{{ number_format($p->amount, 2) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

@if($pending)
    @if($balance > 0)
    <div class="card mb-3">
        <div class="card-header">Registrar abono</div>
        <div class="card-body">
            <form method="POST" action="{{ route('preorders.payment', $order) }}" class="row g-2">
                @csrf
                @include('preorders._payment_fields', ['prefix' => 'abono_'])
                <div class="col-md-4">
                    <label class="form-label" for="amount">Monto recibido (en la moneda elegida)</label>
                    <input type="number" step="0.01" min="0.01" name="amount" id="amount" class="form-control" value="{{ old('amount') }}" required>
                </div>
                <div class="col-12"><button type="submit" class="btn btn-primary" @disabled(!$hasShift)>Registrar abono</button></div>
            </form>
        </div>
    </div>
    @endif

    <div class="card mb-3 border-success">
        <div class="card-header">Entregar {{ $balance > 0 ? 'y cobrar el saldo' : '' }}</div>
        <div class="card-body">
            <form method="POST" action="{{ route('preorders.deliver', $order) }}" class="row g-2"
                  onsubmit="return confirm('¿Entregar el pedido? Se descontará el inventario y quedará como venta.');">
                @csrf
                @if($balance > 0)
                    <div class="col-12">Se cobrará el saldo completo: <strong>$ {{ number_format($balance, 2) }}</strong> {{ $bs($balance) ? '(' . $bs($balance) . ')' : '' }}</div>
                    @include('preorders._payment_fields', ['prefix' => 'entrega_'])
                @endif
                <div class="col-md-4">
                    <label class="form-label">Documento</label>
                    <select name="document_kind" class="form-select">
                        <option value="factura">Factura</option>
                        <option value="nota_entrega">Nota de entrega (facturar después)</option>
                    </select>
                </div>
                <div class="col-12"><button type="submit" class="btn btn-success" @disabled(!$hasShift)>Entregar</button></div>
            </form>
        </div>
    </div>

    @if($paid <= 0 || $canManage)
    <details class="card mb-3">
        <summary class="card-header">Cancelar pedido</summary>
        <div class="card-body">
            @if($paid > 0)
                <div class="alert alert-warning">
                    Se anotará la devolución de $ {{ number_format($paid, 2) }} en tu caja, por la misma forma de pago.
                    Devuelve el dinero al cliente: GEME no mueve fondos. Cuántos bolívares corresponden lo decides según tu política.
                </div>
            @endif
            <form method="POST" action="{{ route('preorders.cancel', $order) }}" class="row g-2"
                  onsubmit="return confirm('¿Cancelar este pedido?');">
                @csrf
                <div class="col-md-8"><input type="text" name="reason" class="form-control" placeholder="Motivo" required minlength="5" aria-label="Motivo"></div>
                <div class="col-auto"><button type="submit" class="btn btn-outline-danger">Cancelar pedido</button></div>
            </form>
        </div>
    </details>
    @endif
@endif
@endsection

@push('scripts')
<script>
document.querySelectorAll('.pay-method').forEach(function (select) {
    const bank = select.closest('form').querySelector('.bank-fields');
    const toggle = function () { bank.hidden = !['pagomovil', 'transfer'].includes(select.value); };
    select.addEventListener('change', toggle);
    toggle();
});
</script>
@endpush
