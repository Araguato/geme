<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @php
        $businessName = trim((string) \App\Models\Setting::get('business_name', config('app.name', 'Tu negocio'))) ?: 'Tu negocio';
        $companyName = trim((string) \App\Models\Setting::get('company_name', $businessName)) ?: $businessName;
        $rawLogo = trim((string) \App\Models\Setting::get('theme_logo_url', ''));
        $publicLogoUrl = $rawLogo !== ''
            ? (str_starts_with($rawLogo, 'http://') || str_starts_with($rawLogo, 'https://') ? $rawLogo : url($rawLogo))
            : asset('logo-quorisk.jpg');
        $publicWhatsapp = trim((string) \App\Models\Setting::get('business_whatsapp', ''));
    @endphp
    <title>@yield('title', $businessName)</title>
    <link rel="icon" href="{{ $publicLogoUrl }}">
    @yield('meta')
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        .hero { background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); color: white; padding: 3rem 0; }
        .product-card { transition: transform .15s ease, box-shadow .15s ease; }
        .product-card:hover { transform: translateY(-4px); box-shadow: 0 10px 25px rgba(0,0,0,.1); }
    </style>
    @stack('styles')
</head>
<body class="d-flex flex-column min-vh-100">
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container">
            <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="{{ url('/') }}">
                <img src="{{ $publicLogoUrl }}" alt="{{ $businessName }}" style="height: 32px; width: 32px; object-fit: cover; border-radius: 50%;">
                {{ $businessName }}
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navMenu">
                <ul class="navbar-nav ms-auto align-items-lg-center">
                    <li class="nav-item"><a class="nav-link" href="{{ route('catalog.index') }}">Catálogo</a></li>
                    <li class="nav-item"><a class="nav-link" href="{{ route('public.order.index') }}">Hacer pedido</a></li>
                    @if(\App\Services\PagoMovil\PagoMovilService::isConfigured())
                        <li class="nav-item"><a class="nav-link" href="{{ route('public.pagomovil.lookup') }}"><i class="bi bi-phone-flip"></i> Reportar pago</a></li>
                    @endif
                    @if($publicWhatsapp)
                        <li class="nav-item">
                            <a class="nav-link text-success-emphasis" href="https://wa.me/{{ $publicWhatsapp }}" target="_blank" rel="noopener">
                                <i class="bi bi-whatsapp"></i> WhatsApp
                            </a>
                        </li>
                    @endif
                    <li class="nav-item">
                        <a class="nav-link position-relative" href="{{ route('public.cart') }}" aria-label="Ver pedido">
                            <i class="bi bi-cart3"></i>
                            @php $cartCount = count(session('cart', [])); @endphp
                            @if($cartCount > 0)
                                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                                    {{ $cartCount }}
                                </span>
                            @endif
                        </a>
                    </li>
                    @auth
                        <li class="nav-item"><a class="nav-link" href="{{ url('/inicio') }}">Mi cuenta</a></li>
                    @else
                        <li class="nav-item"><a class="nav-link" href="{{ route('login') }}">Iniciar sesión</a></li>
                    @endauth
                </ul>
            </div>
        </div>
    </nav>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show rounded-0 mb-0" role="alert">
            <div class="container">{{ session('success') }}</div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show rounded-0 mb-0" role="alert">
            <div class="container">{{ session('error') }}</div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <main class="flex-grow-1">
        @yield('content')
    </main>

    <footer class="bg-light border-top py-4 mt-auto">
        <div class="container text-center text-dark">
            <p class="mb-1">&copy; {{ date('Y') }} {{ $companyName }}</p>
            @php
                $footerTaxId = trim((string) \App\Models\Setting::get('company_tax_id', ''));
            @endphp
            @if($footerTaxId !== '')
                <p class="small mb-0">RIF {{ $footerTaxId }}</p>
            @endif
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    @stack('scripts')
</body>
</html>
