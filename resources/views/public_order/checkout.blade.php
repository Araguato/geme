@extends('layouts.public')

@section('title', 'Enviar pedido - ' . \App\Models\Setting::get('business_name', config('app.name')))

@section('content')
<section class="py-5">
    <div class="container">
        <h1 class="h3 mb-4">Enviar pedido</h1>
        @if($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        <div class="row g-4">
            <div class="col-lg-7">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title mb-3">Tus datos</h5>
                        <form action="{{ route('public.order.store') }}" method="POST" class="row g-3">
                            @csrf
                            <div class="col-12">
                                <label for="customer_name" class="form-label">Nombre completo *</label>
                                <input type="text" id="customer_name" name="customer_name" class="form-control" value="{{ old('customer_name') }}" autocomplete="name" required>
                            </div>
                            <div class="col-md-6">
                                <label for="customer_document" class="form-label">Cédula o RIF *</label>
                                <input type="text" id="customer_document" name="customer_document" class="form-control" value="{{ old('customer_document') }}" placeholder="V12345678" required>
                            </div>
                            <div class="col-md-6">
                                <label for="customer_phone" class="form-label">WhatsApp *</label>
                                <input type="tel" id="customer_phone" name="customer_phone" class="form-control" value="{{ old('customer_phone') }}" placeholder="0414 1234567" autocomplete="tel" required>
                            </div>
                            <div class="col-12">
                                <label for="customer_email" class="form-label">Correo (opcional)</label>
                                <input type="email" id="customer_email" name="customer_email" class="form-control" value="{{ old('customer_email') }}" autocomplete="email">
                            </div>
                            <div class="col-md-6">
                                <label for="delivery_method" class="form-label">Entrega *</label>
                                <select id="delivery_method" name="delivery_method" class="form-select">
                                    <option value="pickup" @selected(old('delivery_method', 'pickup') === 'pickup')>Retiro en tienda</option>
                                    <option value="delivery" @selected(old('delivery_method') === 'delivery')>Entrega a domicilio (a convenir)</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="due_date" class="form-label">¿Para cuándo? (opcional)</label>
                                <input type="date" id="due_date" name="due_date" class="form-control" min="{{ today()->toDateString() }}" value="{{ old('due_date') }}">
                            </div>
                            <div class="col-md-8 address-field">
                                <label for="address" class="form-label">Dirección</label>
                                <input type="text" id="address" name="address" class="form-control" value="{{ old('address') }}" autocomplete="street-address">
                            </div>
                            <div class="col-md-4 address-field">
                                <label for="city" class="form-label">Zona</label>
                                <input type="text" id="city" name="city" class="form-control" value="{{ old('city') }}">
                            </div>
                            <div class="col-12">
                                <label for="instructions" class="form-label">Detalles (sabor, mensaje, modelo…)</label>
                                <textarea id="instructions" name="instructions" rows="2" class="form-control">{{ old('instructions') }}</textarea>
                            </div>

                            {{-- Campo trampa contra envíos automáticos --}}
                            <div style="position:absolute;left:-9999px" aria-hidden="true">
                                <label for="website">No llenar</label>
                                <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
                            </div>

                            <div class="col-12">
                                <div class="form-check">
                                    <input type="checkbox" class="form-check-input" id="privacy" name="privacy" value="1" required @checked(old('privacy'))>
                                    <label class="form-check-label" for="privacy">Acepto la <a href="{{ route('legal.privacy') }}" target="_blank" rel="noopener">política de privacidad</a>. *</label>
                                </div>
                                <div class="form-check">
                                    <input type="checkbox" class="form-check-input" id="marketing_opt_in" name="marketing_opt_in" value="1" @checked(old('marketing_opt_in'))>
                                    <label class="form-check-label" for="marketing_opt_in">Quiero recibir ofertas por WhatsApp.</label>
                                </div>
                            </div>

                            @if($turnstile)
                                <div class="col-12"><div class="cf-turnstile" data-sitekey="{{ $turnstile }}"></div></div>
                            @endif

                            <div class="col-12 d-flex justify-content-between">
                                <a href="{{ route('public.cart') }}" class="btn btn-outline-secondary">Volver</a>
                                <button type="submit" name="submit" value="pedido" class="btn btn-success btn-lg">Enviar pedido</button>
                                <button type="submit" name="submit" value="presupuesto" class="btn btn-outline-secondary btn-lg">Solo pedir presupuesto</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title mb-3">Resumen</h5>
                        <ul class="list-group list-group-flush mb-3">
                            @foreach($lines as $line)
                                <li class="list-group-item d-flex justify-content-between align-items-start">
                                    <div>
                                        <div class="fw-semibold">{{ $line['name'] }}</div>
                                        <small class="text-muted">{{ (float) $line['quantity'] }} x $ {{ number_format($line['unit_price'], 2) }}</small>
                                    </div>
                                    <span class="fw-bold">$ {{ number_format($line['total'], 2) }}</span>
                                </li>
                            @endforeach
                        </ul>
                        @include('public_order._summary')
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection

@push('scripts')
@if($turnstile)
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
@endif
<script>
(function () {
    const method = document.getElementById('delivery_method');
    const toggle = function () {
        const home = method.value === 'delivery';
        document.querySelectorAll('.address-field').forEach(el => el.hidden = !home);
        document.getElementById('address').required = home;
    };
    method.addEventListener('change', toggle);
    toggle();
})();
</script>
@endpush
