@extends('layout')

@section('content')
@include('rma._flash')

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 mb-0">Garantías y devoluciones</h1>
        <div class="small text-muted">Equipos recibidos por falla, envío al proveedor y resolución para el cliente.</div>
    </div>
    <a href="{{ route('rma.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Recibir equipo</a>
</div>

@php($openTotal = collect(\App\Models\RmaCase::OPEN_STATUSES)->sum(fn ($s) => $counts[$s] ?? 0))
<div class="row g-2 mb-3">
    <div class="col-6 col-md-3">
        <div class="border rounded p-2 h-100">
            <div class="small text-muted">Abiertos</div>
            <div class="fs-4 fw-semibold">{{ $openTotal }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="border rounded p-2 h-100">
            <div class="small text-muted">En el proveedor</div>
            <div class="fs-4 fw-semibold">{{ $counts['at_supplier'] ?? 0 }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="border rounded p-2 h-100">
            <div class="small text-muted">Por entregar al cliente</div>
            <div class="fs-4 fw-semibold">{{ $counts['resolved'] ?? 0 }}</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="border rounded p-2 h-100 {{ $overdue ? 'border-danger' : '' }}">
            <div class="small text-muted">Abiertos hace más de 15 días</div>
            <div class="fs-4 fw-semibold {{ $overdue ? 'text-danger' : '' }}">{{ $overdue }}</div>
        </div>
    </div>
</div>

<form method="GET" class="row g-2 mb-3">
    <div class="col-md-4">
        <select name="status" class="form-select" onchange="this.form.submit()">
            <option value="open" @selected($status === 'open')>Abiertos (recibido, revisión, proveedor)</option>
            @foreach(\App\Models\RmaCase::STATUS_LABELS as $key => $label)
                <option value="{{ $key }}" @selected($status === $key)>{{ $label }} ({{ $counts[$key] ?? 0 }})</option>
            @endforeach
            <option value="all" @selected($status === 'all')>Todos</option>
        </select>
    </div>
    <div class="col-md-6">
        <input type="search" name="q" value="{{ $q }}" class="form-control" placeholder="N° de caso, serial/IMEI, cliente, teléfono o producto">
    </div>
    <div class="col-md-2 d-grid">
        <button class="btn btn-outline-secondary">Buscar</button>
    </div>
</form>

<div class="card">
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead>
                <tr>
                    <th>Caso</th>
                    <th>Recibido</th>
                    <th>Producto / serial</th>
                    <th>Cliente</th>
                    <th>Garantía</th>
                    <th>Estado</th>
                </tr>
            </thead>
            <tbody>
            @forelse($cases as $case)
                <tr>
                    <td><a href="{{ route('rma.show', $case) }}" class="fw-semibold">{{ $case->number }}</a></td>
                    <td>
                        {{ $case->received_at->format('d/m/Y') }}
                        @if($case->isOpen())
                            <div class="small {{ $case->daysOpen() > 15 ? 'text-danger fw-semibold' : 'text-muted' }}">{{ $case->daysOpen() }} día(s)</div>
                        @endif
                    </td>
                    <td>
                        {{ $case->product_name }}
                        @if($case->serial)<div class="small text-muted font-monospace">{{ $case->serial }}</div>@endif
                    </td>
                    <td>
                        {{ $case->customer_name ?: 'Sin nombre' }}
                        @if($case->customer_phone)<div class="small text-muted">{{ $case->customer_phone }}</div>@endif
                    </td>
                    <td><span class="badge text-bg-{{ \App\Models\RmaCase::WARRANTY_COLORS[$case->warranty_status] ?? 'secondary' }}">{{ \App\Models\RmaCase::WARRANTY_LABELS[$case->warranty_status] ?? $case->warranty_status }}</span></td>
                    <td>
                        <span class="badge text-bg-{{ \App\Models\RmaCase::STATUS_COLORS[$case->status] ?? 'secondary' }}">{{ $case->statusLabel() }}</span>
                        @if($case->status === 'at_supplier' && $case->supplier)
                            <div class="small text-muted">{{ $case->supplier->party?->name }}</div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted py-4">No hay casos con ese filtro.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $cases->links() }}</div>
@endsection
