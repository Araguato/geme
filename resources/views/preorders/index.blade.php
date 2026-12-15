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
                    <td><span class="badge text-bg-{{ $color }}">{{ $label }}</span></td>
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
<div class="card">
    <div class="card-body">
        <form method="POST" action="{{ route('preorders.settings') }}" class="row g-2 align-items-end">
            @csrf
            <div class="col-md-5">
                <label for="business_whatsapp" class="form-label">WhatsApp del negocio</label>
                <input type="tel" id="business_whatsapp" name="business_whatsapp" class="form-control"
                       value="{{ old('business_whatsapp', $whatsapp) }}" placeholder="0414 1234567">
                <div class="form-text">Activa los botones de WhatsApp del catálogo y del pedido enviado.</div>
            </div>
            <div class="col-auto"><button type="submit" class="btn btn-outline-primary">Guardar</button></div>
        </form>
    </div>
</div>
@elseif(!$whatsapp)
    <p class="small text-muted">Falta configurar el WhatsApp del negocio (administrador o supervisor).</p>
@endif
@endsection
