@extends('layout')

@section('content')
@include('rma._flash')

@php($RMA = \App\Models\RmaCase::class)
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 mb-0">Caso {{ $case->number }}
            <span class="badge text-bg-{{ $RMA::STATUS_COLORS[$case->status] ?? 'secondary' }} align-middle">{{ $case->statusLabel() }}</span>
        </h1>
        <div class="small text-muted">Recibido el {{ $case->received_at->format('d/m/Y H:i') }} por {{ $case->creator?->name ?? '—' }}@if($case->isOpen()) · {{ $case->daysOpen() }} día(s) abierto @endif</div>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('rma.receipt', $case) }}" target="_blank" class="btn btn-outline-secondary btn-sm"><i class="bi bi-printer"></i> Comprobante</a>
        <a href="{{ route('rma.index') }}" class="btn btn-outline-secondary btn-sm">Volver</a>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="card mb-3">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between gap-2">
                    <div>
                        <div class="fw-semibold fs-5">{{ $case->product_name }}</div>
                        @if($case->serial)<div class="font-monospace">Serial/IMEI: {{ $case->serial }}</div>@endif
                        <div class="small text-muted">Cantidad: {{ rtrim(rtrim(number_format($case->quantity, 3, ',', '.'), '0'), ',') }}</div>
                    </div>
                    <div class="text-end">
                        <span class="badge fs-6 text-bg-{{ $RMA::WARRANTY_COLORS[$case->warranty_status] ?? 'secondary' }}">{{ $RMA::WARRANTY_LABELS[$case->warranty_status] ?? $case->warranty_status }}</span>
                        @if($case->warranty_until)<div class="small text-muted">Vence {{ $case->warranty_until->format('d/m/Y') }}</div>@endif
                    </div>
                </div>
                <hr>
                <dl class="row mb-0 small">
                    <dt class="col-sm-4">Venta</dt>
                    <dd class="col-sm-8">
                        @if($case->order)
                            <a href="{{ route('pos.ticket', $case->order) }}">{{ $case->order->order_number }}</a> del {{ $case->order->created_at->format('d/m/Y') }}
                            @if($case->orderItem) · línea $ {{ number_format($case->orderItem->total, 2) }}@endif
                        @else
                            Sin venta registrada
                        @endif
                    </dd>
                    <dt class="col-sm-4">Cliente</dt>
                    <dd class="col-sm-8">{{ $case->customer_name ?: '—' }}@if($case->customer_phone) · {{ $case->customer_phone }}@endif</dd>
                    <dt class="col-sm-4">Falla reportada</dt>
                    <dd class="col-sm-8">{!! nl2br(e($case->failure_description)) !!}</dd>
                    @if($case->received_condition)
                        <dt class="col-sm-4">Estado y accesorios</dt>
                        <dd class="col-sm-8">{!! nl2br(e($case->received_condition)) !!}</dd>
                    @endif
                    @if($case->diagnosis)
                        <dt class="col-sm-4">Diagnóstico</dt>
                        <dd class="col-sm-8">{!! nl2br(e($case->diagnosis)) !!}</dd>
                    @endif
                    @if($case->supplier)
                        <dt class="col-sm-4">Proveedor</dt>
                        <dd class="col-sm-8">
                            {{ $case->supplier->party?->name }}
                            @if($case->supplier_reference) · ref. {{ $case->supplier_reference }}@endif
                            @if($case->supplier_sent_at)<div>Enviado {{ $case->supplier_sent_at->format('d/m/Y') }}</div>@endif
                            @if($case->supplier_result)
                                <div>Respuesta {{ $case->supplier_returned_at?->format('d/m/Y') }}: <strong>{{ $RMA::SUPPLIER_RESULT_LABELS[$case->supplier_result] }}</strong>
                                    @if($case->supplier_credit_amount) ($ {{ number_format($case->supplier_credit_amount, 2) }})@endif</div>
                            @endif
                        </dd>
                    @endif
                    @if($case->resolution)
                        <dt class="col-sm-4">Resolución</dt>
                        <dd class="col-sm-8">
                            <strong>{{ $RMA::RESOLUTION_LABELS[$case->resolution] }}</strong>
                            @if($case->replacement_serial)<div class="font-monospace">Serial entregado: {{ $case->replacement_serial }}</div>@endif
                            @if($case->refund_amount)<div>Reembolso: $ {{ number_format($case->refund_amount, 2) }}@if($case->creditNote) · nota de crédito {{ $case->creditNote->number }}@endif</div>@endif
                            @if($case->defective_disposition)<div>Equipo recibido: {{ $RMA::DISPOSITION_LABELS[$case->defective_disposition] }}</div>@endif
                            @if($case->resolution_notes)<div>{{ $case->resolution_notes }}</div>@endif
                            <div class="text-muted">{{ $case->resolved_at?->format('d/m/Y H:i') }} · {{ $case->resolver?->name }}</div>
                        </dd>
                    @endif
                    @if($case->delivered_at)
                        <dt class="col-sm-4">Entregado</dt>
                        <dd class="col-sm-8">{{ $case->delivered_at->format('d/m/Y H:i') }}</dd>
                    @endif
                </dl>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Historial</div>
            <ul class="list-group list-group-flush">
                @foreach($case->events as $event)
                    <li class="list-group-item small">
                        <div class="d-flex justify-content-between">
                            <strong>{{ $RMA::STATUS_LABELS[$event->to_status] ?? $event->to_status }}</strong>
                            <span class="text-muted">{{ $event->created_at->format('d/m/Y H:i') }} · {{ $event->user?->name ?? '—' }}</span>
                        </div>
                        @if($event->note)<div>{{ $event->note }}</div>@endif
                    </li>
                @endforeach
            </ul>
        </div>
    </div>

    <div class="col-lg-5">
        @if(in_array($case->status, ['received', 'in_review'], true))
            <div class="card mb-3">
                <div class="card-header">Revisión</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('rma.review', $case) }}">
                        @csrf
                        <label class="form-label small" for="diagnosis">Diagnóstico</label>
                        <textarea name="diagnosis" id="diagnosis" class="form-control form-control-sm mb-2" rows="2" maxlength="2000">{{ old('diagnosis', $case->diagnosis) }}</textarea>
                        <button class="btn btn-sm btn-outline-primary">{{ $case->status === 'received' ? 'Pasar a revisión' : 'Guardar diagnóstico' }}</button>
                    </form>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header">Enviar al proveedor</div>
                <div class="card-body">
                    @if($suppliers->isEmpty())
                        <div class="small text-muted">No hay proveedores registrados.</div>
                    @else
                        <form method="POST" action="{{ route('rma.supplier', $case) }}" class="row g-2">
                            @csrf
                            <div class="col-12">
                                <select name="supplier_id" class="form-select form-select-sm" required>
                                    <option value="">Proveedor</option>
                                    @foreach($suppliers as $supplier)
                                        <option value="{{ $supplier->id }}" @selected(old('supplier_id', $case->supplier_id) == $supplier->id)>{{ $supplier->party?->name ?? 'Proveedor #' . $supplier->id }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12"><input type="text" name="supplier_reference" class="form-control form-control-sm" maxlength="255" placeholder="N° de RMA/guía del proveedor (opcional)"></div>
                            <div class="col-12"><input type="text" name="note" class="form-control form-control-sm" maxlength="1000" placeholder="Nota (opcional)"></div>
                            <div class="col-12"><button class="btn btn-sm btn-outline-warning">Marcar como enviado</button></div>
                        </form>
                    @endif
                </div>
            </div>

            <div class="card mb-3 border-primary">
                <div class="card-header">Resolver para el cliente</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('rma.resolve', $case) }}" id="resolve-form"
                          onsubmit="return confirm('¿Registrar esta resolución? Los cambios de inventario y dinero no se pueden deshacer desde aquí.');">
                        @csrf
                        @foreach($RMA::RESOLUTION_LABELS as $key => $label)
                            @php($disabled = $key === 'refund' && (!$canRefund || !$case->orderItem || $maxRefund <= 0))
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="resolution" id="res-{{ $key }}" value="{{ $key }}" @checked(old('resolution') === $key) @disabled($disabled) required>
                                <label class="form-check-label" for="res-{{ $key }}">{{ $label }}
                                    @if($key === 'refund' && $disabled)
                                        <span class="small text-muted">— {{ !$case->orderItem ? 'requiere venta registrada' : (!$canRefund ? 'solo admin/supervisor' : 'ya reembolsado') }}</span>
                                    @endif
                                </label>
                            </div>
                        @endforeach

                        <div class="mt-2 d-none" data-for="replace">
                            <label class="form-label small" for="replacement_serial">Serial/IMEI de la unidad entregada @if($case->product?->requires_serial)<span class="text-danger">*</span>@endif</label>
                            <input type="text" name="replacement_serial" id="replacement_serial" class="form-control form-control-sm font-monospace" maxlength="100" value="{{ old('replacement_serial') }}">
                            <div class="form-text">Sale 1 unidad del inventario. La garantía sigue con la fecha de la venta original.</div>
                        </div>

                        <div class="mt-2 d-none" data-for="refund">
                            <div class="row g-2">
                                <div class="col-6">
                                    <label class="form-label small" for="refund_amount">Monto ($)</label>
                                    <input type="number" step="0.01" min="0.01" max="{{ $maxRefund }}" name="refund_amount" id="refund_amount" class="form-control form-control-sm" value="{{ old('refund_amount', $maxRefund) }}">
                                    <div class="form-text">Máx. $ {{ number_format($maxRefund, 2) }} (IVA incluido).</div>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small" for="refund_method">Se devuelve por</label>
                                    <select name="refund_method" id="refund_method" class="form-select form-select-sm">
                                        <option value="cash">Efectivo</option>
                                        <option value="pagomovil">Pago móvil</option>
                                        <option value="transfer">Transferencia</option>
                                        <option value="punto">Punto de venta</option>
                                        <option value="card">Tarjeta</option>
                                        <option value="other">Otro</option>
                                    </select>
                                </div>
                            </div>
                            <div class="form-text">Se emite una nota de crédito interna, entra al libro de ventas y el dinero sale de tu caja abierta.</div>
                        </div>

                        <div class="mt-2 d-none" data-for="replace refund">
                            <label class="form-label small" for="disposition">¿Qué pasa con el equipo recibido?</label>
                            <select name="disposition" id="disposition" class="form-select form-select-sm">
                                @foreach($RMA::DISPOSITION_LABELS as $key => $label)
                                    <option value="{{ $key }}" @selected(old('disposition') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <label class="form-label small mt-2" for="notes">Nota (obligatoria si se rechaza)</label>
                        <textarea name="notes" id="notes" class="form-control form-control-sm mb-2" rows="2" maxlength="1000">{{ old('notes') }}</textarea>
                        <button class="btn btn-sm btn-primary">Registrar resolución</button>
                    </form>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-body">
                    <form method="POST" action="{{ route('rma.cancel', $case) }}" onsubmit="return confirm('¿Cancelar el caso?');">
                        @csrf
                        <label class="form-label small" for="cancel-reason">Cancelar caso (registro erróneo, el cliente desistió…)</label>
                        <div class="input-group input-group-sm">
                            <input type="text" name="reason" id="cancel-reason" class="form-control" minlength="5" maxlength="500" required placeholder="Motivo">
                            <button class="btn btn-outline-danger">Cancelar</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        @if($case->status === 'at_supplier')
            <div class="card mb-3 border-warning">
                <div class="card-header">Respuesta del proveedor</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('rma.supplier-return', $case) }}" class="row g-2">
                        @csrf
                        <div class="col-12">
                            <select name="supplier_result" id="supplier_result" class="form-select form-select-sm" required>
                                <option value="">¿Qué hizo el proveedor?</option>
                                @foreach($RMA::SUPPLIER_RESULT_LABELS as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12"><input type="number" step="0.01" min="0.01" name="supplier_credit_amount" class="form-control form-control-sm" placeholder="Monto de la nota de crédito del proveedor ($)"></div>
                        <div class="col-12"><input type="text" name="note" class="form-control form-control-sm" maxlength="1000" placeholder="Nota (opcional)"></div>
                        <div class="col-12">
                            <button class="btn btn-sm btn-warning">Registrar y volver a revisión</button>
                            <div class="form-text">Después decides la resolución para el cliente.</div>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        @if($case->status === 'resolved')
            <div class="card mb-3 border-success">
                <div class="card-header">Entregar al cliente</div>
                <div class="card-body">
                    <form method="POST" action="{{ route('rma.deliver', $case) }}">
                        @csrf
                        <input type="text" name="note" class="form-control form-control-sm mb-2" maxlength="1000" placeholder="Nota (quién retiró, observaciones)">
                        <button class="btn btn-sm btn-success">Marcar como entregado</button>
                    </form>
                </div>
            </div>
        @endif
    </div>
</div>

<script>
(function () {
    const form = document.getElementById('resolve-form');
    if (!form) return;
    function sync() {
        const value = form.querySelector('input[name="resolution"]:checked')?.value;
        form.querySelectorAll('[data-for]').forEach(el => {
            el.classList.toggle('d-none', !el.dataset.for.split(' ').includes(value));
        });
    }
    form.addEventListener('change', sync);
    sync();
})();
</script>
@endsection
