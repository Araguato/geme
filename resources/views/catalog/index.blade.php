@extends('layouts.public')

@php
    $pageTitle = ($selectedCategory ? $selectedCategory->name . ' · ' : '') . 'Catálogo - ' . $businessName;
    $ogDescription = $selectedCategory
        ? "Explora {$selectedCategory->name} en {$businessName}. Precios en USD con referencia en Bs (BCV) y pedidos en línea sin registro."
        : "Catálogo de productos de {$businessName}. Precios en USD con referencia en Bs (BCV) y pedidos en línea sin registro.";
    $firstProductWithImg = $products->first(fn ($p) => $p->mainImage);
    $rawLogo = trim((string) \App\Models\Setting::get('theme_logo_url', ''));
    $ogImage = $firstProductWithImg
        ? asset('storage/' . $firstProductWithImg->mainImage->path)
        : ($rawLogo !== '' ? (str_starts_with($rawLogo, 'http') ? $rawLogo : url($rawLogo)) : asset('logo-quorisk.jpg'));
    $currentUrl = url()->full();
@endphp

@section('title', $pageTitle)

@section('meta')
    <meta name="description" content="{{ $ogDescription }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $businessName }}">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $ogDescription }}">
    <meta property="og:url" content="{{ $currentUrl }}">
    <meta property="og:image" content="{{ $ogImage }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $pageTitle }}">
    <meta name="twitter:description" content="{{ $ogDescription }}">
    <meta name="twitter:image" content="{{ $ogImage }}">
@endsection

@section('content')
<section class="hero">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h1 class="display-6 fw-bold mb-1">
                    {{ $selectedCategory ? $selectedCategory->name : 'Catálogo de productos' }}
                </h1>
                <p class="mb-0 text-white-50">
                    {{ $businessName }}
                    @if($bcvRate > 0)
                        · Tasa referencial BCV: <strong class="text-white">{{ number_format($bcvRate, 4, ',', '.') }} Bs/USD</strong>
                    @endif
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-outline-light" data-bs-toggle="modal" data-bs-target="#shareCatalogModal">
                    <i class="bi bi-qr-code"></i> Compartir / QR
                </button>
                @if($whatsapp)
                    <a href="https://wa.me/{{ $whatsapp }}?text={{ rawurlencode('Hola, vi el catálogo de ' . $businessName . ': ' . $currentUrl) }}" class="btn btn-outline-success bg-white text-success" target="_blank" rel="noopener">
                        <i class="bi bi-whatsapp"></i> WhatsApp
                    </a>
                @endif
                <a href="{{ route('public.order.index') }}" class="btn btn-success">
                    <i class="bi bi-bag-check"></i> Hacer pedido
                </a>
            </div>
        </div>
    </div>
</section>

<section class="py-4 bg-light flex-grow-1">
    <div class="container">
        <form method="GET" action="{{ route('catalog.index') }}" class="row g-2 mb-4">
            <div class="col-md-4">
                <select name="category_id" class="form-select" onchange="this.form.submit()" aria-label="Categoría">
                    <option value="">Todas las categorías</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) $categoryId === (string) $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <input type="search" name="search" class="form-control" placeholder="Buscar por nombre, SKU o código de barras..." value="{{ $search }}">
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-primary flex-fill"><i class="bi bi-search"></i> Buscar</button>
                @if($categoryId || $search !== '')
                    <a href="{{ route('catalog.index') }}" class="btn btn-outline-secondary" title="Limpiar filtros"><i class="bi bi-x-lg"></i></a>
                @endif
            </div>
        </form>

        @if($products->isEmpty())
            <div class="card border-0 shadow-sm">
                <div class="card-body text-center py-5">
                    <i class="bi bi-search fs-1 text-muted"></i>
                    <p class="mt-3 mb-2 fs-5 text-muted">No encontramos productos con esos criterios.</p>
                    <a href="{{ route('catalog.index') }}" class="btn btn-outline-primary btn-sm">Ver todo el catálogo</a>
                </div>
            </div>
        @else
            <div class="row g-3">
                @foreach($products as $product)
                    @php
                        $hasVariants = $product->variants->count() > 0;
                        if ($hasVariants) {
                            $minPrice = (float) $product->variants->min('price');
                            $maxPrice = (float) $product->variants->max('price');
                            $onOrderOnly = $product->variants->every(fn ($v) => !$v->is_stock_tracked);
                            $inStock = $product->variants->contains(fn ($v) => !$v->is_stock_tracked || $v->is_prepared || (float) $v->stockItems->sum('quantity') > 0);
                        } else {
                            $minPrice = (float) $product->price;
                            $maxPrice = $minPrice;
                            $onOrderOnly = !$product->is_stock_tracked;
                            $inStock = !$product->is_stock_tracked || $product->is_prepared || (float) $product->stockItems->sum('quantity') > 0;
                        }
                    @endphp
                    <div class="col-sm-6 col-md-4 col-lg-3">
                        <div class="card h-100 product-card border-0 shadow-sm">
                            <a href="{{ route('catalog.show', $product) }}" class="text-decoration-none position-relative d-block">
                                @if($product->mainImage)
                                    <img src="{{ asset('storage/' . $product->mainImage->path) }}" class="card-img-top" alt="{{ $product->name }}" style="height: 200px; object-fit: cover;">
                                @else
                                    <div class="card-img-top bg-secondary-subtle d-flex align-items-center justify-content-center" style="height: 200px;">
                                        <i class="bi bi-image text-secondary fs-1"></i>
                                    </div>
                                @endif
                                <span class="position-absolute top-0 end-0 m-2 badge {{ $onOrderOnly ? 'bg-info text-dark' : ($inStock ? 'bg-success' : 'bg-secondary') }}">
                                    {{ $onOrderOnly ? 'Bajo pedido' : ($inStock ? 'Disponible' : 'Agotado') }}
                                </span>
                            </a>
                            <div class="card-body d-flex flex-column">
                                @if($product->category)
                                    <div class="small text-muted mb-1">{{ $product->category->name }}</div>
                                @endif
                                <h5 class="card-title h6 mb-2">
                                    <a href="{{ route('catalog.show', $product) }}" class="text-dark text-decoration-none">{{ $product->name }}</a>
                                </h5>

                                <div class="mb-2">
                                    <div class="text-success fw-bold fs-6">
                                        @if($hasVariants && $minPrice !== $maxPrice)
                                            $ {{ number_format($minPrice, 2) }} – $ {{ number_format($maxPrice, 2) }}
                                        @else
                                            $ {{ number_format($minPrice, 2) }}
                                        @endif
                                        @if(!$hasVariants && (float) $product->tax_rate > 0)
                                            <small class="text-muted fw-normal">+ IVA</small>
                                        @endif
                                        @if($hasVariants)
                                            <span class="badge bg-info text-dark ms-1">{{ $product->variants->count() }} variantes</span>
                                        @endif
                                    </div>
                                    @if($bcvRate > 0 && $minPrice > 0)
                                        <div class="small text-muted">
                                            Ref. Bs {{ number_format($minPrice * $bcvRate, 2, ',', '.') }}
                                            @if($hasVariants && $minPrice !== $maxPrice)
                                                – {{ number_format($maxPrice * $bcvRate, 2, ',', '.') }}
                                            @endif
                                        </div>
                                    @endif
                                </div>

                                @if($product->description)
                                    <p class="card-text small text-muted mb-2">{{ Str::limit($product->description, 80) }}</p>
                                @endif
                                @if($product->description_zh)
                                    <p class="card-text small text-body-secondary mb-2">{{ Str::limit($product->description_zh, 80) }}</p>
                                @endif

                                <div class="mt-auto d-flex gap-2 pt-2">
                                    <a href="{{ route('catalog.show', $product) }}" class="btn btn-sm btn-outline-primary flex-fill">
                                        {{ $hasVariants ? 'Ver variantes' : 'Ver más' }}
                                    </a>
                                    @if(!$hasVariants && $minPrice > 0 && $inStock)
                                        <form action="{{ route('public.cart.add') }}" method="POST">
                                            @csrf
                                            <input type="hidden" name="product_id" value="{{ $product->id }}">
                                            <input type="hidden" name="quantity" value="1">
                                            <button type="submit" class="btn btn-sm btn-success" title="Agregar al pedido">
                                                <i class="bi bi-cart-plus"></i>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="mt-4">
                {{ $products->links('pagination::bootstrap-5') }}
            </div>
        @endif
    </div>
</section>

<div class="modal fade" id="shareCatalogModal" tabindex="-1" aria-labelledby="shareCatalogLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="shareCatalogLabel">Compartir catálogo</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body text-center">
                <p class="small text-muted mb-3">Escanea este código QR o comparte el enlace por WhatsApp / redes sociales.</p>
                <div class="d-flex justify-content-center mb-3">
                    <div id="catalog-qrcode"></div>
                </div>
                <div class="input-group input-group-sm mb-3">
                    <input type="text" id="catalog-share-url" class="form-control" value="{{ $currentUrl }}" readonly>
                    <button type="button" class="btn btn-outline-secondary" id="copy-catalog-url">
                        <i class="bi bi-clipboard"></i> Copiar
                    </button>
                </div>
                <div class="d-flex justify-content-center gap-2">
                    <a href="https://wa.me/?text={{ rawurlencode('Mira el catálogo de ' . $businessName . ': ' . $currentUrl) }}" target="_blank" rel="noopener" class="btn btn-success btn-sm">
                        <i class="bi bi-whatsapp"></i> Enviar por WhatsApp
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
    (function () {
        const modal = document.getElementById('shareCatalogModal');
        let qrBuilt = false;
        modal?.addEventListener('shown.bs.modal', () => {
            if (qrBuilt) return;
            const target = document.getElementById('catalog-qrcode');
            if (target && typeof QRCode !== 'undefined') {
                new QRCode(target, { text: @json($currentUrl), width: 190, height: 190 });
                qrBuilt = true;
            }
        });

        document.getElementById('copy-catalog-url')?.addEventListener('click', async function () {
            const input = document.getElementById('catalog-share-url');
            if (!input) return;
            try {
                await navigator.clipboard.writeText(input.value);
                this.innerHTML = '<i class="bi bi-check2"></i> Copiado';
                setTimeout(() => { this.innerHTML = '<i class="bi bi-clipboard"></i> Copiar'; }, 2000);
            } catch (_) {
                input.select();
                document.execCommand('copy');
            }
        });
    })();
</script>
@endpush
