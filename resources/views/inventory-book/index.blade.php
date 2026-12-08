@extends('layout')

@section('content')
@include('rma._flash')
@php
    $q = fn ($v) => (rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',') ?: '0');
    $m = fn ($v) => number_format((float) $v, 2, ',', '.');
    $t = $book['totals'];
    $cols = ['initial' => 'Existencia inicial', 'entrada' => 'Entradas', 'salida' => 'Salidas', 'retiro' => 'Retiros', 'autoconsumo' => 'Autoconsumo', 'final' => 'Existencia final'];
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
    <div>
        <h1 class="h4 mb-0">Libro de entradas y salidas de inventario</h1>
        <div class="small text-muted">Registro mensual por producto (art. 177 del Reglamento de la LISR). Montos en Bs a la tasa BCV del día de cada movimiento.</div>
    </div>
    <form method="GET" class="d-flex gap-2 align-items-end">
        <div>
            <label for="period" class="form-label small mb-0">Mes</label>
            <input type="month" id="period" name="period" value="{{ $period }}" class="form-control form-control-sm" max="{{ now()->format('Y-m') }}">
        </div>
        <button class="btn btn-sm btn-primary">Ver</button>
    </form>
</div>

<div class="d-flex flex-wrap gap-2 mb-3">
    <a class="btn btn-sm btn-outline-secondary" target="_blank" href="{{ route('inventory-book.print', ['period' => $period]) }}"><i class="bi bi-printer"></i> Imprimir / PDF</a>
    <a class="btn btn-sm btn-outline-secondary" target="_blank" href="{{ route('inventory-book.print', ['period' => $period, 'detalle' => 1]) }}"><i class="bi bi-printer"></i> Imprimir con detalle</a>
    <a class="btn btn-sm btn-outline-success" href="{{ route('inventory-book.csv', ['period' => $period]) }}"><i class="bi bi-file-earmark-spreadsheet"></i> Excel (resumen)</a>
    <a class="btn btn-sm btn-outline-success" href="{{ route('inventory-book.csv-detail', ['period' => $period]) }}"><i class="bi bi-file-earmark-spreadsheet"></i> Excel (movimientos)</a>
</div>

@if($closure)
    <div class="alert {{ $verification['intact'] ? 'alert-success' : 'alert-danger' }}" id="closure-status">
        <div><strong>Mes cerrado</strong> el {{ $closure->closed_at->format('d/m/Y H:i') }} por {{ $closure->closedBy?->name }}. Se muestra la copia congelada del cierre.</div>
        <div class="small font-monospace">Huella SHA-256: {{ $closure->hash }}</div>
        @if($verification['intact'])
            <div class="small">Verificación: los movimientos y tasas actuales producen exactamente el mismo libro.</div>
        @else
            <div class="small fw-semibold">
                @if(!$verification['stored_ok'])
                    ¡La copia guardada del cierre no coincide con su huella! Fue alterada fuera del sistema.
                @else
                    Los movimientos o las tasas de este mes cambiaron después del cierre:
                @endif
            </div>
            @if($verification['differences'])
                <ul class="small mb-0">
                    @foreach(array_slice($verification['differences'], 0, 15) as $d)
                        <li>{{ $d['name'] }}: existencia final {{ $d['final_qty_closed'] === null ? '—' : $q($d['final_qty_closed']) }} → {{ $d['final_qty_now'] === null ? '—' : $q($d['final_qty_now']) }}; Bs {{ $d['final_bs_closed'] === null ? '—' : $m($d['final_bs_closed']) }} → {{ $d['final_bs_now'] === null ? '—' : $m($d['final_bs_now']) }}</li>
                    @endforeach
                </ul>
            @endif
        @endif
        @if($canReopen)
            <form method="POST" action="{{ route('inventory-book.reopen', $closure) }}" class="row g-2 mt-1">
                @csrf
                <div class="col-md-8"><input name="reopen_reason" class="form-control form-control-sm" required minlength="10" maxlength="500" placeholder="Motivo de la reapertura (queda en la auditoría)"></div>
                <div class="col-md-4"><button class="btn btn-sm btn-outline-danger w-100">Reabrir el mes</button></div>
            </form>
        @endif
    </div>
@else
    @foreach($book['warnings'] as $w)
        <div class="alert alert-{{ $w['level'] }} py-2 small">{{ $w['text'] }}</div>
    @endforeach
    @if($canClose && \Carbon\Carbon::parse($book['to'])->endOfDay()->isPast())
        <form method="POST" action="{{ route('inventory-book.close') }}" class="d-flex flex-wrap align-items-center gap-2 mb-3"
              onsubmit="return confirm('¿Cerrar el libro de {{ $period }}? Se guardará una copia con huella digital.');">
            @csrf
            <input type="hidden" name="period" value="{{ $period }}">
            @if(collect($book['warnings'])->contains('level', 'danger'))
                <label class="small"><input type="checkbox" name="confirm_warnings" value="1"> Cerrar a pesar de los avisos graves</label>
            @endif
            <button class="btn btn-sm btn-dark"><i class="bi bi-lock"></i> Cerrar el mes</button>
            <span class="small text-muted">Congela el libro y le pone una huella SHA-256; cualquier cambio posterior se detecta.</span>
        </form>
    @elseif(!\Carbon\Carbon::parse($book['to'])->endOfDay()->isPast())
        <div class="small text-muted mb-3">Mes en curso: el libro se podrá cerrar cuando termine.</div>
    @endif
@endif

<div class="row g-2 mb-3">
    @foreach($cols as $key => $label)
        <div class="col-6 col-md-2">
            <div class="border rounded p-2 h-100">
                <div class="small text-muted">{{ $label }}</div>
                <div class="fw-semibold">Bs {{ $m($t[$key]['bs']) }}</div>
                <div class="small text-muted">USD {{ $m($t[$key]['usd']) }}</div>
            </div>
        </div>
    @endforeach
</div>
<div class="small text-muted mb-2">
    Tasa BCV al {{ \Carbon\Carbon::parse($book['to'])->format('d/m/Y') }}: {{ number_format((float) $book['closing_rate'], 4, ',', '.') }} Bs/USD ·
    Existencia final a esa tasa: Bs {{ $m($t['final_bs_closing']) }} (diferencia cambiaria Bs {{ $m($t['exchange_difference_bs']) }}).
</div>

<div class="table-responsive">
    <table class="table table-sm table-bordered small align-middle" id="inventory-book-table">
        <thead class="table-light">
            <tr>
                <th rowspan="2">Código</th><th rowspan="2">Producto</th><th rowspan="2">Unidad</th>
                @foreach($cols as $label)<th colspan="2" class="text-center">{{ $label }}</th>@endforeach
            </tr>
            <tr>@foreach($cols as $label)<th class="text-end">Cant.</th><th class="text-end">Bs</th>@endforeach</tr>
        </thead>
        <tbody>
            @forelse($book['rows'] as $r)
                <tr>
                    <td class="font-monospace">{{ $r['code'] }}</td>
                    <td>
                        {{ $r['name'] }}
                        @if(count($r['categories']) > 0)
                            <div class="text-muted" style="font-size: .75em">
                                @foreach($r['categories'] as $c => $v){{ \App\Services\InventoryBook\MovementClassifier::label($c) }}: {{ $q($v['qty']) }}@if(!$loop->last) · @endif @endforeach
                            </div>
                        @endif
                    </td>
                    <td>{{ $r['unit'] }}</td>
                    @foreach(array_keys($cols) as $key)
                        <td class="text-end {{ $key === 'final' && $r['final']['qty'] < 0 ? 'text-danger fw-semibold' : '' }}">{{ $q($r[$key]['qty']) }}</td>
                        <td class="text-end">{{ $m($r[$key]['bs']) }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="15" class="text-center text-muted">No hay existencias ni movimientos en este mes.</td></tr>
            @endforelse
        </tbody>
        <tfoot class="table-light fw-semibold">
            <tr>
                <td colspan="3">Totales</td>
                @foreach(array_keys($cols) as $key)<td></td><td class="text-end">{{ $m($t[$key]['bs']) }}</td>@endforeach
            </tr>
        </tfoot>
    </table>
</div>

@if($history->count() > 0)
    <h2 class="h6 mt-4">Historial de cierres de {{ $period }}</h2>
    <ul class="small">
        @foreach($history as $h)
            <li>
                Cerrado {{ $h->closed_at->format('d/m/Y H:i') }} por {{ $h->closedBy?->name }} · <span class="font-monospace">{{ substr($h->hash, 0, 16) }}…</span>
                @if($h->reopened_at) — reabierto {{ $h->reopened_at->format('d/m/Y H:i') }} por {{ $h->reopenedBy?->name }}: {{ $h->reopen_reason }}@endif
            </li>
        @endforeach
    </ul>
@endif

<p class="small text-muted mt-3">
    Las transferencias entre depósitos no se incluyen porque no cambian la existencia de la empresa. Los productos marcados como servicio
    o sin control de inventario no aparecen. Confirma con tu contador el formato que exige tu caso.
</p>
@endsection
