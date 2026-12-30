@extends('layout')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex align-items-center gap-2">
        <h1 class="h3 mb-0">Caja / Turno de caja</h1>
        @if($activeShift)
            <span class="badge bg-success">Turno abierto</span>
        @else
            <span class="badge bg-secondary">Sin turno abierto</span>
        @endif
    </div>
    <a href="{{ route('pos.index') }}" class="btn btn-sm btn-primary">
        <i class="bi bi-cart3 me-1"></i>Ir al TPV
    </a>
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

@if(!$activeShift)
    <div class="card mb-4">
        <div class="card-body">
            <h5 class="card-title mb-3">Abrir turno de caja</h5>
            @if($salesLocations->isEmpty())
                <div class="alert alert-warning mb-3">
                    No hay ubicaciones de venta configuradas.
                    @if(auth()->user()?->hasRole('admin'))
                        <a href="{{ route('sales-locations.create') }}">Crea una ubicación</a> para poder abrir el turno.
                    @else
                        Pide a un administrador que configure una ubicación de venta.
                    @endif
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
                    <button type="submit" class="btn btn-primary w-100" @if($salesLocations->isEmpty()) disabled @endif>
                        <i class="bi bi-unlock me-1"></i>Abrir caja
                    </button>
                </div>
            </form>
        </div>
    </div>
@else
    <div class="card mb-4">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <strong>Turno abierto</strong>
                <span class="text-body-secondary ms-2">
                    Ubicación: <strong>{{ $activeShift->salesLocation?->name ?? 'Sin ubicación' }}</strong>
                    @if($activeShift->opened_at)
                        · Apertura: {{ $activeShift->opened_at->format('d/m/Y H:i') }}
                    @endif
                </span>
            </div>
            <span class="small text-body-secondary">Fondo inicial: <strong>$ {{ number_format((float) $activeShift->opening_amount, 2) }}</strong></span>
        </div>
        <div class="card-body">
            @if($totalReceived > 0 || $casheaFinanced > 0)
                <h6 class="mb-2">Desglose de ingresos del turno</h6>
                <div class="row g-2 small mb-4">
                    <div class="col-6 col-md-3">
                        <div class="p-2 rounded border" style="background: rgba(148, 163, 184, 0.08);">
                            <div class="text-body-secondary">Dólares físicos</div>
                            <div class="fw-semibold">$ {{ number_format($paymentSummary['cash'] ?? 0, 2) }}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-2 rounded border" style="background: rgba(148, 163, 184, 0.08);">
                            <div class="text-body-secondary">Efectivo Bs</div>
                            <div class="fw-semibold">Bs {{ number_format($cashBsTotal ?? 0, 2, ',', '.') }}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-2 rounded border" style="background: rgba(148, 163, 184, 0.08);">
                            <div class="text-body-secondary">Punto</div>
                            <div class="fw-semibold">$ {{ number_format(($paymentSummary['card'] ?? 0) + ($paymentSummary['punto'] ?? 0), 2) }}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-2 rounded border" style="background: rgba(148, 163, 184, 0.08);">
                            <div class="text-body-secondary">PagoMóvil / Transf.</div>
                            <div class="fw-semibold">$ {{ number_format(($paymentSummary['pagomovil'] ?? 0) + ($paymentSummary['transfer'] ?? 0), 2) }}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-2 rounded border" style="background: rgba(148, 163, 184, 0.08);">
                            <div class="text-body-secondary">Cashea inicial</div>
                            <div class="fw-semibold">$ {{ number_format($casheaInitial, 2) }}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-2 rounded border" style="background: rgba(148, 163, 184, 0.08);">
                            <div class="text-body-secondary">Cashea financiado</div>
                            <div class="fw-semibold">$ {{ number_format($casheaFinanced, 2) }}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-2 rounded border" style="background: rgba(148, 163, 184, 0.14);">
                            <div class="text-body-secondary">Total recibido</div>
                            <div class="fw-bold">$ {{ number_format($totalReceived, 2) }}</div>
                        </div>
                    </div>
                </div>
                <hr>
            @endif

            <h6 class="mb-1">Cierre de caja</h6>
            <p class="small text-body-secondary mb-3">
                Cuenta cada forma de pago al terminar el turno; GEME compara contra lo esperado y calcula la diferencia.
            </p>
            <form action="{{ route('cash-shifts.close') }}" method="POST" class="row g-3" onsubmit="return confirm('¿Confirmas el cierre de este turno de caja?')">
                @csrf
                <div class="col-6 col-md-4">
                    <label class="form-label">Efectivo $ <span class="text-body-secondary small">(esperado $ {{ number_format($expected['cash'], 2) }})</span></label>
                    <input type="number" step="0.01" min="0" name="counted_cash" class="form-control" placeholder="Contado">
                </div>
                <div class="col-6 col-md-4">
                    <label class="form-label">Efectivo Bs <span class="text-body-secondary small">(esperado Bs {{ number_format($expected['cash_bs'], 2, ',', '.') }})</span></label>
                    <input type="number" step="0.01" min="0" name="counted_cash_bs" class="form-control" placeholder="Contado">
                </div>
                <div class="col-6 col-md-4">
                    <label class="form-label">Punto <span class="text-body-secondary small">(esperado $ {{ number_format($expected['punto'], 2) }})</span></label>
                    <input type="number" step="0.01" min="0" name="counted_punto" class="form-control" placeholder="Contado">
                </div>
                <div class="col-6 col-md-4">
                    <label class="form-label">PagoMóvil/Transf. <span class="text-body-secondary small">(esperado $ {{ number_format($expected['pagomovil'], 2) }})</span></label>
                    <input type="number" step="0.01" min="0" name="counted_pagomovil" class="form-control" placeholder="Contado">
                </div>
                <div class="col-6 col-md-4">
                    <label class="form-label">Cashea inicial <span class="text-body-secondary small">(esperado $ {{ number_format($expected['cashea'], 2) }})</span></label>
                    <input type="number" step="0.01" min="0" name="counted_cashea" class="form-control" placeholder="Contado">
                </div>
                <div class="col-6 col-md-4">
                    <label class="form-label">Otro <span class="text-body-secondary small">(esperado $ {{ number_format($expected['other'], 2) }})</span></label>
                    <input type="number" step="0.01" min="0" name="counted_other" class="form-control" placeholder="Contado">
                </div>
                <div class="col-12 d-flex justify-content-end">
                    <button type="submit" class="btn btn-warning px-4">
                        <i class="bi bi-lock me-1"></i>Cerrar caja
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif

@if($canManageAllShifts)
    @if($openShifts->isNotEmpty())
        <div class="card mb-4">
            <div class="card-header">Turnos abiertos actualmente</div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Usuario</th>
                            <th>Ubicación</th>
                            <th>Apertura</th>
                            <th class="text-end">Fondo inicial</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($openShifts as $shift)
                            <tr>
                                <td>{{ $shift->user?->name ?? 'Usuario #' . $shift->user_id }}</td>
                                <td>{{ $shift->salesLocation?->name ?? 'Sin ubicación' }}</td>
                                <td>{{ $shift->opened_at?->format('d/m/Y H:i') ?? '—' }}</td>
                                <td class="text-end">$ {{ number_format((float) $shift->opening_amount, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if($recentShifts->isNotEmpty())
        <div class="card">
            <div class="card-header">Últimos cierres de caja</div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Usuario</th>
                            <th>Ubicación</th>
                            <th>Cierre</th>
                            <th class="text-end">Diferencia</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($recentShifts as $shift)
                            <tr>
                                <td>{{ $shift->user?->name ?? 'Usuario #' . $shift->user_id }}</td>
                                <td>{{ $shift->salesLocation?->name ?? 'Sin ubicación' }}</td>
                                <td>{{ $shift->closed_at?->format('d/m/Y H:i') ?? '—' }}</td>
                                <td class="text-end">
                                    @if($shift->difference === null)
                                        <span class="text-body-secondary">Sin conteo</span>
                                    @elseif(abs((float) $shift->difference) <= 0.005)
                                        <span class="badge bg-success">Cuadró</span>
                                    @else
                                        <span class="badge {{ $shift->difference > 0 ? 'bg-info text-dark' : 'bg-danger' }}">
                                            $ {{ number_format((float) $shift->difference, 2) }}
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endif
@endsection
