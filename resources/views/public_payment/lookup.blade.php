@extends('layouts.public')

@section('title', 'Reportar Pago Móvil - ' . $businessName)

@section('content')
<section class="hero">
    <div class="container text-center">
        <h1 class="display-6 fw-bold mb-2"><i class="bi bi-phone-flip"></i> Comprobar / Reportar Pago Móvil</h1>
        <p class="lead mb-0">Consulta el saldo de tu pedido en bolívares (BCV) y reporta tu referencia de Pago Móvil sin crear cuenta.</p>
    </div>
</section>

<section class="py-5 bg-light flex-grow-1">
    <div class="container">
        <div class="row justify-content-center g-4">
            <div class="col-lg-5">
                <div class="card border-0 shadow-sm">
                    <div class="card-body p-4">
                        <h2 class="h5 mb-3">1. Ubica tu pedido</h2>

                        @if($errors->any())
                            <div class="alert alert-danger">
                                <ul class="mb-0">
                                    @foreach($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <form method="POST" action="{{ route('public.pagomovil.find') }}">
                            @csrf
                            <div class="d-none" aria-hidden="true">
                                <input type="text" name="website" tabindex="-1" autocomplete="off">
                            </div>

                            <div class="mb-3">
                                <label for="order_number" class="form-label">Número de pedido *</label>
                                <input type="text" id="order_number" name="order_number" class="form-control text-uppercase"
                                       value="{{ old('order_number', $prefillOrder) }}"
                                       placeholder="Ej: WEB-A1B2C3D4" required autofocus>
                            </div>

                            <div class="mb-3">
                                <label for="customer_document" class="form-label">Cédula o RIF del pedido *</label>
                                <input type="text" id="customer_document" name="customer_document" class="form-control text-uppercase"
                                       value="{{ old('customer_document') }}"
                                       placeholder="Ej: V12345678" required>
                                <div class="form-text">Lo pedimos por tu privacidad para proteger los datos de tu pedido.</div>
                            </div>

                            <button type="submit" class="btn btn-success w-100">
                                <i class="bi bi-search"></i> Consultar pedido y reportar pago
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            @if($configured)
                <div class="col-lg-5">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body p-4">
                            <h2 class="h5 mb-3"><i class="bi bi-bank text-success"></i> Datos Pago Móvil de {{ $businessName }}</h2>
                            <p class="small text-muted">Si aún no has realizado el Pago Móvil, usa estos datos oficiales del comercio:</p>
                            <dl class="row mb-0 small">
                                <dt class="col-4 text-muted">Banco</dt>
                                <dd class="col-8 fw-semibold">{{ $merchant['bank'] }} · {{ $merchant['bank_name'] }}</dd>
                                <dt class="col-4 text-muted">RIF / Cédula</dt>
                                <dd class="col-8 fw-semibold">{{ $merchant['document'] }}</dd>
                                <dt class="col-4 text-muted">Teléfono</dt>
                                <dd class="col-8 fw-semibold">{{ $merchant['phone'] }}</dd>
                                @if($merchant['holder'])
                                    <dt class="col-4 text-muted">Titular</dt>
                                    <dd class="col-8">{{ $merchant['holder'] }}</dd>
                                @endif
                            </dl>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>
</section>
@endsection
