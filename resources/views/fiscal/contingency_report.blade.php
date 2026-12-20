@extends('layout')

@section('content')
<div class="geme-panel">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 d-print-none">
        <div>
            <a href="{{ route('fiscal-documents.index', ['status' => 'contingency']) }}" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Volver
            </a>
            <a href="{{ route('fiscal-documents.contingency-report', ['scope' => $scope === 'all' ? 'pending' : 'all']) }}" class="btn btn-sm btn-outline-primary">
                {{ $scope === 'all' ? 'Ver solo pendientes por remitir' : 'Ver todas las contingencias' }}
            </a>
        </div>
        <button class="btn btn-sm btn-dark" onclick="window.print()">
            <i class="bi bi-printer"></i> Imprimir / Guardar PDF
        </button>
    </div>

    <div class="border rounded p-3 mb-3">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
            <div>
                <h1 class="h4 mb-1">Relación de Facturas Emitidas en Contingencia (Talonario)</h1>
                <div class="small text-muted">Providencia Administrativa SNAT/2026/00093 · Soporte para remisión al SENIAT / Imprenta Digital</div>
            </div>
            <div class="text-end small">
                <div><strong>Emitido:</strong> {{ $generatedAt->format('d/m/Y H:i') }}</div>
                <div><strong>Alcance:</strong> {{ $scope === 'all' ? 'Todas las contingencias' : 'Pendientes por remitir' }}</div>
            </div>
        </div>
        <hr class="my-2">
        <div class="row small">
            <div class="col-md-6"><strong>Contribuyente:</strong> {{ $companyName }}</div>
            <div class="col-md-3"><strong>RIF:</strong> {{ $companyTaxId ?: 'No registrado' }}</div>
            <div class="col-md-3"><strong>Régimen:</strong> {{ $fiscalRegime }}</div>
            @if($companyAddress)
                <div class="col-12 mt-1"><strong>Domicilio fiscal:</strong> {{ $companyAddress }}</div>
            @endif
        </div>
    </div>

    @php
        $sumTotalUsd = 0.0;
        $sumTotalBs = 0.0;
        $sumTaxBs = 0.0;
    @endphp

    <div class="table-responsive">
        <table class="table table-bordered table-sm align-middle small">
            <thead class="table-light">
                <tr>
                    <th>#</th>
                    <th>Fecha / Hora</th>
                    <th>Factura (Talonario)</th>
                    <th>N° Control</th>
                    <th>Adquirente / RIF</th>
                    <th class="text-end">Total USD</th>
                    <th class="text-end">Tasa BCV</th>
                    <th class="text-end">Base + Exento Bs</th>
                    <th class="text-end">IVA Bs</th>
                    <th class="text-end">Total Bs</th>
                    <th>Estado remisión</th>
                </tr>
            </thead>
            <tbody>
                @forelse($docs as $idx => $doc)
                    @php
                        $order = $doc->order;
                        $payload = $doc->payload ?: ($order ? \App\Services\Fiscal\FiscalPayloadBuilder::build($order) : []);
                        $rate = (float) ($doc->exchange_rate ?: ($order?->exchange_rate ?: 0));
                        $totalUsd = (float) ($payload['total'] ?? ($order?->total ?? 0));
                        $taxUsd = (float) ($payload['tax_total'] ?? ($order?->tax ?? 0));
                        $subUsd = round($totalUsd - $taxUsd, 2);
                        $totalBs = $rate > 0 ? round($totalUsd * $rate, 2) : 0.0;
                        $taxBs = $rate > 0 ? round($taxUsd * $rate, 2) : 0.0;
                        $subBs = round($totalBs - $taxBs, 2);
                        $sumTotalUsd += $totalUsd;
                        $sumTotalBs += $totalBs;
                        $sumTaxBs += $taxBs;
                    @endphp
                    <tr>
                        <td>{{ $idx + 1 }}</td>
                        <td>{{ ($doc->issued_at ?? $order?->created_at)?->format('d/m/Y H:i') }}</td>
                        <td class="fw-semibold">{{ $doc->invoice_number }}</td>
                        <td>{{ $doc->control_number }}</td>
                        <td>
                            {{ $payload['buyer']['name'] ?? 'CONSUMIDOR FINAL' }}
                            @if(!empty($payload['buyer']['tax_id']))
                                <div class="text-muted">{{ $payload['buyer']['tax_id'] }}</div>
                            @endif
                        </td>
                        <td class="text-end">{{ number_format($totalUsd, 2) }}</td>
                        <td class="text-end">{{ $rate > 0 ? number_format($rate, 4, ',', '.') : '—' }}</td>
                        <td class="text-end">{{ number_format($subBs, 2, ',', '.') }}</td>
                        <td class="text-end">{{ number_format($taxBs, 2, ',', '.') }}</td>
                        <td class="text-end fw-semibold">{{ number_format($totalBs, 2, ',', '.') }}</td>
                        <td>
                            @if($doc->reported_at)
                                Remitida {{ $doc->reported_at->format('d/m/Y H:i') }}
                            @else
                                Pendiente (vence {{ $doc->reportDueAt()?->format('d/m/Y') }})
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="11" class="text-center text-muted py-3">No hay facturas de contingencia en este alcance.</td>
                    </tr>
                @endforelse
            </tbody>
            @if($docs->isNotEmpty())
                <tfoot>
                    <tr class="fw-bold table-light">
                        <td colspan="5" class="text-end">Totales ({{ $docs->count() }} documento(s)):</td>
                        <td class="text-end">{{ number_format($sumTotalUsd, 2) }}</td>
                        <td></td>
                        <td class="text-end">{{ number_format(round($sumTotalBs - $sumTaxBs, 2), 2, ',', '.') }}</td>
                        <td class="text-end">{{ number_format($sumTaxBs, 2, ',', '.') }}</td>
                        <td class="text-end">{{ number_format($sumTotalBs, 2, ',', '.') }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</div>

<style>
    @media print {
        .d-print-none, nav, header, footer { display: none !important; }
        .geme-panel { border: none !important; box-shadow: none !important; padding: 0 !important; }
    }
</style>
@endsection
