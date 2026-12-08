@extends('layout')

@section('content')
@php($RMA = \App\Models\RmaCase::class)
@php($company = \App\Models\Setting::get('company_name') ?: \App\Models\Setting::get('business_name'))
<div class="row justify-content-center">
    <div class="col-md-9 col-lg-7">
        <div class="d-flex justify-content-end gap-2 mb-2 no-print">
            <a href="{{ route('rma.show', $case) }}" class="btn btn-sm btn-outline-secondary">Volver al caso</a>
            <button class="btn btn-sm btn-primary" onclick="window.print()"><i class="bi bi-printer"></i> Imprimir</button>
        </div>
        <div class="card" id="rma-receipt">
            <div class="card-body">
                <div class="text-center mb-3">
                    @if($company)<h5 class="mb-0">{{ $company }}</h5>@endif
                    @if($tax = \App\Models\Setting::get('company_tax_id'))<div class="small">RIF {{ $tax }}</div>@endif
                    @if($phone = \App\Models\Setting::get('company_phone'))<div class="small">Tel. {{ $phone }}</div>@endif
                    <div class="fw-bold mt-2">COMPROBANTE DE RECEPCIÓN EN GARANTÍA</div>
                    <div class="fs-5 fw-bold">{{ $case->number }}</div>
                    <div class="small">Recibido el {{ $case->received_at->format('d/m/Y H:i') }} por {{ $case->creator?->name }}</div>
                </div>

                <table class="table table-sm small mb-3">
                    <tr><th style="width: 35%">Cliente</th><td>{{ $case->customer_name ?: '—' }}@if($case->customer_phone) · {{ $case->customer_phone }}@endif</td></tr>
                    <tr><th>Producto</th><td>{{ $case->product_name }} (cant. {{ rtrim(rtrim(number_format($case->quantity, 3, ',', '.'), '0'), ',') }})</td></tr>
                    @if($case->serial)<tr><th>Serial/IMEI</th><td class="font-monospace">{{ $case->serial }}</td></tr>@endif
                    <tr><th>Venta</th><td>{{ $case->order?->order_number ?? 'Sin venta registrada' }}@if($case->order) del {{ $case->order->created_at->format('d/m/Y') }}@endif</td></tr>
                    <tr><th>Garantía</th><td>{{ $RMA::WARRANTY_LABELS[$case->warranty_status] ?? $case->warranty_status }}@if($case->warranty_until) (vence {{ $case->warranty_until->format('d/m/Y') }})@endif</td></tr>
                    <tr><th>Falla reportada</th><td>{!! nl2br(e($case->failure_description)) !!}</td></tr>
                    <tr><th>Estado y accesorios</th><td>{!! nl2br(e($case->received_condition ?: 'No indicado')) !!}</td></tr>
                    <tr><th>Estado del caso</th><td>{{ $case->statusLabel() }}</td></tr>
                    @if($case->resolution)
                        <tr><th>Resolución</th><td>
                            {{ $RMA::RESOLUTION_LABELS[$case->resolution] }}
                            @if($case->replacement_serial) · serial entregado {{ $case->replacement_serial }}@endif
                            @if($case->refund_amount) · reembolso $ {{ number_format($case->refund_amount, 2) }}@endif
                            @if($case->resolution_notes)<div>{{ $case->resolution_notes }}</div>@endif
                        </td></tr>
                    @endif
                    @if($case->delivered_at)
                        <tr><th>Entregado al cliente</th><td>{{ $case->delivered_at->format('d/m/Y H:i') }}</td></tr>
                    @endif
                </table>

                <p class="small mb-4">
                    Presente este comprobante para retirar el equipo. La garantía no cubre daños por mal uso, golpes, humedad,
                    alteraciones o sellos rotos. La revisión puede requerir envío al proveedor.
                </p>

                <div class="row text-center small mt-5">
                    <div class="col-6"><div class="border-top pt-1">Firma del cliente</div></div>
                    <div class="col-6"><div class="border-top pt-1">Recibido por</div></div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    @media print {
        .no-print, nav, .navbar, footer { display: none !important; }
        #rma-receipt { border: none !important; }
    }
</style>
@endsection
