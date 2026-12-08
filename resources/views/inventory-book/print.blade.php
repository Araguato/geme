@php
    $q = fn ($v) => (rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',') ?: '0');
    $m = fn ($v) => number_format((float) $v, 2, ',', '.');
    $t = $book['totals'];
    $cols = ['initial' => 'Exist. inicial', 'entrada' => 'Entradas', 'salida' => 'Salidas', 'retiro' => 'Retiros', 'autoconsumo' => 'Autoconsumo', 'final' => 'Exist. final'];
    $from = \Carbon\Carbon::parse($book['from']);
    $to = \Carbon\Carbon::parse($book['to']);
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Libro de inventario {{ $period }} — {{ $company['name'] }}</title>
    <style>
        @page { size: A4 landscape; margin: 12mm 10mm 14mm; @bottom-right { content: "Folio " counter(page, decimal-leading-zero); } }
        @page :first { counter-increment: page {{ $startFolio }}; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 8.5pt; color: #000; margin: 0; }
        header { display: flex; justify-content: space-between; border-bottom: 1.5px solid #000; padding-bottom: 4px; margin-bottom: 6px; }
        h1 { font-size: 11pt; margin: 0; }
        h2 { font-size: 9.5pt; margin: 12px 0 4px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 0.5px solid #555; padding: 2px 3px; }
        th { background: #eee; font-weight: bold; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .r { text-align: right; white-space: nowrap; }
        .muted { color: #444; font-size: 7.5pt; }
        .sign { margin-top: 28px; display: flex; gap: 60px; }
        .sign div { border-top: 0.5px solid #000; width: 220px; text-align: center; padding-top: 2px; }
        .toolbar { padding: 8px; background: #f4f4f4; margin-bottom: 8px; }
        @media print { .toolbar { display: none; } }
    </style>
</head>
<body>
<div class="toolbar">
    <button onclick="window.print()">Imprimir / Guardar como PDF</button>
    <form method="GET" style="display:inline">
        <input type="hidden" name="period" value="{{ $period }}">
        @if($detail)<input type="hidden" name="detalle" value="1">@endif
        <label>Primer folio <input type="number" name="folio" min="1" value="{{ $startFolio }}" style="width:70px"></label>
        <button>Aplicar</button>
    </form>
    <span class="muted">Si el libro anterior terminó en el folio N, empieza este en N+1.</span>
</div>

<header>
    <div>
        <h1>REGISTRO DE ENTRADAS Y SALIDAS DE INVENTARIO</h1>
        <div>{{ $company['name'] }} · RIF {{ $company['rif'] ?: '—' }}</div>
        @if($company['address'])<div class="muted">{{ $company['address'] }}</div>@endif
    </div>
    <div style="text-align:right">
        <div><strong>Período:</strong> {{ $from->format('d/m/Y') }} al {{ $to->format('d/m/Y') }}</div>
        <div>Tasa BCV al cierre: {{ number_format((float) $book['closing_rate'], 4, ',', '.') }} Bs/USD</div>
        <div class="muted">Valores en Bs a la tasa BCV del día de cada movimiento</div>
        @if($closure)<div class="muted">Cerrado {{ $closure->closed_at->format('d/m/Y H:i') }} · SHA-256 {{ substr($closure->hash, 0, 24) }}…</div>@else<div class="muted">Libro no cerrado (borrador)</div>@endif
    </div>
</header>

<table>
    <thead>
        <tr>
            <th rowspan="2">Código</th><th rowspan="2">Descripción</th><th rowspan="2">Und.</th>
            @foreach($cols as $label)<th colspan="2">{{ $label }}</th>@endforeach
            <th rowspan="2">Costo unit. USD</th>
        </tr>
        <tr>@foreach($cols as $label)<th>Cant.</th><th>Bs</th>@endforeach</tr>
    </thead>
    <tbody>
        @foreach($book['rows'] as $r)
            <tr>
                <td>{{ $r['code'] }}</td><td>{{ $r['name'] }}</td><td>{{ $r['unit'] }}</td>
                @foreach(array_keys($cols) as $key)<td class="r">{{ $q($r[$key]['qty']) }}</td><td class="r">{{ $m($r[$key]['bs']) }}</td>@endforeach
                <td class="r">{{ number_format((float) $r['unit_cost_usd'], 4, ',', '.') }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <th colspan="3" style="text-align:left">TOTALES Bs</th>
            @foreach(array_keys($cols) as $key)<th></th><th class="r">{{ $m($t[$key]['bs']) }}</th>@endforeach
            <th></th>
        </tr>
        <tr>
            <th colspan="3" style="text-align:left">Totales USD</th>
            @foreach(array_keys($cols) as $key)<th></th><th class="r">{{ $m($t[$key]['usd']) }}</th>@endforeach
            <th></th>
        </tr>
    </tfoot>
</table>
<p class="muted">
    Existencia final valorada a la tasa del cierre: Bs {{ $m($t['final_bs_closing']) }} · Diferencia cambiaria: Bs {{ $m($t['exchange_difference_bs']) }}.
    Transferencias entre depósitos excluidas. {{ count($book['rows']) }} productos.
</p>

@if($detail)
    <h2>Detalle de movimientos del período</h2>
    <table>
        <thead>
            <tr><th>Fecha</th><th>Código</th><th>Producto</th><th>Tipo</th><th>Documento</th><th>Cant.</th><th>Costo USD</th><th>Tasa</th><th>Total Bs</th><th>Usuario</th></tr>
        </thead>
        <tbody>
            @foreach($detail as $d)
                <tr>
                    <td>{{ $d['date'] }}</td><td>{{ $d['code'] }}</td><td>{{ $d['product'] }}</td>
                    <td>{{ $d['category'] }}@if($d['notes'])<div class="muted">{{ $d['notes'] }}</div>@endif</td>
                    <td>{{ $d['document'] }}</td>
                    <td class="r">{{ $q($d['qty']) }}</td><td class="r">{{ $m($d['total_usd']) }}</td>
                    <td class="r">{{ number_format((float) $d['rate'], 4, ',', '.') }}</td><td class="r">{{ $m($d['total_bs']) }}</td>
                    <td>{{ $d['user'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

<div class="sign">
    <div>Elaborado por</div>
    <div>Revisado (Contador)</div>
</div>
</body>
</html>
