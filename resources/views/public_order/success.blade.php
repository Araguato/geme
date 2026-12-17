@extends('layouts.public')

@section('title', 'Pedido enviado - ' . \App\Models\Setting::get('business_name', config('app.name')))

@section('content')
<section class="py-5">
    <div class="container text-center">
        <div class="py-5">
            <i class="bi bi-check-circle-fill text-success" style="font-size: 4rem;"></i>
            <h1 class="display-6 fw-bold mt-4 mb-3">{{ ($order['is_presupuesto'] ?? false) ? 'Presupuesto' : 'Pedido' }} {{ $order['number'] }} enviado</h1>
            <p class="lead mb-2">Total estimado: $ {{ number_format($order['total'], 2) }}</p>
            @if($order['is_presupuesto'] ?? false)
                <p class="mb-4">Es solo un presupuesto: no reserva mercancía ni genera deuda. Si lo confirma, lo convertimos en pedido.</p>
            @endif
            @if($whatsappUrl)
                <p class="mb-4"><strong>Último paso:</strong> avísanos por WhatsApp para confirmar tu número.</p>
                <a href="{{ $whatsappUrl }}" class="btn btn-success btn-lg" target="_blank" rel="noopener">
                    <i class="bi bi-whatsapp"></i> Avisar por WhatsApp
                </a>
            @else
                <p class="mb-4">Te escribiremos para confirmarlo. Guarda el número de pedido.</p>
            @endif
            @if(!($order['is_presupuesto'] ?? false) && \App\Services\PagoMovil\PagoMovilService::isConfigured())
                <div class="mt-3">
                    <a href="{{ route('public.pagomovil.show', ['orderNumber' => $order['number']]) }}" class="btn btn-outline-primary">
                        <i class="bi bi-phone-flip"></i> Ver datos y reportar Pago Móvil
                    </a>
                </div>
            @endif
            <p class="text-muted mt-4">Todavía no pagues: primero confirmamos disponibilidad, precio y anticipo.</p>
            <a href="{{ route('public.order.index') }}" class="btn btn-link">Hacer otro pedido</a>
        </div>
    </div>
</section>
@endsection
