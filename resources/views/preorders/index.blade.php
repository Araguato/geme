@extends('layout')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0">Pedidos y encargos</h1>
    <div class="d-flex gap-2">
        <a href="{{ route('public.order.index') }}" class="btn btn-outline-secondary btn-sm" target="_blank" rel="noopener">Ver página de pedidos</a>
        <a href="{{ route('preorders.create') }}" class="btn btn-primary btn-sm">Nuevo encargo</a>
    </div>
</div>

@include('preorders._flash')

<ul class="nav nav-tabs mb-3">
    @foreach($tabs as $key => $label)
        <li class="nav-item">
            <a class="nav-link {{ $tab === $key ? 'active' : '' }}" href="{{ route('preorders.index', ['estado' => $key]) }}">
                {{ $label }} <span class="badge bg-secondary">{{ $counts[$key] ?? 0 }}</span>
            </a>
        </li>
    @endforeach
</ul>

<div class="card mb-3">
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Pedido</th>
                    <th>Para el</th>
                    <th>Cliente</th>
                    <th class="text-end">Total</th>
                    <th class="text-end">Abonado</th>
                    <th>Estado</th>
                </tr>
            </thead>
            <tbody>
            @forelse($orders as $o)
                @php
                    [$label, $color] = $o->status === 'pending'
                        ? $o->verificationState((float) $o->paid)
                        : ($o->status === 'completed' ? ['Entregado', 'success'] : ['Cancelado', 'secondary']);
                    $late = $o->status === 'pending' && $o->due_date && $o->due_date->lt(today());
                @endphp
                <tr>
                    <td>
                        <a href="{{ route('preorders.show', $o) }}">{{ $o->order_number }}</a>
                        <div class="small text-muted">{{ ($o->ordered_at ?? $o->created_at)->format('d/m H:i') }} · {{ $o->type === 'online' ? 'Web' : 'Encargo' }} @if($o->is_presupuesto)<span class="badge text-bg-info">Presupuesto</span>@endif</div>
                    </td>
                    <td class="{{ $late ? 'text-danger fw-bold' : '' }}">{{ $o->due_date?->format('d/m/Y') ?? '—' }}</td>
                    <td>{{ $o->customer_name }}<div class="small text-muted">{{ $o->customer_phone }}</div></td>
                    <td class="text-end">$ {{ number_format($o->total, 2) }}</td>
                    <td class="text-end">$ {{ number_format((float) $o->paid, 2) }}</td>
                    <td>
                        <span class="badge text-bg-{{ $color }}">{{ $label }}</span>
                        @if(($o->pending_pagomovil_count ?? 0) > 0)
                            <div class="mt-1">
                                <span class="badge text-bg-warning">
                                    <i class="bi bi-phone-flip"></i> Pago reportado ({{ $o->pending_pagomovil_count }})
                                </span>
                            </div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted py-3">No hay pedidos en esta lista.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($orders->hasPages())
        <div class="card-footer">{{ $orders->links() }}</div>
    @endif
</div>

@if($canSettings)
<div class="card" id="config-whatsapp-pagomovil">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>Configuración de WhatsApp y Pago Móvil (Portal público <code>/pagar</code>)</span>
        <a href="{{ route('public.pagomovil.lookup') }}" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-box-arrow-up-right"></i> Ver portal de pagos
        </a>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('preorders.settings') }}" class="row g-3">
            @csrf
            <div class="col-md-4">
                <label for="business_whatsapp" class="form-label">WhatsApp del negocio</label>
                <input type="tel" id="business_whatsapp" name="business_whatsapp" class="form-control"
                       value="{{ old('business_whatsapp', $whatsapp) }}" placeholder="0414 1234567">
                <div class="form-text">Activa los botones de WhatsApp del catálogo y del pedido enviado.</div>
            </div>
            <div class="col-md-4">
                <label for="pagomovil_bank" class="form-label">Banco receptor (Pago Móvil)</label>
                <select id="pagomovil_bank" name="pagomovil_bank" class="form-select">
                    <option value="">Sin configurar</option>
                    @foreach($banks as $code => $name)
                        <option value="{{ $code }}" @selected(old('pagomovil_bank', $pagoMovil['bank'] ?? '') === $code)>{{ $code }} · {{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label for="pagomovil_document" class="form-label">RIF / Cédula receptor</label>
                <input type="text" id="pagomovil_document" name="pagomovil_document" class="form-control text-uppercase"
                       value="{{ old('pagomovil_document', $pagoMovil['document'] ?? '') }}" placeholder="J123456789">
            </div>
            <div class="col-md-4">
                <label for="pagomovil_phone" class="form-label">Teléfono Pago Móvil receptor</label>
                <input type="tel" id="pagomovil_phone" name="pagomovil_phone" class="form-control"
                       value="{{ old('pagomovil_phone', $pagoMovil['phone'] ?? '') }}" placeholder="0414 1234567">
            </div>
            <div class="col-md-4">
                <label for="pagomovil_holder" class="form-label">Titular / Razón social</label>
                <input type="text" id="pagomovil_holder" name="pagomovil_holder" class="form-control"
                       value="{{ old('pagomovil_holder', $pagoMovil['holder'] ?? '') }}" placeholder="Nombre de la empresa">
            </div>
            <div class="col-md-4">
                <label for="pagomovil_driver" class="form-label">Verificador de Pago Móvil</label>
                <select id="pagomovil_driver" name="pagomovil_driver" class="form-select">
                    @foreach($pagoMovilDrivers as $key => $driverLabel)
                        <option value="{{ $key }}" @selected(old('pagomovil_driver', $pagoMovil['driver'] ?? 'manual') === $key)>{{ $driverLabel }}</option>
                    @endforeach
                </select>
                <div class="form-text">Arquitectura lista para conectar API bancaria (BDV, Mercantil, Banesco, Bancamiga) en Fase 2.</div>
            </div>
            <div class="col-12">
                <button type="submit" class="btn btn-primary btn-sm">Guardar ajustes</button>
            </div>
        </form>
    </div>
</div>
@elseif(!$whatsapp)
    <p class="small text-muted">Falta configurar el WhatsApp del negocio (administrador o supervisor).</p>
@endif
@endsection
