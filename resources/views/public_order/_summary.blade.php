@php
    $total = array_sum(array_column($lines, 'total'));
    $tax = array_sum(array_column($lines, 'tax_amount'));
    $rate = \App\Services\ExchangeRateService::getRateForDate(now());
@endphp
@if($tax > 0)
    <div class="d-flex justify-content-between"><span>IVA incluido en el total</span><span>$ {{ number_format($tax, 2) }}</span></div>
@endif
<div class="d-flex justify-content-between align-items-center border-top pt-3">
    <span class="fw-bold">Total estimado</span>
    <span class="fw-bold text-success fs-5">$ {{ number_format($total, 2) }}</span>
</div>
@if($rate > 0)
    <div class="text-end text-muted small">Bs {{ number_format($total * $rate, 2, ',', '.') }} a la tasa BCV de hoy</div>
@endif
