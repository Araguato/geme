@extends('layout')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1>Libro Electrónico — {{ $entryType === 'entrada' ? 'Compras' : 'Ventas' }}</h1>
    <div>
        <a href="{{ route('fiscal-ledger.tax-report') }}" class="btn btn-outline-primary me-2">Resumen de impuestos</a>
        <a href="{{ route('fiscal-ledger.export-xml', ['entry_type' => $entryType, 'period' => $period]) }}" class="btn btn-success">
            <i class="bi bi-download"></i> Descargar XML SENIAT
        </a>
    </div>
</div>

@if(\App\Services\Fiscal\OperationMode::isPreFiscal())
    <div class="alert alert-warning">
        <strong>Modo Pre-fiscal activo:</strong> estos registros son solo de control interno mientras el comercio esté en etapa informal. Al formalizar tu empresa ante el SENIAT, realiza la activación fiscal desde cero para iniciar tus libros oficiales desde el documento #1.
    </div>
@endif

<div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
        <strong>Contribuyente:</strong> {{ $companyName }}@if($companyTaxId) (RIF {{ $companyTaxId }})@endif — Período {{ $period }} · <strong>Moneda legal: Bolívares (Bs.)</strong>
    </div>
    <div>
        @if(($integrity['valid'] ?? true))
            <span class="badge bg-success"><i class="bi bi-shield-check"></i> Cadena SHA-256 íntegra ({{ $integrity['checked'] ?? 0 }} registros)</span>
        @else
            <span class="badge bg-danger"><i class="bi bi-shield-exclamation"></i> Integridad rota en asiento #{{ $integrity['broken_id'] }}</span>
        @endif
    </div>
</div>

@if(($missingRateCount ?? 0) > 0)
    <div class="alert alert-warning">
        <strong>Atención:</strong> {{ $missingRateCount }} registro(s) en moneda extranjera no tienen tasa BCV guardada y aparecen con 0,00 Bs. Revisa la sincronización BCV para ese período.
    </div>
@endif

<form method="GET" action="{{ route('fiscal-ledger.index') }}" class="row g-2 align-items-end mb-3">
    <input type="hidden" name="entry_type" value="{{ $entryType }}">
    <div class="col-md-3">
        <label class="form-label">Período</label>
        <select name="period" class="form-select" onchange="this.form.submit()">
            @foreach($periods as $p)
                <option value="{{ $p }}" {{ $p === $period ? 'selected' : '' }}>{{ $p }}</option>
            @endforeach
            @if(!$periods->contains($period))
                <option value="{{ $period }}" selected>{{ $period }}</option>
            @endif
        </select>
    </div>
    <div class="col-md-3">
        <label class="form-label">Libro</label>
        <select name="entry_type" class="form-select" onchange="this.form.submit()">
            <option value="entrada" {{ $entryType === 'entrada' ? 'selected' : '' }}>Libro de Compras</option>
            <option value="salida" {{ $entryType === 'salida' ? 'selected' : '' }}>Libro de Ventas</option>
        </select>
    </div>
    <div class="col-md-4">
        <label class="form-label">Buscar</label>
        <input type="text" name="search" class="form-control" value="{{ $search ?? '' }}" placeholder="RIF, nombre, número, control...">
    </div>
    <div class="col-md-2">
        <button type="submit" class="btn btn-outline-secondary w-100">Filtrar</button>
    </div>
</form>

<div class="table-responsive">
    <table class="table table-striped table-sm">
        <thead class="table-dark">
            <tr>
                <th>Fecha</th>
                <th>Tipo</th>
                <th>Número</th>
                <th>Control</th>
                <th>RIF</th>
                <th>Nombre</th>
                <th class="text-end">Origen / Tasa</th>
                <th class="text-end">Total Bs</th>
                <th class="text-end">Exento Bs</th>
                <th class="text-end">Base Bs</th>
                <th class="text-end">%</th>
                <th class="text-end">IVA Bs</th>
                <th class="text-end">Ret. Bs</th>
                <th>Hash</th>
            </tr>
        </thead>
        <tbody>
            @forelse($entries as $entry)
                <tr class="{{ $entry->isCreditNote() ? 'table-danger' : '' }}">
                    <td>{{ $entry->document_date?->format('d/m/Y') }}</td>
                    <td>
                        {{ $entry->document_type }}
                        @if($entry->affected_document_number)
                            <div class="small text-muted">Ref: {{ $entry->affected_document_number }}</div>
                        @endif
                    </td>
                    <td>{{ $entry->document_number }}</td>
                    <td>{{ $entry->control_number }}</td>
                    <td>{{ $entry->partner_tax_id }}</td>
                    <td>{{ Str::limit($entry->partner_name, 30) }}</td>
                    <td class="text-end small text-muted">
                        {{ $entry->currency ?: 'USD' }} {{ number_format($entry->signedAmount('total_amount'), 2) }}
                        @if(!$entry->isBolivares())
                            <div>{{ $entry->exchange_rate ? number_format($entry->exchange_rate, 4, ',', '.') : 'Sin tasa' }}</div>
                        @endif
                    </td>
                    <td class="text-end">{{ number_format($entry->amountInBs('total_amount', true), 2, ',', '.') }}</td>
                    <td class="text-end">{{ number_format($entry->amountInBs('exempt_amount', true), 2, ',', '.') }}</td>
                    <td class="text-end">{{ number_format($entry->amountInBs('taxable_amount', true), 2, ',', '.') }}</td>
                    <td class="text-end">{{ number_format((float) $entry->tax_rate, 2) }}</td>
                    <td class="text-end">{{ number_format($entry->amountInBs('tax_amount', true), 2, ',', '.') }}</td>
                    <td class="text-end">{{ number_format($entry->amountInBs('withholding_amount', true), 2, ',', '.') }}</td>
                    <td><code class="small">{{ Str::limit($entry->fiscal_hash, 12) }}</code></td>
                </tr>
            @empty
                <tr>
                    <td colspan="14" class="text-center text-muted">No hay registros para este período.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot class="table-group-divider">
            <tr>
                <th colspan="7">Totales netos del período (Bs.)</th>
                <th class="text-end">{{ number_format($totalsBs['total'] ?? 0, 2, ',', '.') }}</th>
                <th class="text-end">{{ number_format($totalsBs['exempt'] ?? 0, 2, ',', '.') }}</th>
                <th class="text-end">{{ number_format($totalsBs['taxable'] ?? 0, 2, ',', '.') }}</th>
                <th></th>
                <th class="text-end">{{ number_format($totalsBs['tax'] ?? 0, 2, ',', '.') }}</th>
                <th class="text-end">{{ number_format($totalsBs['withholding'] ?? 0, 2, ',', '.') }}</th>
                <th></th>
            </tr>
        </tfoot>
    </table>
</div>

{{ $entries->withQueryString()->links() }}
@endsection
